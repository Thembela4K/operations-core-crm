<?php

namespace App\Services;

use App\Models\DeductionRule;
use App\Models\PayrollSetting;
use App\Models\User;

class PayrollService
{
    public const SCOPES = [
        'all' => 'Employees and external payees',
        'employees' => 'Employees only',
        'external' => 'External payees only',
        'none' => 'Nobody',
    ];

    public function settingsFor(?string $month = null): array
    {
        $month ??= now()->format('Y-m');
        $profiles = (array) PayrollSetting::get('statutory_profiles');
        krsort($profiles);
        $profile = [];
        foreach ($profiles as $starts => $candidate) {
            if ($starts <= $month) {
                $profile = $candidate;
                break;
            }
        }

        $settings = $profile + [
            'bands' => PayrollSetting::get('paye_bands') ?: config('company.payroll.bands'),
            'rebate' => (float) (PayrollSetting::get('rebate') ?? config('company.payroll.rebate')),
            'enpf_rate' => (float) (PayrollSetting::get('enpf_rate') ?? config('company.payroll.enpf_rate')),
            'enpf_employer_rate' => (float) (PayrollSetting::get('enpf_employer_rate') ?? config('company.payroll.enpf_employer_rate')),
            'enpf_custom_cap' => PayrollSetting::get('enpf_earnings_cap'),
            // Preserve the legacy treatment until a director chooses the eligible groups.
            'paye_scope' => 'all',
            'enpf_scope' => 'all',
        ];

        // ENPF Legal Notice 5 of 2025: apply the ceiling for the payroll month.
        $settings['enpf_cap'] = (float) ($settings['enpf_custom_cap'] ?? match (true) {
            $month >= '2029-01' => 5200,
            $month >= '2028-01' => 4900,
            $month >= '2027-01' => 4600,
            $month >= '2026-01' => config('company.payroll.enpf_earnings_cap'),
            default => 4000,
        });

        return $settings;
    }

    public function compute(float $gross, float $otherDeductions = 0.0, ?string $month = null, bool $external = false, ?array $settings = null): array
    {
        $settings ??= $this->settingsFor($month);
        $gross = round(max(0, $gross), 2);
        $pensionable = $this->includes($settings['enpf_scope'], $external)
            ? min($gross, $settings['enpf_cap']) : 0;
        $enpf = round($pensionable * $settings['enpf_rate'], 2);
        $employerEnpf = round($pensionable * $settings['enpf_employer_rate'], 2);
        $taxable = max(0, round($gross - $enpf, 2));
        $annualTax = $this->includes($settings['paye_scope'], $external)
            ? $this->annualTax($taxable * 12, $settings['bands']) : 0;
        $paye = round(max(0, $annualTax - $settings['rebate']) / 12, 2);

        return [
            'enpf' => $enpf,
            'taxable' => $taxable,
            'annual_tax' => $annualTax,
            'paye' => $paye,
            'net' => round($gross - $enpf - $paye - $otherDeductions, 2),
            'employer_enpf' => $employerEnpf,
        ];
    }

    private function includes(string $scope, bool $external): bool
    {
        return $scope === 'all' || $scope === ($external ? 'external' : 'employees');
    }

    public function annualTax(float $annualTaxable, ?array $bands = null): float
    {
        $tax = 0.0;
        $lower = 0.0;
        foreach ($bands ?? $this->bands() as $band) {
            $upper = $band['up_to'];
            if ($annualTaxable <= $lower) {
                break;
            }
            $sliceTop = $upper === null ? $annualTaxable : min($annualTaxable, (float) $upper);
            $tax += ($sliceTop - $lower) * $band['rate'];
            if ($upper === null) {
                break;
            }
            $lower = (float) $upper;
        }

        return round($tax, 2);
    }

    public function bands(): array
    {
        return $this->settingsFor()['bands'];
    }

    public function rebate(): float
    {
        return $this->settingsFor()['rebate'];
    }

    public function enpfRate(): float
    {
        return $this->settingsFor()['enpf_rate'];
    }

    public function enpfEmployerRate(): float
    {
        return $this->settingsFor()['enpf_employer_rate'];
    }

    public function enpfEarningsCap(): float
    {
        return $this->settingsFor()['enpf_cap'];
    }

    public function enpfCap(): float
    {
        $settings = $this->settingsFor();

        return round($settings['enpf_cap'] * ($settings['enpf_rate'] + $settings['enpf_employer_rate']), 2);
    }

    public function deductionFor(?User $user, float $gross): float
    {
        return round(array_sum(array_column($this->deductionBreakdown($user, $gross), 'amount')), 2);
    }

    public function deductionBreakdown(?User $user, float $gross): array
    {
        if ($user === null) {
            return [];
        }

        return DeductionRule::query()->forUser($user)->orderBy('name')->orderBy('id')->get()->map(fn (DeductionRule $rule) => [
            'name' => $rule->name,
            'amount' => round($rule->basis === 'fixed' ? (float) $rule->value : $gross * (float) $rule->value / 100, 2),
        ])->all();
    }
}
