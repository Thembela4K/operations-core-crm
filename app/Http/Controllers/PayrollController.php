<?php

namespace App\Http\Controllers;

use App\Models\PayslipRequest;
use Illuminate\Support\Facades\Mail;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\ExternalPayee;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FinanceNumberService;
use App\Services\FinanceRecordPdfService;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Monthly payroll. A director (or the business admin) selects the people being
 * paid, enters the amount for each — including people from outside the company
 * — and the system calculates ENPF and PAYE on the Eswatini schedule.
 */
class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeView($request);

        return view('payroll.index', [
            'runs' => PayrollRun::query()
                ->with('preparer')
                ->withCount('lines')
                ->orderByDesc('period_month')
                ->paginate(12),
        ]);
    }

    public function create(Request $request, FinanceNumberService $numbers): View
    {
        $this->authorizeManage($request);

        $period = $request->filled('month')
            ? Carbon::parse($request->string('month').'-01')
            : now()->startOfMonth();

        return view('payroll.form', [
            'run' => new PayrollRun([
                'reference' => $numbers->payrollReference($period),
                'period_month' => $period->toDateString(),
                'status' => PayrollRun::STATUS_DRAFT,
            ]),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'lines' => collect(),
            'payees' => ExternalPayee::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, PayrollService $payroll, FinanceNumberService $numbers, AuditLogService $audit, FinanceRecordPdfService $pdfs): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $this->validated($request);

        $run = DB::transaction(function () use ($data, $request, $payroll, $numbers, $audit, $pdfs): PayrollRun {
            $period = Carbon::parse($data['period_month'].'-01');

            $run = PayrollRun::query()->create([
                'reference' => $numbers->payrollReference($period),
                'period_month' => $period->toDateString(),
                'status' => PayrollRun::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
                'prepared_by' => $request->user()->id,
            ]);

            $this->syncLines($run, $data, $payroll);
            $audit->record('payroll_created', $run, "Payroll {$run->reference} created for {$run->monthLabel()}.");
            $pdfs->get($run);

            return $run;
        });

        return redirect()->route('payroll.show', $run)->with('success', 'Payroll drafted. Review the figures, then finalise.');
    }

    public function show(Request $request, PayrollRun $payroll): View
    {
        $this->authorizeView($request);

        return view('payroll.show', [
            'run' => $payroll->load(['lines.user', 'preparer', 'obligations']),
        ]);
    }

    public function edit(Request $request, PayrollRun $payroll): View
    {
        $this->authorizeManage($request);

        if (! $payroll->isDraft()) {
            abort(403, 'Finalised payroll cannot be edited.');
        }

        return view('payroll.form', [
            'run' => $payroll,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'lines' => $payroll->lines,
            'payees' => ExternalPayee::query()->active()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, PayrollRun $payroll, PayrollService $service, AuditLogService $audit, FinanceRecordPdfService $pdfs): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $this->validated($request);

        DB::transaction(function () use ($payroll, $data, $service, $audit, $pdfs): void {
            $locked = PayrollRun::query()->lockForUpdate()->findOrFail($payroll->id);
            abort_unless($locked->isDraft(), 403, 'Finalised payroll cannot be edited.');

            foreach ($locked->lines as $line) {
                if ($line->user_id && $line->manual_deductions === null && (float) $line->other_deductions > 0) {
                    $row = $data['employees'][$line->user_id] ?? [];
                    if ((float) ($row['gross'] ?? 0) > 0 && ! isset($row['other_deductions'])) {
                        throw ValidationException::withMessages(['employees.'.$line->user_id.'.other_deductions' => 'Confirm the one-off amount for this older line (enter 0 if none).']);
                    }
                }
            }

            $locked->update([
                'period_month' => Carbon::parse($data['period_month'].'-01')->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]);
            $locked->lines()->delete();
            $this->syncLines($locked, $data, $service);
            $audit->record('payroll_updated', $locked, "Payroll {$locked->reference} updated.");
            $pdfs->get($locked, refresh: true);
        }, 3);

        return redirect()->route('payroll.show', $payroll)->with('success', 'Payroll updated.');
    }

    public function finalise(Request $request, PayrollRun $payroll, AuditLogService $audit, FinanceRecordPdfService $pdfs): RedirectResponse
    {
        $this->authorizeManage($request);

        $warning = DB::transaction(function () use ($payroll, $audit, $pdfs, $request): ?string {
            $locked = PayrollRun::query()->lockForUpdate()->findOrFail($payroll->id);
            if (! $locked->isDraft()) {
                return 'That payroll has already been submitted.';
            }
            if (! $locked->lines()->exists()) {
                return 'Add at least one payroll line before finalising.';
            }
            if ($locked->lines()->where('is_external', false)->whereNull('manual_deductions')->where('other_deductions', '>', 0)->exists()) {
                return 'Review the one-off deductions in this older draft before finalising it.';
            }

            $locked->update([
                'status' => PayrollRun::STATUS_AWAITING_APPROVAL,
                'approval_requested_at' => now(),
            ]);

            // The submitted schedule is a new document version, stamped with the
            // approval state the Managing Director will see.
            $pdfs->get($locked, refresh: true);

            $audit->record('payroll_submitted', $locked, "Payroll {$locked->reference} submitted for approval.");
            $this->notifyManagingDirectors($locked);

            return null;
        }, 3);

        return $warning ? back()->with('warning', $warning) : back()->with('success', 'Payroll submitted to the Managing Director for approval.');
    }


    /**
     * The Managing Director approves a prepared payroll. Payslips are created at
     * this moment, already approved because this is the final sign-off.
     */
    public function approvePayroll(Request $request, PayrollRun $payroll, AuditLogService $audit, \App\Services\CrmNotificationService $notifications): RedirectResponse
    {
        if (! $request->user()->isManagingDirector()) {
            abort(403, 'Only the Managing Director approves payroll.');
        }

        if (! $payroll->awaitsApproval()) {
            return back()->with('warning', 'That payroll is not awaiting approval.');
        }

        DB::transaction(function () use ($payroll, $request, $audit, $notifications): void {
            $payroll->update([
                'status' => PayrollRun::STATUS_FINALISED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'finalised_at' => now(),
            ]);

            $staffIds = $payroll->lines()->whereNotNull('user_id')->where('is_external', false)->pluck('user_id')->unique();
            $activeIds = User::query()->whereIn('id', $staffIds)->where('is_active', true)->pluck('id');

            foreach ($activeIds as $staffId) {
                PayslipRequest::query()->updateOrCreate(
                    ['user_id' => $staffId, 'payroll_run_id' => $payroll->id],
                    [
                        'status' => PayslipRequest::STATUS_APPROVED,
                        'requested_at' => now(),
                        'decided_by' => $request->user()->id,
                        'decided_at' => now(),
                        'decision_note' => 'Approved with the payroll by the Managing Director.',
                    ],
                );
            }

            $audit->record('payroll_approved', $payroll, "Payroll {$payroll->reference} approved by the Managing Director.");

            // The director who prepared it is told, in the portal and by email.
            $preparer = $payroll->preparer;
            if ($preparer && $preparer->id !== $request->user()->id) {
                $notifications->notifyUser(
                    $preparer,
                    'payroll_approved',
                    'Payroll '.$payroll->reference.' approved',
                    'Approved by '.$request->user()->name.' for '.$payroll->monthLabel().'. Payslips have been issued.',
                    route('payroll.show', $payroll),
                    ['payroll_run_id' => $payroll->id],
                );

                try {
                    Mail::to($preparer->email)->send(new \App\Mail\PayrollApprovedMail($payroll, $request->user()));
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        });

        return back()->with('success', 'Payroll approved. Payslips have been generated.');
    }

    /**
     * Politely ask the Managing Directors to approve the run.
     */
    private function notifyManagingDirectors(PayrollRun $run): void
    {
        $directors = User::query()
            ->where('role', User::ROLE_MANAGING_DIRECTOR)
            ->where('is_active', true)
            ->get();

        foreach ($directors as $director) {
            try {
                Mail::to($director->email)->send(new \App\Mail\PayrollApprovalRequestMail($run, route('payroll.show', $run)));
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    public function print(Request $request, PayrollRun $payroll): View
    {
        $this->authorizeManage($request);

        return view('payroll.print', [
            'run' => $payroll->load(['lines', 'preparer']),
            'bank' => config('company.bank'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncLines(PayrollRun $run, array $data, PayrollService $payroll): void
    {
        $position = 1;
        $rows = [];
        $month = $run->period_month->format('Y-m');
        $settings = $payroll->settingsFor($month);

        // Company employees: only those with an amount entered.
        foreach ($data['employees'] ?? [] as $userId => $row) {
            $gross = round((float) ($row['gross'] ?? 0), 2);

            if ($gross <= 0) {
                continue;
            }

            $user = User::query()->find($userId);

            if ($user === null) {
                continue;
            }

            $rows[] = [
                'user_id' => $user->id,
                'employee_name' => $user->name,
                'job_title' => $user->role === User::ROLE_DEPARTMENT_USER
                    ? (User::ROLES[$user->role] ?? $user->role).' ('.($user->level ?: 'Staff').')'
                    : (User::ROLES[$user->role] ?? $user->role),
                'is_external' => false,
                'gross' => $gross,
                'other_deductions' => round((float) ($row['other_deductions'] ?? 0), 2),
                'notes' => $row['notes'] ?? null,
            ];
        }

        // People from outside the company: chosen from the saved list, or a new
        // name typed here (which is then remembered for next month).
        foreach ($data['external'] ?? [] as $row) {
            $gross = round((float) ($row['gross'] ?? 0), 2);
            $payee = ! empty($row['payee_id']) ? ExternalPayee::query()->find($row['payee_id']) : null;

            $name = $payee?->name ?? trim((string) ($row['name'] ?? ''));
            $jobTitle = $payee?->position ?? ($row['position'] ?? 'External');

            if ($name === '' || $gross <= 0) {
                continue;
            }

            if ($payee === null) {
                ExternalPayee::query()->firstOrCreate(
                    ['name' => $name],
                    ['position' => $jobTitle, 'is_active' => true],
                );
            }

            $rows[] = [
                'user_id' => null,
                'employee_name' => $name,
                'job_title' => $jobTitle,
                'is_external' => true,
                'gross' => $gross,
                'other_deductions' => round((float) ($row['other_deductions'] ?? 0), 2),
                'notes' => $row['notes'] ?? null,
            ];
        }

        foreach ($rows as $row) {
            $automatic = $payroll->deductionBreakdown($row['user_id'] ? User::find($row['user_id']) : null, $row['gross']);
            $row['manual_deductions'] = $row['other_deductions'];
            $row['automatic_deductions'] = $automatic;
            $row['other_deductions'] = round($row['manual_deductions'] + array_sum(array_column($automatic, 'amount')), 2);

            $result = $payroll->compute($row['gross'], $row['other_deductions'], $month, $row['is_external'], $settings);
            if ($result['net'] < 0) {
                throw ValidationException::withMessages(['deductions' => 'Deductions exceed gross pay for '.$row['employee_name'].'. Check recurring and one-off deductions.']);
            }

            $run->lines()->create($row + [
                'enpf' => $result['enpf'],
                'employer_enpf' => $result['employer_enpf'],
                'taxable' => $result['taxable'],
                'paye' => $result['paye'],
                'net' => $result['net'],
                'position' => $position++,
            ]);
        }

        $run->recalculateTotals();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'period_month' => ['required', 'date_format:Y-m'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'employees' => ['nullable', 'array'],
            'employees.*.gross' => ['nullable', 'numeric', 'min:0'],
            'employees.*.other_deductions' => ['nullable', 'numeric', 'min:0'],
            'employees.*.notes' => ['nullable', 'string', 'max:255'],
            'external' => ['nullable', 'array'],
            'external.*.payee_id' => ['nullable', 'exists:external_payees,id'],
            'external.*.name' => ['nullable', 'string', 'max:120'],
            'external.*.position' => ['nullable', 'string', 'max:120'],
            'external.*.gross' => ['nullable', 'numeric', 'min:0'],
            'external.*.other_deductions' => ['nullable', 'numeric', 'min:0'],
            'external.*.notes' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()->canManagePayroll()) {
            abort(403);
        }
    }

    /**
     * Reading payroll: the Managing Director needs the register to approve it.
     */
    private function authorizeView(Request $request): void
    {
        if (! $request->user()->canManagePayroll() && ! $request->user()->isManagingDirector()) {
            abort(403);
        }
    }
}
