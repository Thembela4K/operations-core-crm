<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Requisition;
use App\Models\SalesQuotation;
use App\Models\TenderProposal;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DashboardAnalyticsService
{
    public function __construct(
        private DeadlineService $deadlines,
        private ReminderService $reminders,
        private DirectorDashboardFinance $directorFinance,
    ) {}

    public function build(User $user, string $financeRange = '6m', ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $today = today()->toImmutable();
        // Compare complete calendar days so an unfinished day does not depress the trend.
        $recent = $today->subDays(7);
        $previous = $today->subDays(14);
        $company = $user->canSeeCompanyDeadlines();
        $finance = $user->canAccessModule('finance');
        $directorTrend = $this->directorFinance->build($user, $today, $financeRange, $from, $to);
        $tasks = CrmTask::query()->dashboardWork($user);
        $assignments = Assignment::query()->visibleTo($user)->where('kind', Assignment::KIND_WORK);
        if (! $company) {
            $this->teamAssignments($assignments, $user);
        }
        if ($user->hasRole(User::ROLE_RECEPTION)) {
            $assignments->where(fn (Builder $query) => $query->whereNull('assignable_type')->orWhere('assignable_type', '!=', TenderProposal::class));
        }

        $openTasks = (clone $tasks)->openWork();
        $openAssignments = (clone $assignments)->whereIn('workflow_status', Assignment::OPEN_STATUSES);
        $taskStages = (clone $openTasks)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $assignmentStages = (clone $openAssignments)->selectRaw('workflow_status, COUNT(*) as total')
            ->groupBy('workflow_status')->pluck('total', 'workflow_status');
        $workload = [
            'To start' => ($taskStages[CrmTask::STATUS_TO_DO] ?? 0) + ($assignmentStages['Assigned'] ?? 0),
            'In progress' => ($taskStages[CrmTask::STATUS_IN_PROGRESS] ?? 0) + ($assignmentStages['Accepted'] ?? 0) + ($assignmentStages['In Progress'] ?? 0),
            'Blocked tasks' => (int) ($taskStages[CrmTask::STATUS_BLOCKED] ?? 0),
            'Submitted for review' => ($assignmentStages['Draft Submitted'] ?? 0) + ($assignmentStages['Finished Submitted'] ?? 0),
        ];
        $items = $this->deadlineItems($user);
        $actions = $this->approvalActions($user);
        $receivables = null;
        $workTrend = $this->trend([
            'primary' => ['label' => 'Week Plan entries', 'basis' => 'Tasks marked done with a completion date',
                'daily' => $this->daily((clone $tasks)->where('status', CrmTask::STATUS_DONE), 'completed_at', $previous, $today)],
            'secondary' => ['label' => 'Assignments', 'basis' => 'Work assignments marked completed',
                'daily' => $this->daily((clone $assignments)->where('workflow_status', 'Completed'), 'completed_at', $previous, $today)],
        ], $recent, $today, false);
        $trend = $workTrend;

        if ($finance && $directorTrend === null) {
            $billedInvoices = Invoice::query()->visibleTo($user)->whereNotIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_CANCELLED]);
            $trend = $this->trend([
                'primary' => ['label' => 'Invoiced sales', 'basis' => 'Invoice issue date · includes VAT',
                    'daily' => $this->daily($billedInvoices, 'issue_date', $previous, $today, 'SUM(total)')],
                'secondary' => ['label' => 'Cash collected', 'basis' => 'Payment date · includes payments on older invoices',
                    'daily' => $this->daily(Payment::query()->whereIn('invoice_id', (clone $billedInvoices)->select('id')),
                        'payment_date', $previous, $today, 'SUM(amount)')],
            ], $recent, $today, true);
        }
        if ($finance) {
            $overdue = Invoice::query()->openReceivable()->visibleTo($user)
                ->whereDate('issue_date', '<=', $today)->whereDate('due_date', '<', $today);
            $receivables = ['amount' => (float) (clone $overdue)->sum('balance_due'), 'count' => (clone $overdue)->count()];
            if ($receivables['count']) {
                $oldest = $overdue->oldest('due_date')->orderBy('id')->first(['id', 'invoice_number', 'due_date']);
                if ($oldest) {
                    $actions[] = [
                        'title' => $oldest->invoice_number, 'note' => 'Oldest overdue invoice',
                        'status' => (int) $oldest->due_date->diffInDays($today).'d overdue',
                        'tone' => 'danger', 'url' => route('invoices.show', $oldest),
                    ];
                }
            }
        }

        $actions = array_merge($actions, $items->take(4)->map(fn (array $item) => [
            'title' => $item['title'], 'note' => $item['type'].' · '.$item['reference'],
            'status' => match (true) {
                $item['days_left'] < 0 => abs($item['days_left']).'d overdue',
                $item['days_left'] === 0 => 'Due today',
                default => 'Due '.$item['due_on']->format('d M'),
            },
            'tone' => $item['days_left'] < 0 ? 'danger' : ($item['days_left'] === 0 ? 'warning' : 'normal'),
            'url' => $item['portal_url'],
        ])->all());

        $backlog = $this->backlog($openTasks, $openAssignments, $today);
        $departmentWorkload = $company
            ? $this->departmentWorkload($openTasks, $openAssignments)
            : collect();

        return [
            'dashboardTitle' => match ($user->role) {
                User::ROLE_DIRECTOR => 'Director Overview',
                User::ROLE_MANAGING_DIRECTOR => 'Managing Director Overview',
                User::ROLE_BUSINESS_ADMIN => 'Operations Overview',
                User::ROLE_RECEPTION => 'Front Desk Overview',
                default => 'My Work Overview',
            },
            'finance' => $finance,
            'companyWorkload' => $company,
            'today' => $today,
            'trend' => $trend,
            'directorTrend' => $directorTrend,
            'workTrend' => $workTrend,
            'recentRange' => $this->dateRange($recent, $today->subDay()),
            'previousRange' => $this->dateRange($previous, $recent->subDay()),
            'workload' => $workload,
            'backlog' => $backlog,
            'departmentWorkload' => $departmentWorkload,
            'receivables' => $receivables,
            'actions' => array_slice($actions, 0, 6),
            'departmentDonut' => $this->departmentDonut($departmentWorkload),
            'projectScopes' => \App\Models\ProjectScope::query()
                ->with(['project', 'quotation'])
                ->when(! $user->seesAllDepartments(), fn ($q) => $q->where('department_id', $user->department_id))
                ->where('status', '!=', \App\Models\ProjectScope::STATUS_QUOTED)
                ->orderBy('due_date')
                ->limit(5)
                ->get(),
            'performanceSnapshot' => $this->performanceSnapshot($user, $today),
            'taskDeadlines' => $this->taskDeadlines($items),
            'deadlineCounts' => [
                'Overdue' => $items->where('days_left', '<', 0)->count(),
                'Due today' => $items->where('days_left', 0)->count(),
                'Next '.ReminderService::DASHBOARD_WINDOW_DAYS.' days' => $items->where('days_left', '>', 0)->count(),
            ],
        ];
    }

    private function teamAssignments(Builder $query, User $user): void
    {
        $query->where(function (Builder $scope) use ($user): void {
            $scope->where('assigned_user_id', $user->id)->orWhere('created_by', $user->id);
            if ($user->department_id !== null) {
                $scope->orWhere('department_id', $user->department_id);
            }
        });
    }

    private function backlog(Builder $tasks, Builder $assignments, CarbonImmutable $today): array
    {
        $todayDate = $today->toDateString();
        $weekAgo = $today->subDays(7)->toDateString();
        $bands = [
            '8+ days overdue' => 0,
            '1–7 days overdue' => 0,
            'Due today or later' => 0,
            'No due date' => 0,
        ];
        $overdueTasks = 0;
        foreach ([$tasks, $assignments] as $query) {
            $row = (clone $query)->toBase()->selectRaw(
                'SUM(CASE WHEN due_date < ? THEN 1 ELSE 0 END) AS older,
                 SUM(CASE WHEN due_date >= ? AND due_date < ? THEN 1 ELSE 0 END) AS recent,
                 SUM(CASE WHEN due_date >= ? THEN 1 ELSE 0 END) AS upcoming,
                 SUM(CASE WHEN due_date IS NULL THEN 1 ELSE 0 END) AS undated',
                [$weekAgo, $weekAgo, $todayDate, $todayDate],
            )->first();
            if ($query === $tasks) {
                $overdueTasks = (int) $row->older + (int) $row->recent;
            }
            $bands['8+ days overdue'] += (int) $row->older;
            $bands['1–7 days overdue'] += (int) $row->recent;
            $bands['Due today or later'] += (int) $row->upcoming;
            $bands['No due date'] += (int) $row->undated;
        }

        return ['bands' => $bands, 'overdue' => $bands['8+ days overdue'] + $bands['1–7 days overdue'],
            'overdueTasks' => $overdueTasks, 'total' => array_sum($bands)];
    }

    private function deadlineItems(User $user): Collection
    {
        $assigned = $this->deadlines->filterAssignments($this->reminders->upcomingItems(), $user);
        $tenderIds = $assigned->where('type', 'Tender Proposal')->pluck('model.id');
        $quotationIds = $assigned->where('type', 'Quotation')->pluck('model.id');
        $tenders = $user->hasRole(User::ROLE_RECEPTION) ? collect()
            : TenderProposal::query()->visibleTo($user)->whereKey($tenderIds->all())->pluck('id');
        $quotations = Quotation::query()->visibleTo($user)->whereKey($quotationIds->all())->pluck('id');
        $assigned = $assigned->filter(function (array $item) use ($tenders, $quotations, $user): bool {
            if ($user->department_id === null && ! $user->deadlinesArePersonalOnly()) {
                return false;
            }

            return $item['model'] instanceof TenderProposal
                ? $tenders->contains($item['model']->id)
                : $quotations->contains($item['model']->id);
        });
        $tasks = $this->deadlines->taskItems($user)->filter(fn (array $item) =>
            $user->department_id !== null || $user->deadlinesArePersonalOnly()
            || $item['model']->assigned_to === $user->id || $item['model']->created_by === $user->id);

        return $assigned->concat($tasks)->sortBy('days_left')->values();
    }

    private function approvalActions(User $user): array
    {
        if (! $user->canAccessModule('approvals')) {
            return [];
        }
        $queues = [];
        if ($user->canReleaseRequisitionFunds()) {
            $queues['Funds to release'] = Requisition::query()->where('status', Requisition::STATUS_APPROVED)->count();
        }
        if ($user->canApproveRequisitions()) {
            $queues['Requisitions awaiting approval'] = Requisition::query()
                ->whereIn('status', [Requisition::STATUS_SUBMITTED, Requisition::STATUS_IN_REVIEW])->count();
        }
        if ($user->canApproveFinance() && ! $user->isReadOnly() && $user->canAccessSalesWork()) {
            $queues['Sales quotations awaiting approval'] = SalesQuotation::query()->visibleTo($user)
                ->where('status', SalesQuotation::STATUS_SUBMITTED)->count();
        }

        return collect($queues)->filter()->map(fn (int $count, string $title) => [
            'title' => $title, 'note' => 'Open approvals', 'status' => (string) $count,
            'tone' => 'warning', 'url' => route('approvals.index'),
        ])->values()->all();
    }

    private function departmentWorkload(Builder $tasks, Builder $assignments): Collection
    {
        $counts = collect();
        foreach ([$tasks, $assignments] as $query) {
            $groups = $query->toBase()->selectRaw('department_id, COUNT(*) as total')->groupBy('department_id')->get();
            foreach ($groups as $group) {
                $key = $group->department_id ?? 'unassigned';
                $counts->put($key, $counts->get($key, 0) + (int) $group->total);
            }
        }
        $top = $counts->sortDesc()->take(5);
        $names = Department::query()->whereKey($top->keys()->filter(fn ($id) => is_int($id))->all())->pluck('name', 'id');

        return $top->map(fn ($count, $key) => [
            'label' => $names[$key] ?? 'Unassigned', 'values' => ['count' => $count],
            'departmentId' => is_int($key) ? $key : null,
        ])->values();
    }

    private function daily(Builder $query, string $date, CarbonImmutable $from, CarbonImmutable $until, string $aggregate = 'COUNT(*)'): Collection
    {
        return (clone $query)->toBase()->where($date, '>=', $from->toDateString())->where($date, '<', $until->toDateString())
            ->selectRaw("DATE({$date}) as day, {$aggregate} as total")
            ->groupByRaw("DATE({$date})")->pluck('total', 'day');
    }

    private function trend(array $series, CarbonImmutable $recent, CarbonImmutable $today, bool $finance): array
    {
        $points = [];
        $peak = 0;
        foreach ($series as &$entry) {
            $entry['current'] = (float) $entry['daily']->filter(fn ($value, $day) => $day >= $recent->toDateString())->sum();
            $entry['previous'] = (float) $entry['daily']->filter(fn ($value, $day) => $day < $recent->toDateString())->sum();
        }
        unset($entry);
        for ($date = $recent; $date->lt($today); $date = $date->addDay()) {
            $point = ['label' => $date->format('D j')];
            foreach ($series as $key => $entry) {
                $point[$key] = (float) $entry['daily']->get($date->toDateString(), 0);
                $peak = max($peak, $point[$key]);
            }
            $points[] = $point;
        }
        $magnitude = 10 ** floor(log10(max(1, $peak)));
        $axis = max(2, ceil($peak / $magnitude * 2) / 2 * $magnitude);
        if (! $finance) {
            $axis = ceil($axis / 2) * 2;
        }

        return ['points' => $points, 'series' => $series, 'peak' => $peak, 'axis' => $axis];
    }

    private function dateRange(CarbonImmutable $start, CarbonImmutable $end): string
    {
        return $start->format('j M').' – '.$end->format('j M Y');
    }

    /**
     * Company performance as proportions — for the business admin, who sees
     * how the business is doing without individual amounts.
     *
     * @return array{collection_rate: float, expense_ratio: float, outstanding_share: float, growth: float}
     */
    private function performanceSnapshot(User $user, CarbonImmutable $today): array
    {
        $invoiced = (float) \App\Models\Invoice::query()->visibleTo($user)
            ->whereNotIn('status', [\App\Models\Invoice::STATUS_DRAFT, \App\Models\Invoice::STATUS_CANCELLED])
            ->sum('total');
        $collected = (float) \App\Models\Invoice::query()->visibleTo($user)
            ->whereNotIn('status', [\App\Models\Invoice::STATUS_DRAFT, \App\Models\Invoice::STATUS_CANCELLED])
            ->sum('amount_paid');
        $outstanding = (float) \App\Models\Invoice::query()->visibleTo($user)->openReceivable()->sum('balance_due');
        $expenses = (float) \App\Models\Expense::query()->sum('amount');

        $thisMonth = (float) \App\Models\Invoice::query()->visibleTo($user)
            ->whereNotIn('status', [\App\Models\Invoice::STATUS_DRAFT, \App\Models\Invoice::STATUS_CANCELLED])
            ->whereYear('issue_date', $today->year)->whereMonth('issue_date', $today->month)->sum('total');
        $lastMonth = (float) \App\Models\Invoice::query()->visibleTo($user)
            ->whereNotIn('status', [\App\Models\Invoice::STATUS_DRAFT, \App\Models\Invoice::STATUS_CANCELLED])
            ->whereYear('issue_date', $today->subMonth()->year)->whereMonth('issue_date', $today->subMonth()->month)->sum('total');

        return [
            'collection_rate' => $invoiced > 0 ? round($collected / $invoiced * 100, 1) : 0.0,
            'expense_ratio' => $invoiced > 0 ? round($expenses / $invoiced * 100, 1) : 0.0,
            'outstanding_share' => $invoiced > 0 ? round($outstanding / $invoiced * 100, 1) : 0.0,
            'growth' => $lastMonth > 0 ? round(($thisMonth - $lastMonth) / $lastMonth * 100, 1) : 0.0,
        ];
    }

    /**
     * The next task deadlines, so the dashboard shows when work is due.
     *
     * @return \Illuminate\Support\Collection<int, array{title: string, due: CarbonImmutable, days: int, url: string}>
     */
    private function taskDeadlines($items): \Illuminate\Support\Collection
    {
        return $items
            ->filter(fn (array $item): bool => ($item['type'] ?? null) === 'Task')
            ->take(6)
            ->map(fn (array $item): array => [
                'title' => $item['title'],
                'due' => CarbonImmutable::parse($item['due_on']),
                'days' => (int) $item['days_left'],
                'url' => $item['portal_url'],
            ])
            ->values();
    }

    /**
     * Donut data for the department split: segments and a ready-made gradient.
     *
     * @param  \Illuminate\Support\Collection  $workload
     * @return array{style: string, segments: array<int, array{label: string, count: int, color: string}>}
     */
    private function departmentDonut($workload): array
    {
        $palette = ['#087aa5', '#0f766e', '#7c3aed', '#d97706', '#be123c', '#475569'];
        $total = max(1, (int) $workload->sum(fn ($row) => $row['values']['count']));
        $segments = [];
        $stops = [];
        $cursor = 0.0;

        foreach ($workload->values() as $index => $row) {
            $count = (int) $row['values']['count'];
            $share = $count / $total * 100;
            $color = $palette[$index % count($palette)];
            $segments[] = ['label' => $row['label'], 'count' => $count, 'color' => $color];
            $stops[] = $color.' '.round($cursor, 2).'% '.round($cursor + $share, 2).'%';
            $cursor += $share;
        }

        return [
            'style' => $stops === [] ? 'background: #e5e7eb' : 'background: conic-gradient('.implode(', ', $stops).')',
            'segments' => $segments,
        ];
    }

}
