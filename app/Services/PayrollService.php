<?php

namespace App\Services;

/**
 * Eswatini PAYE.
 *
 * Annual bands (ERS 2025/26):
 *   0 – 100,000        20%
 *   100,001 – 150,000  25%
 *   150,001 – 200,000  30%
 *   above 200,000      33%
 *
 * A general rebate of E8,200 per year is applied against the tax calculated,
 * and the employee ENPF contribution (5%, capped at E215 per month) is deducted
 * from pay before tax.
 *
 * All figures are held in config/company.php so the accountant can adjust them
 * when ERS changes the schedule.
 */
class PayrollService
{
    /**
     * @return array{enpf: float, taxable: float, annual_tax: float, paye: float, net: float}
     */
    public function compute(float $gross, float $otherDeductions = 0.0): array
    {
        $gross = round(max(0, $gross), 2);

        // ENPF is 5% employee + 5% employer on earnings capped at E4,300 a month
        // (E215 each, E430 in total).
        $pensionable = min($gross, $this->enpfEarningsCap());
        $enpf = round($pensionable * $this->enpfRate(), 2);
        $employerEnpf = round($pensionable * $this->enpfEmployerRate(), 2);
        $taxableMonthly = max(0, round($gross - $enpf, 2));

        $annualTaxable = $taxableMonthly * 12;
        $annualTax = $this->annualTax($annualTaxable);

        // The rebate is a credit against the year's liability.
        $annualAfterRebate = max(0, $annualTax - $this->rebate());
        $paye = round($annualAfterRebate / 12, 2);

        $net = round($gross - $enpf - $paye - $otherDeductions, 2);

        return [
            'enpf' => $enpf,
            'taxable' => $taxableMonthly,
            'annual_tax' => round($annualTax, 2),
            'paye' => $paye,
            'net' => $net,
            'employer_enpf' => $employerEnpf,
        ];
    }

    /**
     * Progressive tax on an annual amount.
     */
    public function annualTax(float $annualTaxable): float
    {
        $tax = 0.0;
        $lower = 0.0;

        foreach ($this->bands() as $band) {
            $upper = $band['up_to'];
            $rate = $band['rate'];

            if ($annualTaxable <= $lower) {
                break;
            }

            $sliceTop = $upper === null ? $annualTaxable : min($annualTaxable, (float) $upper);
            $tax += ($sliceTop - $lower) * $rate;

            if ($upper === null) {
                break;
            }

            $lower = (float) $upper;
        }

        return round($tax, 2);
    }

    /**
     * @return array<int, array{up_to: float|null, rate: float}>
     */
    public function bands(): array
    {
        $stored = \App\Models\PayrollSetting::get('paye_bands');

        return is_array($stored) && $stored !== [] ? $stored : config('company.payroll.bands');
    }

    public function rebate(): float
    {
        return (float) (\App\Models\PayrollSetting::get('rebate') ?? config('company.payroll.rebate'));
    }

    public function enpfRate(): float
    {
        return (float) (\App\Models\PayrollSetting::get('enpf_rate') ?? config('company.payroll.enpf_rate'));
    }

    public function enpfCap(): float
    {
        return (float) config('company.payroll.enpf_monthly_cap');
    }

    public function enpfEmployerRate(): float
    {
        return (float) (\App\Models\PayrollSetting::get('enpf_employer_rate') ?? config('company.payroll.enpf_employer_rate'));
    }

    /**
     * The earnings ceiling the 5% is applied to (E4,300/month from January 2026).
     */
    public function enpfEarningsCap(): float
    {
        return (float) (\App\Models\PayrollSetting::get('enpf_earnings_cap') ?? config('company.payroll.enpf_earnings_cap'));
    }

    /**
     * Extra deductions that apply to this person, on top of whatever the run
     * enters by hand.
     */
    public function deductionFor(?\App\Models\User $user, float $gross): float
    {
        if ($user === null) {
            return 0.0;
        }

        $total = 0.0;

        foreach (\App\Models\DeductionRule::query()->forUser($user)->get() as $rule) {
            $total += $rule->basis === 'fixed'
                ? (float) $rule->value
                : $gross * ((float) $rule->value / 100);
        }

        return round($total, 2);
    }
}
