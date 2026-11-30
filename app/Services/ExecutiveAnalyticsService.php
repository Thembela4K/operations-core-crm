<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SalesQuotation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers behind the director's analytical view: income streams, expense
 * mix, and the monthly trend between the two, within a chosen date window.
 */
class ExecutiveAnalyticsService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Carbon $from, Carbon $to): array
    {
        $invoices = Invoice::query()
            ->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to)
            ->get(['issue_date', 'total', 'status']);

        $payments = Payment::query()
            ->whereDate('payment_date', '>=', $from)->whereDate('payment_date', '<=', $to)
            ->get(['payment_date', 'amount']);

        $expenses = Expense::query()
            ->whereDate('expense_date', '>=', $from)->whereDate('expense_date', '<=', $to)
            ->get(['expense_date', 'total_amount', 'category']);

        $pipeline = SalesQuotation::query()
            ->whereDate('issue_date', '>=', $from)->whereDate('issue_date', '<=', $to)
            ->whereIn('status', [SalesQuotation::STATUS_SENT, SalesQuotation::STATUS_ACCEPTED, SalesQuotation::STATUS_APPROVED])
            ->sum('total');

        // Donut: where the money comes from.
        $streams = collect([
            'Invoiced' => round((float) $invoices->sum('total'), 2),
            'Payments received' => round((float) $payments->sum('amount'), 2),
            'Sales pipeline' => round((float) $pipeline, 2),
        ])->filter(fn ($value) => $value > 0);

        // Donut: where it goes.
        $expenseMix = $expenses
            ->groupBy('category')
            ->map(fn (Collection $rows) => round((float) $rows->sum('total_amount'), 2))
            ->sortDesc();

        // Trend: month by month.
        $months = $this->months($from, $to);

        $trend = collect($months)->map(function (Carbon $month) use ($invoices, $expenses, $payments): array {
            $key = $month->format('Y-m');

            return [
                'label' => $month->format('M'),
                'income' => round((float) $invoices->filter(fn ($i) => $i->issue_date?->format('Y-m') === $key)->sum('total'), 2),
                'collected' => round((float) $payments->filter(fn ($p) => $p->payment_date?->format('Y-m') === $key)->sum('amount'), 2),
                'expenses' => round((float) $expenses->filter(fn ($e) => $e->expense_date?->format('Y-m') === $key)->sum('total_amount'), 2),
            ];
        });

        return [
            'streams' => $streams,
            'expenseMix' => $expenseMix,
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
