<?php

namespace App\Http\Controllers;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\ExternalPayee;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FinanceNumberService;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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

    public function store(Request $request, PayrollService $payroll, FinanceNumberService $numbers, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $this->validated($request);

        $run = DB::transaction(function () use ($data, $request, $payroll, $numbers): PayrollRun {
            $period = Carbon::parse($data['period_month'].'-01');

            $run = PayrollRun::query()->create([
                'reference' => $numbers->payrollReference($period),
                'period_month' => $period->toDateString(),
                'status' => PayrollRun::STATUS_DRAFT,
                'notes' => $data['notes'] ?? null,
                'prepared_by' => $request->user()->id,
            ]);

            $this->syncLines($run, $data, $payroll);

            return $run;
        });

        $audit->record('payroll_created', $run, "Payroll {$run->reference} created for {$run->monthLabel()}.");

        return redirect()->route('payroll.show', $run)->with('success', 'Payroll drafted. Review the figures, then finalise.');
    }

    public function show(Request $request, PayrollRun $payroll): View
    {
        $this->authorizeManage($request);

        return view('payroll.show', [
            'run' => $payroll->load(['lines.user', 'preparer']),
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

    public function update(Request $request, PayrollRun $payroll, PayrollService $service, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage($request);

        if (! $payroll->isDraft()) {
            abort(403, 'Finalised payroll cannot be edited.');
        }

        $data = $this->validated($request);

        DB::transaction(function () use ($payroll, $data, $service): void {
            $payroll->update([
                'period_month' => Carbon::parse($data['period_month'].'-01')->toDateString(),
                'notes' => $data['notes'] ?? null,
            ]);

            $payroll->lines()->delete();
            $this->syncLines($payroll, $data, $service);
        });

        $audit->record('payroll_updated', $payroll, "Payroll {$payroll->reference} updated.");

        return redirect()->route('payroll.show', $payroll)->with('success', 'Payroll updated.');
    }

    public function finalise(Request $request, PayrollRun $payroll, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage($request);

        if (! $payroll->isDraft()) {
            return back()->with('warning', 'That payroll is already finalised.');
        }

        $payroll->update([
            'status' => PayrollRun::STATUS_FINALISED,
            'finalised_at' => now(),
        ]);

        $audit->record('payroll_finalised', $payroll, "Payroll {$payroll->reference} finalised.");

        return back()->with('success', 'Payroll finalised.');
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
            $position = $payee?->position ?? ($row['position'] ?? 'External');

            if ($name === '' || $gross <= 0) {
                continue;
            }

            if ($payee === null) {
                ExternalPayee::query()->firstOrCreate(
                    ['name' => $name],
                    ['position' => $position, 'is_active' => true],
                );
            }

            $rows[] = [
                'user_id' => null,
                'employee_name' => $name,
                'job_title' => $position,
                'is_external' => true,
                'gross' => $gross,
                'other_deductions' => round((float) ($row['other_deductions'] ?? 0), 2),
                'notes' => $row['notes'] ?? null,
            ];
        }

        foreach ($rows as $row) {
            $extra = $payroll->deductionFor($row['user_id'] ? \App\Models\User::find($row['user_id']) : null, $row['gross']);
            $row['other_deductions'] = round($row['other_deductions'] + $extra, 2);

            $result = $payroll->compute($row['gross'], $row['other_deductions']);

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
            'period_month' => ['required', 'date'],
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
