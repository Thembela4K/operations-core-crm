<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesQuotation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers behind the director's analytical view: the month being examined,
 * the trend across the chosen window, and where the money sits.
 */
class ExecutiveAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to, ?Carbon $month = null): array
    {
        $month = ($month ?? now())->copy()->startOfMonth();
        $monthKey = $month->format('Y-m');

        $invoices = Invoice::query()
            ->whereDate('issue_date', '>=', $from->copy()->min($month))->whereDate('issue_date', '<=', $to->copy()->max($month->copy()->endOfMonth()))
            ->get(['issue_date', 'total', 'status']);

        $payments = Payment::query()
            ->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->get(['payment_date', 'amount']);

        $expenses = Expense::query()
            ->whereDate('expense_date', '>=', $from->copy()->min($month))->whereDate('expense_date', '<=', $to->copy()->max($month->copy()->endOfMonth()))
            ->get(['expense_date', 'total_amount', 'category']);

        $pipeline = SalesQuotation::query()
            ->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to)
            ->whereIn('status', [SalesQuotation::STATUS_SENT, SalesQuotation::STATUS_ACCEPTED, SalesQuotation::STATUS_APPROVED])
            ->sum('total');

        $monthExpenses = $expenses->filter(fn ($e) => $e->expense_date?->format('Y-m') === $monthKey);

        $trend = collect($this->months($from, $to))->map(function (Carbon $m) use ($invoices, $expenses): array {
            $key = $m->format('Y-m');

            return [
                'label' => $m->format('M'),
                'income' => round((float) $invoices->filter(fn ($i) => $i->issue_date?->format('Y-m') === $key)->sum('total'), 2),
                'expenses' => round((float) $expenses->filter(fn ($e) => $e->expense_date?->format('Y-m') === $key)->sum('total_amount'), 2),
            ];
        });

        return [
            'month' => [
                'label' => $month->format('F Y'),
                'value' => $month->format('Y-m'),
                'income' => round((float) $invoices->filter(fn ($i) => $i->issue_date?->format('Y-m') === $monthKey)->sum('total'), 2),
                'expenses' => round((float) $monthExpenses->sum('total_amount'), 2),
                'mix' => $monthExpenses->groupBy('category')
                    ->map(fn (Collection $rows) => round((float) $rows->sum('total_amount'), 2))
                    ->sortDesc(),
                'count' => $monthExpenses->count(),
            ],
            'trend' => $trend,
            'invoiced' => round((float) $invoices->sum('total'), 2),
            'collected' => round((float) $payments->sum('amount'), 2),
            'spent' => round((float) $expenses->sum('total_amount'), 2),
            'pipeline' => round((float) $pipeline, 2),
        ];
    }

    /**
     * @return array<int, Carbon>
     */
    private function months(Carbon $from, Carbon $to): array
    {
        $cursor = $from->copy()->startOfMonth();
        $months = [];

        while ($cursor->lte($to) && count($months) < 12) {
            $months[] = $cursor->copy();
            $cursor->addMonth();
        }

        return $months ?: [$from->copy()->startOfMonth()];
    }
}
