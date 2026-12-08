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
    public function __construct(private DeadlineService $deadlines, private ReminderService $reminders) {}

    public function build(User $user): array
    {
        $today = today()->toImmutable();
        // Compare complete calendar days so an unfinished day does not depress the trend.
        $recent = $today->subDays(7);
        $previous = $today->subDays(14);
        $company = $user->canSeeCompanyDeadlines();
        $finance = $user->canAccessModule('finance');
        $tasks = CrmTask::query()->visibleTo($user);
        $assignments = Assignment::query()->visibleTo($user)->where('kind', Assignment::KIND_WORK);
        if (! $company) {
            $this->teamWork($tasks, $user, 'assigned_to');
            $this->teamWork($assignments, $user, 'assigned_user_id');
        }
        if ($user->hasRole(User::ROLE_RECEPTION)) {
            $assignments->where(fn (Builder $query) => $query->whereNull('assignable_type')->orWhere('assignable_type', '!=', TenderProposal::class));
        }

        $openTasks = (clone $tasks)->whereIn('status', [CrmTask::STATUS_TO_DO, CrmTask::STATUS_IN_PROGRESS, CrmTask::STATUS_BLOCKED]);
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

        if ($finance) {
            $billedInvoices = Invoice::query()->visibleTo($user)->whereNotIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_CANCELLED]);
            $series = [
                'primary' => ['label' => 'Invoiced sales', 'basis' => 'Invoice issue date · includes VAT',
                    'daily' => $this->daily($billedInvoices, 'issue_date', $previous, $today, 'SUM(total)')],
                'secondary' => ['label' => 'Cash collected', 'basis' => 'Payment date · includes payments on older invoices',
                    'daily' => $this->daily(Payment::query()->whereIn('invoice_id', (clone $billedInvoices)->select('id')),
                        'payment_date', $previous, $today, 'SUM(amount)')],
            ];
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
        } else {
            $series = [
                'primary' => ['label' => 'Week Plan entries', 'basis' => 'Tasks marked done with a completion date',
                    'daily' => $this->daily($tasks->where('status', CrmTask::STATUS_DONE), 'completed_at', $previous, $today)],
                'secondary' => ['label' => 'Assignments', 'basis' => 'Work assignments marked completed',
                    'daily' => $this->daily($assignments->where('workflow_status', 'Completed'), 'completed_at', $previous, $today)],
            ];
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
            'trend' => $this->trend($series, $recent, $today, $finance),
            'recentRange' => $this->dateRange($recent, $today->subDay()),
            'previousRange' => $this->dateRange($previous, $recent->subDay()),
            'workload' => $workload,
            'departmentWorkload' => $departmentWorkload,
            'receivables' => $receivables,
            'actions' => array_slice($actions, 0, 6),
            'deadlineCounts' => [
                'Overdue' => $items->where('days_left', '<', 0)->count(),
                'Due today' => $items->where('days_left', 0)->count(),
                'Next '.ReminderService::DASHBOARD_WINDOW_DAYS.' days' => $items->where('days_left', '>', 0)->count(),
            ],
        ];
    }

    private function teamWork(Builder $query, User $user, string $assignee): void
    {
        $query->where(function (Builder $scope) use ($user, $assignee): void {
            $scope->where($assignee, $user->id)->orWhere('created_by', $user->id);
            if ($user->department_id !== null) {
                $scope->orWhere('department_id', $user->department_id);
            }
        });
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

        return $top->map(fn ($count, $key) => ['label' => $names[$key] ?? 'Unassigned', 'values' => ['count' => $count]])->values();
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
}
