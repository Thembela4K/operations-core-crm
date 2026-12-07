<?php

namespace App\Http\Controllers;

use App\Models\DeductionRule;
use App\Models\Department;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PayrollSettingsController extends Controller
{
    public function index(Request $request, PayrollService $payroll): View
    {
        $this->authorizePayroll($request);
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = $data['month'] ?? now()->format('Y-m');

        return view('payroll.deductibles', [
            'month' => $month,
            'settings' => $payroll->settingsFor($month),
            'scopes' => PayrollService::SCOPES,
            'rules' => DeductionRule::query()->with(['department', 'user'])->orderBy('name')->get(),
            'departments' => Department::query()->orderBy('name')->get(),
            'staff' => User::query()->where('is_active', true)->orderBy('name')->get(),
            'bases' => DeductionRule::BASES,
            'targets' => DeductionRule::TARGETS,
        ]);
    }

    public function update(Request $request, PayrollService $payroll): RedirectResponse
    {
        $this->authorizePayroll($request);

        if (is_array($request->input('bands'))) {
            $request->merge(['bands' => array_values(array_filter($request->input('bands'), static fn ($band) =>
                ! is_array($band) || filled($band['up_to'] ?? null) || filled($band['rate'] ?? null)
            ))]);
        }

        $data = $request->validate([
            'effective_month' => ['nullable', 'date_format:Y-m'],
            'bands' => ['required', 'array', 'min:1', 'max:12'],
            'bands.*' => ['required', 'array:up_to,rate'],
            'bands.*.up_to' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'bands.*.rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'rebate' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'enpf_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'enpf_employer_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'enpf_earnings_cap' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'paye_scope' => ['nullable', Rule::in(array_keys(PayrollService::SCOPES))],
            'enpf_scope' => ['nullable', Rule::in(array_keys(PayrollService::SCOPES))],
        ]);

        $bands = [];
        $lower = 0;
        $last = count($data['bands']) - 1;
        foreach ($data['bands'] as $index => $band) {
            $upper = isset($band['up_to']) ? (float) $band['up_to'] : null;
            if (($index === $last && $upper !== null) || ($index !== $last && ($upper === null || $upper <= $lower))) {
                throw ValidationException::withMessages(['bands' => 'Enter band limits in increasing order, and leave only the top band open-ended.']);
            }
            $bands[] = ['up_to' => $upper, 'rate' => (float) $band['rate'] / 100];
            $lower = $upper;
        }

        $month = $data['effective_month'] ?? now()->format('Y-m');
        $previous = $payroll->settingsFor($month);
        $profiles = (array) PayrollSetting::get('statutory_profiles');
        $profiles[$month] = [
            'bands' => $bands,
            'rebate' => (float) $data['rebate'],
            'enpf_rate' => (float) $data['enpf_rate'] / 100,
            'enpf_employer_rate' => (float) $data['enpf_employer_rate'] / 100,
            'enpf_custom_cap' => isset($data['enpf_earnings_cap']) ? (float) $data['enpf_earnings_cap'] : null,
            'paye_scope' => $data['paye_scope'] ?? $previous['paye_scope'],
            'enpf_scope' => $data['enpf_scope'] ?? $previous['enpf_scope'],
        ];
        PayrollSetting::put('statutory_profiles', $profiles);

        return redirect()->route('payroll.deductibles', ['month' => $month])
            ->with('success', 'Rates saved from '.$month.'. Finalised payrolls were not changed.');
    }

    public function storeRule(Request $request): RedirectResponse
    {
        $this->authorizePayroll($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'basis' => ['required', Rule::in(array_keys(DeductionRule::BASES))],
            'value' => ['required', 'numeric', 'gt:0', $request->input('basis') === 'percent_gross' ? 'max:100' : 'max:99999999'],
            'applies_to' => ['required', Rule::in(array_keys(DeductionRule::TARGETS))],
            'department_id' => ['exclude_unless:applies_to,department', 'required', 'exists:departments,id'],
            'user_id' => ['exclude_unless:applies_to,employee', 'required', Rule::exists('users', 'id')->where('is_active', true)],
        ]);
        DeductionRule::query()->create($data + ['is_active' => true]);

        return back()->with('success', 'Recurring deduction added. It will apply when the next draft is saved.');
    }

    public function destroyRule(Request $request, DeductionRule $rule): RedirectResponse
    {
        $this->authorizePayroll($request);
        $rule->update(['is_active' => false]);

        return back()->with('success', 'Deduction stopped. Saved payrolls were not changed.');
    }

    private function authorizePayroll(Request $request): void
    {
        abort_unless($request->user()->canManagePayroll(), 403);
    }
}
