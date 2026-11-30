<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PurchaseRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Debtors and creditors: the four-column picture the business asked for —
 * Name, Amount, Status, Balance — plus entries a director records by hand and
 * a notes panel under the tables.
 */
class LedgerController extends Controller
{
    public const NOTES_KEY = 'ledger_notes';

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
            'notes' => AppSetting::valueFor(self::NOTES_KEY, ''),
            'canEdit' => $request->user()->canManageLedger(),
        ]);
    }

    public function storeEntry(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);

        $data = $request->validate([
            'type' => ['required', 'in:debtor,creditor'],
            'name' => ['required', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'min:0'],
            'balance' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:'.implode(',', LedgerEntry::STATUSES)],
            'entry_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $data['created_by'] = $request->user()->id;
        LedgerEntry::query()->create($data);

        return back()->with('success', ucfirst($data['type']).' recorded.');
    }

    public function updateEntry(Request $request, LedgerEntry $entry): RedirectResponse
    {
        $this->authorizeEdit($request);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0'],
            'balance' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'in:'.implode(',', LedgerEntry::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $entry->update($data);

        return back()->with('success', 'Entry updated.');
    }

    public function destroyEntry(Request $request, LedgerEntry $entry): RedirectResponse
    {
        $this->authorizeEdit($request);
        $entry->delete();

        return back()->with('success', 'Entry removed.');
    }

    public function saveNotes(Request $request): RedirectResponse
    {
        $this->authorizeEdit($request);

        $data = $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        AppSetting::query()->updateOrCreate(
            ['key' => self::NOTES_KEY],
            ['value' => $data['notes'] ?? ''],
        );

        return back()->with('success', 'Notes saved.');
    }

    /**
     * Clients who owe us money, plus anything recorded by hand.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function debtors(): Collection
    {
        $derived = Invoice::query()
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
                    'entry' => null,
                ];
            });

        return $derived->concat($this->manualEntries(LedgerEntry::TYPE_DEBTOR))->values();
    }

    /**
     * People we owe money to: supplier purchases, recorded expenses, and
     * anything recorded by hand.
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
                    'entry' => null,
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
                'entry' => null,
            ]);

        return $purchases
            ->concat($expenses)
            ->concat($this->manualEntries(LedgerEntry::TYPE_CREDITOR))
            ->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function manualEntries(string $type): Collection
    {
        return LedgerEntry::query()
            ->where('type', $type)
            ->orderBy('due_date')
            ->get()
            ->map(fn (LedgerEntry $entry): array => [
                'name' => $entry->name,
                'reference' => $entry->reference,
                'amount' => round((float) $entry->amount, 2),
                'balance' => round((float) $entry->balance, 2),
                'status' => $entry->status,
                'due' => $entry->due_date,
                'entry' => $entry,
            ]);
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

    private function authorizeEdit(Request $request): void
    {
        if (! $request->user()->canManageLedger()) {
            abort(403);
        }
    }
}
