<?php

namespace App\Http\Controllers;

use App\Models\DeductionRule;
use App\Models\Department;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Deductibles: the rates the director sets — PAYE bands, the rebate, ENPF, and
 * any other deduction with its percentage or amount and who it applies to.
 */
class PayrollSettingsController extends Controller
{
    public function index(Request $request, PayrollService $payroll): View
    {
        $this->authorizePayroll($request);

        return view('payroll.deductibles', [
            'bands' => $payroll->bands(),
            'rebate' => $payroll->rebate(),
            'enpfRate' => $payroll->enpfRate(),
            'enpfEmployerRate' => $payroll->enpfEmployerRate(),
            'enpfCap' => $payroll->enpfEarningsCap(),
            'rules' => DeductionRule::query()->with(['department', 'user'])->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'staff' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'bases' => DeductionRule::BASES,
            'targets' => DeductionRule::TARGETS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizePayroll($request);

        $data = $request->validate([
            'bands' => ['required', 'array', 'min:1'],
            'bands.*.up_to' => ['nullable', 'numeric', 'min:0'],
            'bands.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'rebate' => ['required', 'numeric', 'min:0'],
            'enpf_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'enpf_employer_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'enpf_earnings_cap' => ['required', 'numeric', 'min:0'],
        ]);

        $bands = collect($data['bands'])
            ->filter(fn (array $band): bool => filled($band['rate'] ?? null))
            ->map(fn (array $band): array => [
                'up_to' => filled($band['up_to'] ?? null) ? (float) $band['up_to'] : null,
                'rate' => (float) $band['rate'] / 100,
            ])
            ->values()
            ->all();

        PayrollSetting::put('paye_bands', $bands);
        PayrollSetting::put('rebate', (float) $data['rebate']);
        PayrollSetting::put('enpf_rate', (float) $data['enpf_rate'] / 100);
        PayrollSetting::put('enpf_employer_rate', (float) $data['enpf_employer_rate'] / 100);
        PayrollSetting::put('enpf_earnings_cap', (float) $data['enpf_earnings_cap']);

        return back()->with('success', 'Deductible rates updated.');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $this->authorizePayroll($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'basis' => ['required', 'in:'.implode(',', array_keys(DeductionRule::BASES))],
            'value' => ['required', 'numeric', 'min:0'],
            'applies_to' => ['required', 'in:'.implode(',', array_keys(DeductionRule::TARGETS))],
            'department_id' => ['nullable', 'exists:departments,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        DeductionRule::query()->create($data + ['is_active' => $request->boolean('is_active', true)]);

        return back()->with('success', 'Deduction added.');
    }

    public function destroyRule(Request $request, DeductionRule $rule): RedirectResponse
    {
        $this->authorizePayroll($request);
        $rule->delete();

        return back()->with('success', 'Deduction removed.');
    }

    private function authorizePayroll(Request $request): void
    {
        if (! $request->user()->canManagePayroll()) {
            abort(403);
        }
    }
}
