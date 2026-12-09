<?php

namespace App\Console\Commands;

use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Gives every active employee a payslip on payroll runs that were finalised
 * before payslips were generated automatically.
 */
class BackfillPayslips extends Command
{
    protected $signature = 'payslips:backfill';

    protected $description = 'Create approved payslips for active employees on finalised payroll runs';

    public function handle(): int
    {
        $created = 0;

        PayrollRun::query()->where('status', PayrollRun::STATUS_FINALISED)
            ->with('lines')
            ->each(function (PayrollRun $run) use (&$created): void {
                $staffIds = $run->lines->where('is_external', false)->pluck('user_id')->filter()->unique();
                $activeIds = User::query()->whereIn('id', $staffIds)->where('is_active', true)->pluck('id');

                foreach ($activeIds as $staffId) {
                    $slip = PayslipRequest::query()->firstOrCreate(
                        ['user_id' => $staffId, 'payroll_run_id' => $run->id],
                        [
                            'status' => PayslipRequest::STATUS_APPROVED,
                            'requested_at' => $run->finalised_at ?? now(),
                            'decided_by' => $run->prepared_by,
                            'decided_at' => $run->finalised_at ?? now(),
                            'decision_note' => 'Generated from the finalised payroll.',
                        ],
                    );

                    if ($slip->wasRecentlyCreated) {
                        $created++;
                    }
                }
            });

        $this->info("Payslips created: {$created}");

        return self::SUCCESS;
    }
}
