<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Requisition;
use App\Models\SalesQuotation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CompanyReportService
{
    public const FINANCIAL_METRICS = [
        'billed' => ['label' => 'Invoiced sales', 'basis' => 'By invoice issue date, including VAT'],
        'collected' => ['label' => 'Cash collected', 'basis' => 'By payment date, across invoice periods'],
        'expenses' => ['label' => 'Recorded expenses', 'basis' => 'Recorded or paid expenses, by expense date'],
    ];

    public function build(User $user, string $period, ?int $department, Collection $departments): array
    {
        $today = today()->toImmutable();
        $quarter = str_ends_with($period, 'quarter');
        $months = $quarter ? 3 : 1;
        $start = $quarter ? $today->startOfQuarter() : $today->startOfMonth();
        if (str_starts_with($period, 'last-')) {
            $start = $start->subMonthsNoOverflow($months);
        }
        $previousStart = $start->subMonthsNoOverflow($months);
        $periodEnd = $start->addMonthsNoOverflow($months)->subDay();
        $end = $today->min($periodEnd);
        $partial = $end->lt($periodEnd);
        $previousEnd = $start->subDay();
        if ($partial) {
            $previousEnd = $previousEnd->min($previousStart->addDays($start->diffInDays($end)));
        }

        $invoices = $this->department(Invoice::query()->visibleTo($user), $department);
        $billed = (clone $invoices)->whereNotIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_CANCELLED]);
        $payments = Payment::query()->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereIn('invoices.id', (clone $billed)->select('invoices.id'));
        $expenses = $this->department(Expense::query()->visibleTo($user), $department)
            ->whereIn('status', ['Recorded', 'Paid']);

        $daily = [
            'billed' => $this->dailyTotals($billed, 'issue_date', 'department_id', 'total', $previousStart, $end),
            'collected' => $this->dailyTotals($payments, 'payments.payment_date', 'invoices.department_id', 'payments.amount', $previousStart, $end),
            'expenses' => $this->dailyTotals($expenses, 'expense_date', 'department_id', 'total_amount', $previousStart, $end),
        ];
        $selected = $daily;
        $metrics = [];
        foreach ($daily as $key => $rows) {
            $selected[$key] = $rows->whereBetween('day', [$start->toDateString(), $end->toDateString()]);
            $actual = round((float) $selected[$key]->sum('amount'), 2);
            $prior = round((float) $rows->whereBetween('day', [$previousStart->toDateString(), $previousEnd->toDateString()])->sum('amount'), 2);
            $metrics[$key] = [
                'actual' => $actual, 'prior' => $prior, 'change' => round($actual - $prior, 2),
                'percent' => $prior > 0 ? ($actual - $prior) / $prior * 100 : null,
            ];
        }

        $olderCollections = (clone $payments)
            ->where('payments.payment_date', '>=', $start->toDateString())
            ->where('payments.payment_date', '<', $end->addDay()->toDateString())
            ->where('invoices.issue_date', '<', $start->toDateString())->sum('payments.amount');
        $trend = $this->trend($selected, $start, $end, $quarter);
        $peak = $trend->max(fn (array $bucket) => max(array_intersect_key($bucket, self::FINANCIAL_METRICS))) ?? 0;
        $magnitude = 10 ** floor(log10(max($peak, 1)));
        $axis = max(1, ceil($peak / $magnitude * 2) / 2 * $magnitude);

        $receivables = $this->receivables($invoices, $today);
        $byDepartment = $this->compareDepartments($selected, $receivables['overdue'], $departments);
        $work = $this->department(Assignment::query()->visibleTo($user), $department)
            ->where('kind', Assignment::KIND_WORK);
        $openWork = (clone $work)->whereIn('workflow_status', Assignment::OPEN_STATUSES)
            ->where('created_at', '<', $today->addDay());
        $quotes = $this->department(SalesQuotation::query()->visibleTo($user), $department)
            ->where('status', SalesQuotation::STATUS_SUBMITTED);
        $requisitions = $this->department(Requisition::query()->visibleTo($user), $department)
            ->whereIn('status', [Requisition::STATUS_SUBMITTED, Requisition::STATUS_IN_REVIEW]);

        return [
            'today' => $today, 'start' => $start, 'end' => $end, 'previousStart' => $previousStart,
            'previousEnd' => $previousEnd, 'partial' => $partial, 'quarter' => $quarter,
            'metrics' => $metrics, 'olderCollections' => (float) $olderCollections,
            'trend' => $trend, 'axis' => $axis, 'receivables' => $receivables,
            'byDepartment' => $byDepartment,
            'operations' => [
                'completed' => $this->completed($work, $start, $end),
                'previousCompleted' => $this->completed($work, $previousStart, $previousEnd),
                'open' => (clone $openWork)->count(),
                'late' => (clone $openWork)->where('due_date', '<', $today->toDateString())->count(),
                'quotes' => (clone $quotes)->count(),
                'requisitions' => (clone $requisitions)->count(),
                'oldestQuote' => $quotes->min('submitted_at'),
                'oldestRequisition' => $requisitions->min('submitted_at'),
            ],
        ];
    }

    private function department(Builder $query, ?int $department): Builder
    {
        return $query->when($department !== null, fn (Builder $query) => $query->where('department_id', $department));
    }

    private function dailyTotals(Builder $query, string $date, string $department, string $amount, CarbonImmutable $start, CarbonImmutable $end): Collection
    {
        return (clone $query)->toBase()
            ->where($date, '>=', $start->toDateString())
            ->where($date, '<', $end->addDay()->toDateString())
            ->selectRaw("DATE({$date}) as day, {$department} as department_id, SUM({$amount}) as amount")
            ->groupByRaw("DATE({$date}), {$department}")->get();
    }

    private function trend(array $daily, CarbonImmutable $start, CarbonImmutable $end, bool $quarter): Collection
    {
        $points = collect();
        for ($from = $start; $from->lte($end); $from = $next) {
            $next = $quarter ? $from->addMonthNoOverflow() : $from->addDays(7);
            $until = $next->subDay()->min($end);
            $range = [$from->toDateString(), $until->toDateString()];
            $point = ['label' => $from->format('d M').' – '.$until->format('d M')];
            foreach ($daily as $key => $rows) {
                $point[$key] = round((float) $rows->whereBetween('day', $range)->sum('amount'), 2);
            }
            $points->push($point);
        }

        return $points;
    }

    private function receivables(Builder $invoices, CarbonImmutable $today): array
    {
        $rows = (clone $invoices)->openReceivable()
            ->where('issue_date', '<', $today->addDay()->toDateString())
            ->with('client:id,name')->get(['id', 'invoice_number', 'client_id', 'department_id', 'due_date', 'balance_due']);
        $overdue = $rows->filter(fn (Invoice $invoice) => $invoice->due_date?->lt($today));
        $bands = [
            'Not overdue' => ['count' => 0, 'amount' => 0],
            '1–30 days' => ['count' => 0, 'amount' => 0],
            '31–60 days' => ['count' => 0, 'amount' => 0],
            '61+ days' => ['count' => 0, 'amount' => 0],
            'No due date' => ['count' => 0, 'amount' => 0],
        ];
        foreach ($rows as $invoice) {
            $late = $invoice->due_date?->diffInDays($today, false);
            $band = match (true) {
                $late === null => 'No due date',
                $late <= 0 => 'Not overdue',
                $late <= 30 => '1–30 days',
                $late <= 60 => '31–60 days',
                default => '61+ days',
            };
            $bands[$band]['count']++;
            $bands[$band]['amount'] += (float) $invoice->balance_due;
        }
        $clients = $overdue->groupBy('client_id')->map(function (Collection $rows): array {
            $largest = $rows->sortByDesc('balance_due')->first();

            return [
                'name' => $largest->client?->name ?? 'Unknown client',
                'amount' => (float) $rows->sum('balance_due'), 'count' => $rows->count(),
                'invoice' => $largest,
            ];
        })->sortByDesc('amount')->take(5);

        return [
            'open' => (float) $rows->sum('balance_due'), 'count' => $rows->count(),
            'overdueTotal' => (float) $overdue->sum('balance_due'), 'overdueCount' => $overdue->count(),
            'bands' => $bands, 'clients' => $clients, 'overdue' => $overdue,
        ];
    }

    private function compareDepartments(array $current, Collection $overdue, Collection $departments): Collection
    {
        $data = collect();
        foreach ([...$current, 'overdue' => $overdue] as $metric => $rows) {
            $amount = $metric === 'overdue' ? 'balance_due' : 'amount';
            foreach ($rows->groupBy('department_id') as $id => $items) {
                $row = $data->get($id, ['name' => $departments->get($id, 'Unassigned')]);
                $row[$metric] = round((float) $items->sum($amount), 2);
                $data->put($id, $row);
            }
        }

        return $data->sortBy([['billed', 'desc'], ['collected', 'desc'], ['name', 'asc']]);
    }

    private function completed(Builder $work, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return (clone $work)->where('workflow_status', 'Completed')->where('completed_at', '>=', $start)
            ->where('completed_at', '<', $end->addDay())->count();
    }
}
