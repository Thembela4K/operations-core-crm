<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Requisition;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Accountability dashboard: who is carrying overdue work, how much money is
 * overdue by department, and what has been sitting longest.
 */
class AccountabilityController extends Controller
{
    public function index(Request $request): View
    {
        $today = now()->startOfDay();

        $overdueTasks = CrmTask::query()
            ->whereNotNull('assigned_to')
            ->whereIn('status', [CrmTask::STATUS_TO_DO, CrmTask::STATUS_IN_PROGRESS, CrmTask::STATUS_BLOCKED])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->get(['assigned_to', 'department_id', 'title', 'due_date']);

        $overdueAssignments = Assignment::query()
            ->whereIn('workflow_status', Assignment::OPEN_STATUSES)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->get(['assigned_user_id', 'department_id', 'title', 'assignee_name', 'due_date']);

        $overdueInvoices = Invoice::query()
            ->with('client')
            ->openReceivable()
            ->whereDate('issue_date', '<=', $today)
            ->whereDate('due_date', '<', $today)
            ->get();

        $pendingRequisitions = Requisition::query()
            ->whereIn('status', [Requisition::STATUS_SUBMITTED, Requisition::STATUS_IN_REVIEW])
            ->get(['department_id', 'title']);

        $departments = Department::query()->orderBy('name')->get()->keyBy('id');

        return view('reports.accountability', [
            'people' => $this->byPerson($overdueTasks, $overdueAssignments, $today),
            'departments' => $this->byDepartment($overdueInvoices, $pendingRequisitions, $departments),
            'bands' => $this->escalationBands($overdueTasks, $overdueAssignments, $overdueInvoices, $today),
            'totals' => [
                'tasks' => $overdueTasks->count(),
                'assignments' => $overdueAssignments->count(),
                'invoices' => $overdueInvoices->count(),
                'money' => round((float) $overdueInvoices->sum('balance_due'), 2),
                'requisitions' => $pendingRequisitions->count(),
            ],
        ]);
    }

    /**
     * Overdue work per person.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function byPerson(Collection $tasks, Collection $assignments, $today): Collection
    {
        $rows = [];

        foreach ($tasks as $task) {
            $id = $task->assigned_to;
            $rows[$id] ??= ['name' => null, 'department' => null, 'tasks' => 0, 'assignments' => 0, 'oldest' => 0];
            $rows[$id]['tasks']++;
            $rows[$id]['oldest'] = max($rows[$id]['oldest'], (int) $task->due_date->diffInDays($today));
        }

        foreach ($assignments as $assignment) {
            $id = $assignment->assigned_user_id;
            $key = $id ?? 'name:'.$assignment->assignee_name;
            $rows[$key] ??= ['name' => $assignment->assignee_name, 'department' => null, 'tasks' => 0, 'assignments' => 0, 'oldest' => 0];
            $rows[$key]['assignments']++;
            $rows[$key]['oldest'] = max($rows[$key]['oldest'], (int) $assignment->due_date->diffInDays($today));
        }

        $users = User::query()->with('department')->whereIn('id', array_filter(array_keys($rows), 'is_int'))->get()->keyBy('id');

        return collect($rows)
            ->map(function (array $row, $id) use ($users) {
                $user = is_int($id) ? $users->get($id) : null;

                return [
                    'name' => $user?->name ?? $row['name'] ?? 'Unassigned',
                    'department' => $user?->department?->name ?? '—',
                    'tasks' => $row['tasks'],
                    'assignments' => $row['assignments'],
                    'total' => $row['tasks'] + $row['assignments'],
                    'oldest' => $row['oldest'],
                ];
            })
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Overdue money and pending approvals per department.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function byDepartment(Collection $invoices, Collection $requisitions, Collection $departments): Collection
    {
        $rows = [];

        foreach ($invoices as $invoice) {
            $id = $invoice->department_id ?? 0;
            $rows[$id] ??= ['name' => $departments->get($id)?->name ?? 'Company-wide', 'invoices' => 0, 'money' => 0.0, 'requisitions' => 0];
            $rows[$id]['invoices']++;
            $rows[$id]['money'] = round($rows[$id]['money'] + (float) $invoice->balance_due, 2);
        }

        foreach ($requisitions as $requisition) {
            $id = $requisition->department_id ?? 0;
            $rows[$id] ??= ['name' => $departments->get($id)?->name ?? 'Company-wide', 'invoices' => 0, 'money' => 0.0, 'requisitions' => 0];
            $rows[$id]['requisitions']++;
        }

        return collect($rows)->sortByDesc('money')->values();
    }

    /**
     * How old the overdue items are: 1–7, 8–14, 15–30 and beyond.
     *
     * @return array<string, int>
     */
    private function escalationBands(Collection $tasks, Collection $assignments, Collection $invoices, $today): array
    {
        $bands = ['1–7 days' => 0, '8–14 days' => 0, '15–30 days' => 0, 'Over 30 days' => 0];

        $dates = $tasks->pluck('due_date')
            ->merge($assignments->pluck('due_date'))
            ->merge($invoices->pluck('due_date'));

        foreach ($dates->filter() as $date) {
            $days = (int) $date->diffInDays($today);

            match (true) {
                $days <= 7 => $bands['1–7 days']++,
                $days <= 14 => $bands['8–14 days']++,
                $days <= 30 => $bands['15–30 days']++,
                default => $bands['Over 30 days']++,
            };
        }

        return $bands;
    }
}
