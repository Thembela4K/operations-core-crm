<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\PurchaseRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Debtors and creditors: the four-column picture the business asked for —
 * Name, Amount, Status, Balance.
 */
class LedgerController extends Controller
{
    public function index(Request $request): View
    {
        $debtors = $this->debtors();
        $creditors = $this->creditors();

        return view('ledger.index', [
            'debtors' => $debtors,
            'creditors' => $creditors,
            'debtorTotal' => round($debtors->sum('amount'), 2),
            'debtorBalance' => round($debtors->sum('balance'), 2),
            'creditorTotal' => round($creditors->sum('amount'), 2),
            'creditorBalance' => round($creditors->sum('balance'), 2),
        ]);
    }

    /**
     * Clients who owe us money.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function debtors(): Collection
    {
        return Invoice::query()
            ->with('client')
            ->whereNotIn('status', [Invoice::STATUS_CANCELLED])
            ->where('balance_due', '>', 0)
            ->orderBy('due_date')
            ->get()
            ->map(function (Invoice $invoice): array {
                $total = round((float) $invoice->total, 2);
                $balance = round((float) $invoice->balance_due, 2);

                return [
                    'name' => $invoice->client?->name ?? 'Unknown client',
                    'reference' => $invoice->invoice_number,
                    'amount' => $total,
                    'balance' => $balance,
                    'status' => $this->status($total, $balance, $invoice->due_date),
                    'due' => $invoice->due_date,
                ];
            });
    }

    /**
     * People we owe money to: supplier purchases and recorded expenses.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function creditors(): Collection
    {
        $purchases = PurchaseRecord::query()
            ->with('supplier')
            ->where('status', '!=', 'Paid')
            ->orderBy('expected_date')
            ->get()
            ->map(function (PurchaseRecord $purchase): array {
                $amount = round((float) $purchase->amount, 2);

                return [
                    'name' => $purchase->supplier?->name ?? 'Unknown supplier',
                    'reference' => $purchase->purchase_number,
                    'amount' => $amount,
                    'balance' => $amount,
                    'status' => $purchase->expected_date && $purchase->expected_date->isPast()
                        ? 'Overdue'
                        : 'Outstanding',
                    'due' => $purchase->expected_date,
                ];
            });

        $expenses = Expense::query()
            ->whereIn('status', ['Pending', 'Recorded'])
            ->orderBy('expense_date')
            ->get()
            ->map(fn (Expense $expense): array => [
                'name' => $expense->payee ?: 'Expense',
                'reference' => $expense->expense_number,
                'amount' => round((float) $expense->total_amount, 2),
                'balance' => round((float) $expense->total_amount, 2),
                'status' => 'Recorded',
                'due' => $expense->expense_date,
            ]);

        return $purchases->concat($expenses)->sortBy('due')->values();
    }

    private function status(float $amount, float $balance, $dueDate): string
    {
        $paid = round($amount - $balance, 2);

        if ($balance <= 0) {
            return 'Paid';
        }

        // Past its date, whatever has been paid so far, is still overdue.
        if ($dueDate !== null && $dueDate->isPast()) {
            return 'Overdue';
        }

        if ($paid > 0) {
            return 'Part paid';
        }

        return 'Outstanding';
    }
}
