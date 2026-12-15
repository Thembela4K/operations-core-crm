<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Forwarding;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PurchaseRecord;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\CrmNotificationService;
use App\Services\FinanceRecordPdfService;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        if (! $request->filled('month')) {
            $request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
            ]);
        }
        $from = ! $request->filled('month') && $request->filled('from') ? $request->date('from') : null;
        $to = ! $request->filled('month') && $request->filled('to') ? $request->date('to') : null;

        // A month picked from the list wins over the raw date inputs.
        if ($request->filled('month')) {
            $monthStart = \Illuminate\Support\Carbon::parse($request->string('month')->toString().'-01');

            $from = $monthStart->copy()->startOfMonth();
            $to = $monthStart->copy()->endOfMonth();
        }

        $debtors = $this->debtors($from, $to);
        $creditors = $this->creditors($from, $to);

        return view('ledger.index', [
            'debtors' => $debtors,
            'creditors' => $creditors,
            'debtorTotal' => round($debtors->sum('amount'), 2),
            'debtorBalance' => round($debtors->sum('balance'), 2),
            'creditorTotal' => round($creditors->sum('amount'), 2),
            'creditorBalance' => round($creditors->sum('balance'), 2),
            'sourceDocuments' => $this->sourceDocuments($from, $to),
            'notes' => AppSetting::valueFor(self::NOTES_KEY, ''),
            'canEdit' => $request->user()->canManageLedger() && ! $request->user()->isReadOnly(),
            'from' => $from,
            'to' => $to,
            'periodLabel' => $this->periodLabel($from, $to),
            'selectedMonth' => $request->string('month')->toString(),
        ]);
    }

    /**
     * The month these figures belong to, in words.
     */
    private function periodLabel(?\Illuminate\Support\Carbon $from = null, ?\Illuminate\Support\Carbon $to = null): string
    {
        if ($from === null && $to === null) {
            return 'All dates';
        }
        if ($from === null) {
            return 'Through '.$to->format('d M Y');
        }
        if ($to === null) {
            return 'From '.$from->format('d M Y');
        }

        if ($from->isSameMonth($to) && $from->day === 1 && $to->day === $to->daysInMonth) {
            return $from->format('F Y');
        }

        return $from->format('d M Y').' – '.$to->format('d M Y');
    }

    /**
     * A printable version of the same tables, with the company's letterhead.
     */
    public function print(Request $request): View
    {
        $from = $request->filled('from') ? $request->date('from') : null;
        $to = $request->filled('to') ? $request->date('to') : null;

        return view('ledger.print', $this->printData($from, $to));
    }

    private function printData($from, $to): array
    {
        $debtors = $this->debtors($from, $to);
        $creditors = $this->creditors($from, $to);

        return [
            'debtors' => $debtors,
            'creditors' => $creditors,
            'debtorTotal' => round($debtors->sum('amount'), 2),
            'debtorBalance' => round($debtors->sum('balance'), 2),
            'creditorTotal' => round($creditors->sum('amount'), 2),
            'creditorBalance' => round($creditors->sum('balance'), 2),
            'notes' => AppSetting::valueFor(self::NOTES_KEY, ''),
            'from' => $from,
            'to' => $to,
        ];
    }

    public function monthPdf(string $month, FinanceRecordPdfService $pdfs): \Symfony\Component\HttpFoundation\Response
    {
        return response($this->monthPdfBytes($month, $pdfs), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Debtors-and-Creditors-'.$month.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function forwardMonth(Request $request, string $month, FinanceRecordPdfService $pdfs, CrmNotificationService $notifications): RedirectResponse
    {
        $this->authorizeEdit($request);
        abort_if($request->user()->isReadOnly(), 403);

        $recipients = User::query()->where('role', User::ROLE_MANAGING_DIRECTOR)->where('is_active', true)->get();
        if ($recipients->isEmpty()) {
            return back()->with('warning', 'No active Managing Director account was found. Nothing was forwarded.');
        }

        $label = 'Debtors & Creditors - '.\Illuminate\Support\Carbon::parse($month.'-01')->format('F Y');
        $bytes = $this->monthPdfBytes($month, $pdfs);
        $file = 'Debtors-and-Creditors-'.$month.'.pdf';
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        $path = 'documents/ledger-months/'.$month.'/'.\Illuminate\Support\Str::uuid().'.pdf';
        if (! $disk->put($path, $bytes)) {
            return back()->with('warning', 'The monthly PDF could not be saved. Nothing was forwarded.');
        }

        try {
            DB::transaction(function () use ($request, $month, $file, $path, $label, $bytes, $recipients, $notifications): void {
                $forwarding = Forwarding::query()->create([
                    'forwardable_type' => 'ledger_month',
                    'forwardable_id' => (int) str_replace('-', '', $month),
                    'kind' => 'ledger',
                    'label' => $label,
                    'forwarded_by' => $request->user()->id,
                    'forwarded_at' => now(),
                ]);

                $document = new Document([
                    'category' => Document::CATEGORY_FINANCE_RECORD,
                    'title' => $label,
                    'tags' => 'ledger-month-pack',
                    'is_generated' => true,
                    'original_name' => $file,
                    'stored_name' => basename($path),
                    'path' => $path,
                    'mime_type' => 'application/pdf',
                    'size' => strlen($bytes),
                    'uploaded_by' => $request->user()->id,
                ]);
                $document->documentable()->associate($forwarding);
                $document->save();

                $notifications->notifyUsers($recipients, 'forwarded_document', $label.' forwarded',
                    'Monthly pack forwarded by '.$request->user()->name.'.',
                    route('ledger.month.archive', $forwarding, false),
                    ['forwarding_id' => $forwarding->id, 'document_id' => $document->id, 'month' => $month]);
            });
        } catch (\Throwable $error) {
            $disk->delete($path);
            throw $error;
        }

        return back()->with('success', $label.' forwarded to the Managing Director as one PDF.');
    }

    public function forwardedMonthPdf(Request $request, Forwarding $forwarding): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($request->user()->canManageLedger(), 403);
        abort_unless($forwarding->kind === 'ledger' && $forwarding->forwardable_type === 'ledger_month', 404);

        $document = Document::query()->where('documentable_type', $forwarding->getMorphClass())
            ->where('documentable_id', $forwarding->id)
            ->where('category', Document::CATEGORY_FINANCE_RECORD)->firstOrFail();
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store',
        ]);
    }

    private function monthPdfBytes(string $month, FinanceRecordPdfService $pdfs): string
    {
        $from = \Illuminate\Support\Carbon::parse($month.'-01');
        $data = $this->printData($from, $from->copy()->endOfMonth());

        return $pdfs->renderHtml(view('ledger.print', $data + ['pdfMode' => true])->render());
    }

    public function storeEntry(Request $request, FinanceRecordPdfService $pdfs): RedirectResponse
    {
        $this->authorizeEdit($request);

        $data = $request->validate([
            'type' => ['required', 'in:debtor,creditor'],
            'name' => ['required', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:80'],
            'tin_number' => ['nullable', 'string', 'max:40'],
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'proposed' => ['nullable', 'numeric', 'min:0'],
            'balance' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'confirmed_paid' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'status' => ['nullable', 'in:'.implode(',', LedgerEntry::STATUSES)],
            'entry_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $data = $this->paymentFields($data, $data['type']);

        // The date is recorded automatically when the entry is captured.
        $data['entry_date'] = now()->toDateString();
        $data['created_by'] = $request->user()->id;
        DB::transaction(function () use ($data, $pdfs): void {
            $entry = LedgerEntry::query()->create($data);
            $pdfs->get($entry, true);
        });

        return back()->with('success', ucfirst($data['type']).' recorded.');
    }

    public function updateEntry(Request $request, LedgerEntry $entry, FinanceRecordPdfService $pdfs, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeEdit($request);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999999.99'],
            'proposed' => ['nullable', 'numeric', 'min:0'],
            'balance' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'confirmed_paid' => ['nullable', 'numeric', 'min:0', 'lte:amount'],
            'status' => ['nullable', 'in:'.implode(',', LedgerEntry::STATUSES)],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($entry, $data, $pdfs, $audit): void {
            $entry = LedgerEntry::query()->lockForUpdate()->findOrFail($entry->id);
            $fields = $this->paymentFields($data, $entry->type, $entry);
            $before = $entry->only(['confirmed_paid', 'balance', 'status', 'due_date']);
            $entry->update($fields);
            if ($entry->wasChanged(array_keys($before))) {
                $audit->record('ledger_payment_updated', $entry, 'Ledger balance or due date updated', $before, $entry->only(array_keys($before)));
            }
            $pdfs->get($entry->fresh(), true);
        });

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
    private function debtors($from = null, $to = null): Collection
    {
        $derived = Invoice::query()
            ->with('client')
            ->openReceivable()
            ->when($from, fn ($query) => $query->whereDate('due_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('due_date', '<=', $to))
            ->orderBy('due_date')
            ->get()
            ->map(function (Invoice $invoice): array {
                $total = round((float) $invoice->total, 2);
                $balance = round((float) $invoice->balance_due, 2);

                return [
                    'name' => $invoice->client?->name ?? 'Unknown client',
                    'reference' => $invoice->invoice_number,
                    'kind' => 'invoice',
                    'source_id' => $invoice->id,
                    'source_label' => 'Invoice',
                    'source_status' => $invoice->status,
                    'date_label' => 'Due',
                    'amount' => $total,
                    'balance' => $balance,
                    'status' => $this->status($total, $balance, $invoice->due_date),
                    'due' => $invoice->due_date,
                    'entry' => null,
                ];
            });

        return $derived->concat($this->manualEntries(LedgerEntry::TYPE_DEBTOR, $from, $to))->values();
    }

    private function creditors($from = null, $to = null): Collection
    {
        return $this->manualEntries(LedgerEntry::TYPE_CREDITOR, $from, $to);
    }

    /**
     * A single expenses statement for the chosen period: every expense in the
     * range, grouped by month, with totals — not one PDF per expense.
     */
    public function expensesStatement(Request $request, FinanceRecordPdfService $pdfs): Response
    {
        if (! $request->user()->canManageLedger()) {
            abort(403);
        }

        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);

        $from = $request->filled('from') ? \Illuminate\Support\Carbon::parse($request->string('from')->toString())->startOfDay() : null;
        $to = $request->filled('to') ? \Illuminate\Support\Carbon::parse($request->string('to')->toString())->endOfDay() : null;

        // A month link prints that month on its own.
        if ($request->filled('month')) {
            $monthStart = \Illuminate\Support\Carbon::parse($request->string('month')->toString().'-01');

            $from = $monthStart->copy()->startOfMonth();
            $to = $monthStart->copy()->endOfMonth();
        }

        $expenses = Expense::query()
            ->whereIn('status', ['Pending', 'Recorded'])
            ->when($from, fn ($query) => $query->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('expense_date', '<=', $to))
            ->orderBy('expense_date')
            ->get()
            ->groupBy(fn (Expense $expense) => $expense->expense_date?->format('F Y') ?? 'No date');

        $html = view('ledger.expenses-statement', [
            'groups' => $expenses,
            'periodLabel' => $this->periodLabel($from, $to),
            'total' => $expenses->flatten()->sum(fn (Expense $expense) => (float) ($expense->total_amount ?? $expense->amount)),
        ])->render();

        return response($pdfs->renderHtml($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="expenses-statement.pdf"',
        ]);
    }

    private function sourceDocuments($from, $to): Collection
    {
        $purchases = PurchaseRecord::query()
            ->where('status', '!=', 'Paid')
            ->when($from, fn ($query) => $query->whereDate('expected_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('expected_date', '<=', $to))
            ->orderBy('expected_date')
            ->get()
            ->map(fn (PurchaseRecord $record) => [
                'kind' => 'purchase',
                'id' => $record->id,
                'reference' => $record->purchase_number,
                'date' => $record->expected_date?->toDateString(),
                'month' => $record->expected_date?->format('Y-m'),
                'label' => $record->expected_date?->format('F Y') ?? 'No date',
                'amount' => (float) $record->amount,
                'party' => $record->title,
            ]);

        $expenses = Expense::query()
            ->whereIn('status', ['Pending', 'Recorded'])
            ->when($from, fn ($query) => $query->whereDate('expense_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('expense_date', '<=', $to))
            ->orderBy('expense_date')
            ->get()
            ->map(fn (Expense $record) => [
                'kind' => 'expense',
                'id' => $record->id,
                'reference' => $record->expense_number,
                'date' => $record->expense_date?->toDateString(),
                'month' => $record->expense_date?->format('Y-m'),
                'label' => $record->expense_date?->format('F Y') ?? 'No date',
                'amount' => (float) ($record->total_amount ?? $record->amount),
                'party' => $record->payee,
            ]);

        return $purchases->concat($expenses)->sortBy('date')->values();
    }

    private function paymentFields(array $data, string $type, ?LedgerEntry $entry = null): array
    {
        $amount = round((float) $data['amount'], 2);
        $confirmed = $data['confirmed_paid'] ?? $entry?->confirmed_paid;
        if ($confirmed === null && $type === LedgerEntry::TYPE_DEBTOR && $entry?->status !== 'Paid') {
            $confirmed = max(0, $amount - (float) ($data['balance'] ?? $entry?->balance ?? $amount));
        }

        $confirmed = $confirmed === null ? null : round((float) $confirmed, 2);
        if ($confirmed !== null && $confirmed > $amount) {
            throw \Illuminate\Validation\ValidationException::withMessages(['confirmed_paid' => 'Confirmed payments cannot exceed the original amount.']);
        }

        $writtenOff = ($data['status'] ?? $entry?->status) === 'Written off';
        $legacyPaid = $confirmed === null && $entry?->status === 'Paid';
        $balance = $writtenOff || $legacyPaid ? 0.0 : round($amount - ($confirmed ?? 0), 2);
        $data['confirmed_paid'] = $confirmed;
        $data['balance'] = $balance;
        $data['status'] = $writtenOff ? 'Written off' : match (true) {
            $balance <= 0 => 'Paid',
            $balance < $amount => 'Part paid',
            default => 'Outstanding',
        };

        return $data;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function manualEntries(string $type, $from = null, $to = null): Collection
    {
        return LedgerEntry::query()
            ->where('type', $type)
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('entry_date', '<=', $to))
            ->orderByDesc('entry_date')
            ->get()
            ->map(fn (LedgerEntry $entry): array => [
                'name' => $entry->name,
                'reference' => $entry->reference,
                'kind' => 'ledger',
                'source_id' => $entry->id,
                'source_label' => 'Manual entry',
                'date_label' => $entry->due_date ? 'Due' : 'Entered',
                'display_date' => $entry->due_date ?? $entry->entry_date,
                'proposed' => $entry->type === LedgerEntry::TYPE_CREDITOR ? $entry->proposed : null,
                'amount' => round((float) $entry->amount, 2),
                'balance' => $entry->outstandingBalance(),
                'status' => in_array($entry->status, ['Written off', 'Paid'], true) ? $entry->status : $this->status((float) $entry->amount, $entry->outstandingBalance(), $entry->due_date),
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
        if ($dueDate !== null && $dueDate->lt(today())) {
            return 'Overdue';
        }

        if ($paid > 0) {
            return 'Part paid';
        }

        return 'Outstanding';
    }

    private function authorizeEdit(Request $request): void
    {
        if (! $request->user()->canManageLedger() || $request->user()->isReadOnly()) {
            abort(403);
        }
    }
}
