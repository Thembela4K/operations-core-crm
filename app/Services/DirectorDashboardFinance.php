<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DirectorDashboardFinance
{
    public const RANGES = [
        '6m' => '6 complete months',
        '12m' => '12 complete months',
        '90d' => '90 complete days',
        '30d' => '30 complete days',
    ];

    public function build(User $user, CarbonImmutable $today, string $range, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): ?array
    {
        if (! in_array($user->role, [User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR], true)
            || ! $user->canAccessModule('finance')) {
            return null;
        }

        $custom = $from !== null && $to !== null && $from->lt($to);

        if ($custom) {
            $range = 'custom';
            $start = $from->startOfDay();
            $end = $to->addDay()->startOfDay();
            $span = $start->diffInDays($end);
            $previous = $start->subDays($span);
            $step = $span <= 62 ? max(1, (int) ceil($span / 6)) : null;
            $days = $step;
        } else {
            $range = isset(self::RANGES[$range]) ? $range : '6m';
            $days = match ($range) { '30d' => 30, '90d' => 90, default => null };
            $months = $range === '12m' ? 12 : 6;
            $end = $days ? $today : $today->startOfMonth();
            $start = $days ? $end->subDays($days) : $end->subMonths($months);
            $previous = $days ? $start->subDays($days) : $start->subMonths($months);
            $step = $days ? intdiv($days, 6) : null;
        }

        $invoices = Invoice::query()->visibleTo($user)->whereNotIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_CANCELLED]);
        $sources = [
            'receipts' => $this->daily(Payment::query()->whereIn('invoice_id', (clone $invoices)->select('id')),
                'payment_date', 'amount', $previous, $end),
            'expenses' => $this->daily(Expense::query()->visibleTo($user)->whereIn('status', ['Recorded', 'Paid']),
                'expense_date', 'total_amount', $previous, $end),
            'billed' => $this->daily($invoices, 'issue_date', 'total', $previous, $end),
        ];

        // Expense amounts by category and day, for the stacked bars.
        $expenseRows = (clone Expense::query()->visibleTo($user)->whereIn('status', ['Recorded', 'Paid']))
            ->toBase()
            ->where('expense_date', '>=', $previous->toDateString())
            ->where('expense_date', '<', $end->toDateString())
            ->selectRaw('DATE(expense_date) as day, category, SUM(total_amount) as amount')
            ->groupByRaw('DATE(expense_date), category')
            ->get();

        $categories = $expenseRows->pluck('category')->filter()->unique()->sort()->values();

        $points = [];
        for ($day = $start; $day->lt($end); $day = $next) {
            $candidate = $step ? $day->addDays($step) : $day->addMonth();
            $next = $candidate->lt($end) ? $candidate : $end;
            $values = $this->totals($sources, $day, $next);
            $from = $day->toDateString();
            $until = $next->toDateString();
            $byCategory = $expenseRows
                ->filter(fn ($row) => $row->day >= $from && $row->day < $until)
                ->groupBy('category')
                ->map(fn (Collection $rows) => round((float) $rows->sum('amount'), 2));

            $points[] = [
                'label' => $days ? $day->format('j M').'–'.$next->subDay()->format('j M') : $day->format('M'),
                'shortLabel' => $days ? $day->format('j M') : $day->format('M'),
                'range' => $this->window($day, $next),
                'receipts' => $values['receipts'], 'expenses' => $values['expenses'],
                'by_category' => $categories->mapWithKeys(fn ($category) => [$category => (float) ($byCategory[$category] ?? 0)])->all(),
            ];
        }
        $current = $this->totals($sources, $start, $end);
        $prior = $this->totals($sources, $previous, $start);
        $hasPriorRecords = collect($sources)->contains(fn (Collection $rows) => $rows->isNotEmpty()
            && $rows->keys()->min() < $start->toDateString());
        $values = collect($points)->flatMap(fn (array $point) => [$point['receipts'], $point['expenses']])->push(0);
        $magnitude = 10 ** floor(log10(max(1, $values->max() - $values->min())));
        $step = $magnitude / 2;
        $lower = floor($values->min() / $step) * $step;
        $upper = max($lower + $step, ceil($values->max() / $step) * $step);

        return [
            'range' => $range, 'options' => self::RANGES,
            'bucket' => $step ? '6 intervals' : 'By month',
            'currentRange' => $this->window($start, $end), 'priorRange' => $this->window($previous, $start),
            'current' => $current, 'prior' => $prior, 'points' => $points, 'hasPriorRecords' => $hasPriorRecords,
            'lower' => $lower, 'upper' => $upper,
            'categories' => $categories->all(),
            'undercovered' => collect($points)->filter(fn (array $point) => $point['receipts'] < $point['expenses'])->count(),
            'active' => $values->contains(fn ($value) => $value != 0),
        ];
    }

    private function daily(Builder $query, string $date, string $amount, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return (clone $query)->toBase()->where($date, '>=', $from->toDateString())->where($date, '<', $until->toDateString())
            ->selectRaw("DATE({$date}) as day, SUM({$amount}) as amount")->groupByRaw("DATE({$date})")->pluck('amount', 'day');
    }

    private function totals(array $sources, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $from = $start->toDateString();
        $until = $end->toDateString();
        $totals = array_map(fn (Collection $rows) => round((float) $rows
            ->filter(fn ($amount, $day) => $day >= $from && $day < $until)->sum(), 2), $sources);
        $totals['difference'] = round($totals['receipts'] - $totals['expenses'], 2);

        return $totals;
    }

    private function window(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $last = $end->subDay();

        return $start->format($start->year === $last->year ? 'j M' : 'j M Y').' – '.$last->format('j M Y');
    }
}
