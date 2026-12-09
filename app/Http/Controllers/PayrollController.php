<?php

namespace App\Http\Controllers;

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
        $this->authorizeManage($request);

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
        $this->authorizeManage($request);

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
                return 'That payroll is already finalised.';
            }
            if (! $locked->lines()->exists()) {
                return 'Add at least one payroll line before finalising.';
            }
            if ($locked->lines()->where('is_external', false)->whereNull('manual_deductions')->where('other_deductions', '>', 0)->exists()) {
                return 'Review the one-off deductions in this older draft before finalising it.';
            }

            $locked->update([
                'status' => PayrollRun::STATUS_FINALISED,
                'finalised_at' => now(),
            ]);
            $audit->record('payroll_finalised', $locked, "Payroll {$locked->reference} finalised.");
            $pdfs->get($locked, refresh: true);

            // Every active employee on the run gets a payslip, but it still needs
            // the business to approve it before it can be printed.
            $staffIds = $locked->lines()->whereNotNull('user_id')->where('is_external', false)->pluck('user_id')->unique();
            $activeIds = \App\Models\User::query()->whereIn('id', $staffIds)->where('is_active', true)->pluck('id');

            foreach ($activeIds as $staffId) {
                \App\Models\PayslipRequest::query()->updateOrCreate(
                    ['user_id' => $staffId, 'payroll_run_id' => $locked->id],
                    [
                        'status' => \App\Models\PayslipRequest::STATUS_REQUESTED,
                        'requested_at' => now(),
                        'decided_by' => null,
                        'decided_at' => null,
                        'decision_note' => null,
                        'employee_note' => 'Generated from the finalised payroll.',
                    ],
                );
            }

            return null;
        }, 3);

        return $warning ? back()->with('warning', $warning) : back()->with('success', 'Payroll finalised.');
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
}
