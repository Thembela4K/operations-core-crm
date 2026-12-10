<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\SalesQuotation;
use App\Models\TenderProposal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Shared analytics definitions.
 *
 * One metric, one definition — this class is the only place these numbers are
 * calculated, so the three dashboards cannot drift apart.
 */
class AnalyticsService
{
    /** Invoices that represent real billing: drafts and cancellations excluded. */
    private function billed(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return Invoice::query()->visibleTo($user)
            ->whereNotIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_CANCELLED]);
    }

    private function taxRate(): float
    {
        return app(FinanceCalculatorService::class)->vatRatePercent();
    }

    private function window(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $last = $end->subDay();
        $sameYear = $start->year === $last->year;
        $sameMonth = $sameYear && $start->month === $last->month;

        if ($sameMonth) {
            return $start->format('j').' – '.$last->format('j M Y');
        }

        return $start->format($sameYear ? 'j M' : 'j M Y').' – '.$last->format('j M Y');
    }

    /**
     * Finance: what came in, what was recorded as spending, what is still owed.
     *
     * @return array<string, mixed>
     */
    public function finance(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay();
        $end = $to->addDay()->startOfDay();
        $days = max(1, $start->diffInDays($end));
        $previousStart = $start->subDays($days);
        $today = CarbonImmutable::today();

        $invoiceIds = $this->billed($user)->select('id');

        $collected = fn (CarbonImmutable $a, CarbonImmutable $b): float => round((float) Payment::query()
            ->whereIn('invoice_id', (clone $invoiceIds))
            ->whereDate('payment_date', '>=', $a->toDateString())
            ->whereDate('payment_date', '<=', $b->subDay()->toDateString())
            ->sum('amount'), 2);

        $spent = fn (CarbonImmutable $a, CarbonImmutable $b): float => round((float) Expense::query()
            ->visibleTo($user)->whereIn('status', ['Recorded', 'Paid'])
            ->whereDate('expense_date', '>=', $a->toDateString())
            ->whereDate('expense_date', '<=', $b->subDay()->toDateString())
            ->sum('total_amount'), 2);

        // Debtors and creditors come from the ledger register, by entry date.
        // The register is restricted, so a viewer without ledger access simply
        // does not receive these two series.
        $ledger = fn (string $type, CarbonImmutable $a, CarbonImmutable $b): float => round((float) LedgerEntry::query()
            ->where('type', $type)
            ->whereDate('entry_date', '>=', $a->toDateString())
            ->whereDate('entry_date', '<=', $b->subDay()->toDateString())
            ->sum('amount'), 2);

        $billedIn = fn (CarbonImmutable $a, CarbonImmutable $b): float => round((float) $this->billed($user)
            ->whereDate('issue_date', '>=', $a->toDateString())
            ->whereDate('issue_date', '<=', $b->subDay()->toDateString())
            ->sum('total'), 2);

        // Debtors and creditors are entered at month end, so they are a monthly
        // position, not a daily flow. The chart uses monthly buckets whenever the
        // range spans more than one month; within a single month the ledger is
        // shown as a month-end snapshot instead of a fake daily line.
        $spansMonths = $start->startOfMonth()->lt($end->subDay()->startOfMonth());
        $ledgerAccess = $user->canManageLedger();

        $monthly = [];
        $monthCursor = $start->startOfMonth();

        while ($monthCursor->lt($end)) {
            $monthEnd = $monthCursor->endOfMonth()->startOfDay();
            $bucketEnd = $monthEnd->gte($end->subDay()) ? $end : $monthEnd->addDay();

            // Debtors and creditors are a position: everything still owed at that
            // month end, including balances that carried over from earlier months.
            // Expenses and collections remain flows within the month.
            $monthly[] = [
                'label' => $monthCursor->format('M Y'),
                'collected' => $collected($monthCursor, $bucketEnd),
                'spent' => $spent($monthCursor, $bucketEnd),
                'debtors' => $ledgerAccess ? round((float) LedgerEntry::query()->where('type', 'debtor')
                    ->whereDate('entry_date', '<=', $monthEnd->toDateString())->sum('balance'), 2) : null,
                'creditors' => $ledgerAccess ? round((float) LedgerEntry::query()->where('type', 'creditor')
                    ->whereDate('entry_date', '<=', $monthEnd->toDateString())->sum('balance'), 2) : null,
            ];

            $monthCursor = $monthCursor->addMonth();
        }

        // Daily points for the hero chart: payments by payment date, expenses by expense date.
        $points = [];
        $cursor = $start;
        $step = max(1, (int) ceil($days / 12));

        while ($cursor->lt($end)) {
            // The last interval must stop at the filter end, or the chart
            // disagrees with the totals above it.
            $next = $cursor->addDays($step);
            if ($next->gt($end)) {
                $next = $end;
            }
            $points[] = [
                'label' => $this->window($cursor, $next),
                'collected' => $collected($cursor, $next),
                'spent' => $spent($cursor, $next),
                'debtors' => null,
                'creditors' => null,
            ];
            $cursor = $next;
        }

        // The month-end position shown when the range sits inside one month.
        $snapshotMonthEnd = $end->subDay()->endOfMonth()->startOfDay();
        $ledgerSnapshot = [
            'as_at' => $snapshotMonthEnd,
            'debtors' => $ledgerAccess ? round((float) LedgerEntry::query()->where('type', 'debtor')
                ->whereDate('entry_date', '<=', $snapshotMonthEnd->toDateString())->sum('balance'), 2) : null,
            'creditors' => $ledgerAccess ? round((float) LedgerEntry::query()->where('type', 'creditor')
                ->whereDate('entry_date', '<=', $snapshotMonthEnd->toDateString())->sum('balance'), 2) : null,
        ];

        // Receivables as of today: open invoices only, aged on the due date.
        $open = $this->billed($user)
            ->where('balance_due', '>', 0)
            ->whereNotNull('due_date')
            ->orderBy('due_date')
            ->get();

        $buckets = [
            'Not yet due' => $open->filter(fn (Invoice $invoice) => $invoice->due_date->gte($today)),
            '1–30 days late' => $open->filter(fn (Invoice $invoice) => $invoice->due_date->lt($today) && $invoice->due_date->gte($today->subDays(30))),
            '31–60 days late' => $open->filter(fn (Invoice $invoice) => $invoice->due_date->lt($today->subDays(30)) && $invoice->due_date->gte($today->subDays(60))),
            '61–90 days late' => $open->filter(fn (Invoice $invoice) => $invoice->due_date->lt($today->subDays(60)) && $invoice->due_date->gte($today->subDays(90))),
            '90+ days late' => $open->filter(fn (Invoice $invoice) => $invoice->due_date->lt($today->subDays(90))),
        ];

        $undated = $this->billed($user)->where('balance_due', '>', 0)->whereNull('due_date')->get();

        // Manual debtor entries are kept apart so they never double-count invoices.
        $manualDebtors = LedgerEntry::query()->where('type', 'debtor')
            ->where('balance', '>', 0)->orderBy('due_date')->get();

        $creditors = $user->canManageLedger()
            ? LedgerEntry::query()->where('type', 'creditor')->where('balance', '>', 0)->orderBy('due_date')->limit(8)->get()
            : collect();

        // Payroll obligations only for those allowed to manage payroll, and only
        // the unpaid ones — a settled PAYE/ENPF is not an obligation any more.
        $payroll = null;

        if ($user->canManagePayroll()) {
            $run = PayrollRun::query()->where('status', PayrollRun::STATUS_FINALISED)
                ->with('obligations')->latest('period_month')->first();

            if ($run) {
                $amounts = $run->obligationAmounts();
                $unsettled = $run->obligations
                    ->filter(fn ($obligation) => in_array($obligation->kind, ['paye', 'enpf'], true) && $obligation->settled_on === null)
                    ->keyBy('kind');

                $payroll = [
                    'period' => $run->monthLabel(),
                    'reference' => $run->reference,
                    'paye' => $amounts['paye'],
                    'enpf' => $amounts['enpf'],
                    'paye_open' => $unsettled->has('paye') ? $amounts['paye'] : 0.0,
                    'enpf_open' => $unsettled->has('enpf') ? $amounts['enpf'] : 0.0,
                    'paye_settled' => ! $unsettled->has('paye'),
                    'enpf_settled' => ! $unsettled->has('enpf'),
                ];
            }
        }

        $wealth = [
            'collected' => $collected($start, $end),
            'spent' => $spent($start, $end),
            'collected_previous' => $collected($previousStart, $start),
            'spent_previous' => $spent($previousStart, $start),
            'billed' => $billedIn($start, $end),
            'billed_previous' => $billedIn($previousStart, $start),
        ];

        return [
            'range' => $this->window($start, $end),
            'previousRange' => $this->window($previousStart, $start),
            'points' => $points,
            'monthly' => $monthly,
            'chartMonthly' => $spansMonths && $ledgerAccess,
            'ledgerSnapshot' => $ledgerSnapshot,
            'totals' => $wealth + [
                'difference' => round($wealth['collected'] - $wealth['spent'], 2),
                'outstanding' => round((float) $open->sum('balance_due') + (float) $undated->sum('balance_due'), 2),
            ],
            'buckets' => collect($buckets)->map(fn (Collection $rows, string $label): array => [
                'label' => $label,
                'count' => $rows->count(),
                'amount' => round((float) $rows->sum('balance_due'), 2),
                'rows' => $rows->take(5),
            ])->values()->all(),
            'undated' => ['count' => $undated->count(), 'amount' => round((float) $undated->sum('balance_due'), 2), 'rows' => $undated->take(5)],
            'manualDebtors' => ['count' => $manualDebtors->count(), 'amount' => round((float) $manualDebtors->sum('balance'), 2), 'rows' => $manualDebtors->take(5)],
            'creditors' => $creditors,
            'payroll' => $payroll,
            'vatRate' => $this->taxRate(),
        ];
    }

    /**
     * Workload: which teams need help, and what is holding work up.
     *
     * Tasks and assignments are counted as separate series; they are different
     * records and are never merged into one figure.
     *
     * @return array<string, mixed>
     */
    public function workload(User $user, CarbonImmutable $from, CarbonImmutable $to, ?int $departmentId = null): array
    {
        $start = $from->startOfDay();
        $end = $to->addDay()->startOfDay();
        $today = CarbonImmutable::today();

        $tasks = CrmTask::query()->dashboardWork($user);
        $assignments = Assignment::query()->visibleTo($user)->where('kind', Assignment::KIND_WORK);

        if ($departmentId) {
            $tasks->where('department_id', $departmentId);
            $assignments->where('department_id', $departmentId);
        }

        // Weekly new vs completed, over the chosen period. Use exclusive end dates so midnight belongs to only one week.
        $weeks = [];
        $cursor = $start;
        while ($cursor->lt($end)) {
            $next = $cursor->addDays(7);
            if ($next->gt($end)) {
                $next = $end;
            }
            $weeks[] = [
                'label' => $this->window($cursor, $next),
                'partial' => $next->lt($cursor->addDays(7)),
                'created' => (clone $tasks)->where('created_at', '>=', $cursor)->where('created_at', '<', $next)->count(),
                'completed' => (clone $tasks)->where('completed_at', '>=', $cursor)->where('completed_at', '<', $next)->count(),
            ];
            $cursor = $next;
        }

        $openTasks = (clone $tasks)->whereIn('status', [CrmTask::STATUS_TO_DO, CrmTask::STATUS_IN_PROGRESS, CrmTask::STATUS_BLOCKED]);
        $openAssignments = (clone $assignments)->whereNotIn('workflow_status', ['Completed', 'Cancelled']);

        $byDepartment = Department::query()->orderBy('name')->get()->map(function (Department $department) use ($tasks, $assignments): array {
            $taskRows = (clone $tasks)->where('department_id', $department->id)
                ->whereIn('status', [CrmTask::STATUS_TO_DO, CrmTask::STATUS_IN_PROGRESS, CrmTask::STATUS_BLOCKED])->get();

            $assignmentRows = (clone $assignments)->where('department_id', $department->id)
                ->whereNotIn('workflow_status', ['Completed', 'Cancelled'])->get();

            return [
                'department' => $department->name,
                'departmentId' => $department->id,
                'headcount' => User::query()->where('department_id', $department->id)->where('is_active', true)->count(),
                'stages' => [
                    'To Do' => $taskRows->where('status', CrmTask::STATUS_TO_DO)->count(),
                    'In Progress' => $taskRows->where('status', CrmTask::STATUS_IN_PROGRESS)->count() + $assignmentRows->where('workflow_status', 'In Progress')->count(),
                    'Blocked' => $taskRows->where('status', CrmTask::STATUS_BLOCKED)->count(),
                    'Awaiting review' => $assignmentRows->whereIn('workflow_status', ['Draft Submitted', 'Finished Submitted'])->count(),
                ],
                'open' => $taskRows->count() + $assignmentRows->count(),
            ];
        })->filter(fn (array $row): bool => $row['open'] > 0)->values();

        $overdueTasks = (clone $tasks)->whereNotNull('due_date')->whereDate('due_date', '<', $today)
            ->whereNotIn('status', [CrmTask::STATUS_DONE, CrmTask::STATUS_CANCELLED]);

        $ageing = [
            '1–7 days' => (clone $overdueTasks)->whereDate('due_date', '>=', $today->subDays(7))->count(),
            '8–30 days' => (clone $overdueTasks)->whereDate('due_date', '<', $today->subDays(7))->whereDate('due_date', '>=', $today->subDays(30))->count(),
            '31+ days' => (clone $overdueTasks)->whereDate('due_date', '<', $today->subDays(30))->count(),
        ];

        return [
            'range' => $this->window($start, $end),
            'weeks' => $weeks,
            'openTasks' => (clone $openTasks)->count(),
            'openAssignments' => (clone $openAssignments)->count(),
            'overdue' => $ageing['1–7 days'] + $ageing['8–30 days'] + $ageing['31+ days'],
            'ageing' => $ageing,
            'byDepartment' => $byDepartment,
            'oldestOverdue' => (clone $overdueTasks)->orderBy('due_date')->limit(6)->get(),
            'blockers' => (clone $tasks)->where('status', CrmTask::STATUS_BLOCKED)->orderBy('due_date')->limit(6)->get(),
            'awaitingReview' => (clone $assignments)->whereIn('workflow_status', ['Draft Submitted', 'Finished Submitted'])->orderBy('due_date')->limit(6)->get(),
            'awaitingInvoice' => JobCard::query()->where('status', JobCard::STATUS_READY_FOR_INVOICE)->latest()->limit(6)->get(),
        ];
    }

    /**
     * Pipeline: what might land next, and what needs chasing now.
     *
     * Sales quotations and tenders are separate lanes; quoted value and tender
     * budget are separately labelled and never added together.
     *
     * @return array<string, mixed>
     */
    public function pipeline(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // scoped to what this user may see
        $today = CarbonImmutable::today();

        $openQuotationStatuses = [
            SalesQuotation::STATUS_DRAFT,
            SalesQuotation::STATUS_SUBMITTED,
            SalesQuotation::STATUS_APPROVED,
            SalesQuotation::STATUS_SENT,
        ];

        $quotations = SalesQuotation::query()->visibleTo($user);
        $stageRows = collect($openQuotationStatuses)->map(fn (string $status): array => [
            'label' => $status,
            'count' => (clone $quotations)->where('status', $status)->count(),
            'value' => round((float) (clone $quotations)->where('status', $status)->sum('total'), 2),
        ]);

        $won = round((float) (clone $quotations)->whereIn('status', [SalesQuotation::STATUS_ACCEPTED, SalesQuotation::STATUS_CONVERTED])->sum('total'), 2);
        $lost = round((float) (clone $quotations)->whereIn('status', [SalesQuotation::STATUS_DECLINED, SalesQuotation::STATUS_REJECTED, SalesQuotation::STATUS_EXPIRED])->sum('total'), 2);

        $tenders = TenderProposal::query()->visibleTo($user);
        $tenderRows = collect(TenderProposal::STATUSES)
            ->reject(fn (string $status): bool => in_array($status, ['Closed', 'Cancelled'], true))
            ->map(fn (string $status): array => [
                'label' => $status,
                'count' => (clone $tenders)->where('status', $status)->count(),
                'value' => round((float) (clone $tenders)->where('status', $status)->sum('budget'), 2),
            ])->values();

        return [
            'quotationStages' => $stageRows->all(),
            'tenderStages' => $tenderRows->all(),
            'openQuotedValue' => round((float) $quotations->whereIn('status', $openQuotationStatuses)->sum('total'), 2),
            'openTenderBudget' => round((float) $tenders->whereNotIn('status', ['Closed', 'Cancelled'])->sum('budget'), 2),
            'won' => $won,
            'lost' => $lost,
            'closingSoon' => (clone $tenders)->whereDate('closing_date', '>=', $today)->whereDate('closing_date', '<=', $today->addDays(14))->orderBy('closing_date')->limit(6)->get(),
            'awaitingApproval' => (clone $quotations)->where('status', SalesQuotation::STATUS_SUBMITTED)->orderBy('submitted_at')->limit(6)->get(),
            'awaitingResponse' => (clone $quotations)->where('status', SalesQuotation::STATUS_SENT)->orderBy('sent_at')->limit(6)->get(),
            'submissions' => \App\Models\Submission::query()->latest()->limit(6)->get(),
        ];
    }
}
