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
    protected $signature = 'payslips:backfill {--prune : Remove payslips that have no payroll line}';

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

        if ($this->option('prune')) {
            $orphans = \App\Models\PayslipRequest::query()
                ->whereNotExists(fn ($query) => $query->selectRaw('1')
                    ->from('payroll_lines')
                    ->whereColumn('payroll_lines.payroll_run_id', 'payslip_requests.payroll_run_id')
                    ->whereColumn('payroll_lines.user_id', 'payslip_requests.user_id'))
                ->delete();

            $this->info("Empty payslips removed: {$orphans}");
        }

        $this->info("Payslips created: {$created}");

        return self::SUCCESS;
    }
}
