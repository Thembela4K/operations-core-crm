<?php

namespace App\Http\Controllers;

use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\TenderProposal;
use App\Models\JobCard;
use App\Models\SalesQuotation;
use App\Models\Payment;
use App\Services\AccountingService;
use App\Services\FinanceCalculatorService;
use App\Services\FinanceNumberService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->canAccessInvoices(), 403);

        $invoices = Invoice::query()
            ->visibleTo($request->user())
            ->with(['client', 'department', 'salesQuotation', 'jobCard'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->string('payment_state')->toString() === 'unpaid', fn ($query) => $query->where('balance_due', '>', 0)->whereNotIn('status', [Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED]))
            ->latest('issue_date')
            ->paginate(12)
            ->withQueryString();

        return view('invoices.index', [
            'invoices' => $invoices,
            'statuses' => Invoice::STATUSES,
        ]);
    }

    public function create(Request $request, FinanceNumberService $numbers): View
    {
        abort_unless($request->user()->canCreateInvoices(), 403);

        $source = (string) $request->query('source', 'custom');
        $sourceId = $request->integer('source_id');
        $prefill = $this->sourcePrefill($source, $sourceId);

        $invoice = new Invoice([
            'status' => Invoice::STATUS_DRAFT,
            'department_id' => $prefill['department_id'] ?? $request->user()->department_id,
            'issue_date' => now(),
            'due_date' => now()->addDays(30),
            'client_id' => $prefill['client_id'] ?? null,
            'source_type' => in_array($source, ['quotation', 'job_card', 'tender'], true) ? $source : 'custom',
            'sales_quotation_id' => $prefill['sales_quotation_id'] ?? null,
            'job_card_id' => $prefill['job_card_id'] ?? null,
            'tender_proposal_id' => $prefill['tender_proposal_id'] ?? null,
        ]);
        $invoice->setRelation('items', collect());

        return view('invoices.create', [
            'nextInvoiceNumber' => $numbers->invoiceNumber(),
            'invoice' => $invoice,
            'source' => $source,
            'sourceId' => $sourceId,
            'prefillItems' => $prefill['items'] ?? [],
            'sourceOptions' => [
                'quotation' => SalesQuotation::query()->visibleTo($request->user())->latest()->limit(50)->get(['id', 'quotation_number']),
                'job_card' => JobCard::query()->latest()->limit(50)->get(['id', 'job_card_number']),
                'tender' => TenderProposal::query()->visibleTo($request->user())->latest()->limit(50)->get(['id', 'title', 'budget']),
            ],
            'clients' => Client::query()->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->where('is_active', true)->when($request->user()->isItOfficer(), fn ($query) => $query->whereKey($request->user()->department_id))->orderBy('name')->get(),
            'catalogItems' => CatalogItem::query()->visibleTo($request->user())->where('is_active', true)->with('department')->orderBy('name')->get(),
            'vatRate' => app(FinanceCalculatorService::class)->vatRatePercent(),
            'paymentTerms' => Invoice::PAYMENT_TERMS,
        ]);
    }

    public function storeCustomer(Request $request, FinanceNumberService $numbers): JsonResponse
    {
        // Allow invoice creators to add a billing customer, not to administer the Clients module.
        abort_unless($request->user()->canCreateInvoices(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:2000'],
        ]);

        $client = retry(3, fn () => Client::query()->create($data + [
            'client_code' => $numbers->clientCode(),
            'created_by' => $request->user()->id,
            'country' => 'Eswatini',
            'is_active' => true,
        ]), 0, fn (\Throwable $e) => $this->numberCollision($e, 'client_code'));

        return response()->json([
            'id' => $client->id,
            'name' => $client->name,
            'address' => $client->address,
        ], 201);
    }

    public function store(Request $request, FinanceCalculatorService $calculator, FinanceNumberService $numbers, AccountingService $accounting, \App\Services\OfficialDocumentService $documents): RedirectResponse
    {
        abort_unless($request->user()->canCreateInvoices(), 403);

        $data = $this->validated($request);
        $items = $this->validatedItems($request);

        // A tender invoice bills one segment of the contract value.
        if (($data['source_type'] ?? null) === 'tender' && ! empty($data['tender_proposal_id'])) {
            $tender = TenderProposal::query()->findOrFail($data['tender_proposal_id']);
            $percentage = (float) ($data['segment_percentage'] ?? 0);

            if ($percentage > 0) {
                $base = (float) ($tender->budget ?? 0);
                $items = [[
                    'description' => 'Tender milestone — '.rtrim(rtrim(number_format($percentage, 2, '.', ''), '0'), '.').'% of '.$tender->title,
                    'quantity' => 1,
                    'unit_price' => round($base * $percentage / 100, 2),
                    'discount_amount' => 0,
                    'taxable' => true,
                ]];
                $data['segment_label'] = $data['segment_label'] ?? $percentage.'% milestone';
            }
        }

        $data['source_type'] = $data['source_type'] ?? 'custom';

        $data['created_by'] = $request->user()->id;
        $manualNumber = $data['invoice_number'] ?? null;
        $data['amount_paid'] = 0;

        try {
            $invoice = retry(3, fn () => DB::transaction(function () use ($data, $manualNumber, $numbers, $items, $calculator, $accounting, $request): Invoice {
                $data['invoice_number'] = $manualNumber ?? $numbers->invoiceNumber();
                $invoice = Invoice::query()->create($data);
                $calculator->syncInvoiceItems($invoice, $items);

                if ($data['status'] === Invoice::STATUS_ISSUED) {
                    $invoice->update(['issued_at' => now()]);
                    $accounting->postInvoice($invoice, $request->user());
                }

                return $invoice->fresh(['items']);
            }, 3), 0, fn (\Throwable $e) => $manualNumber === null && $this->numberCollision($e, 'invoice_number'));
        } catch (UniqueConstraintViolationException $e) {
            if (! $this->numberCollision($e, 'invoice_number')) {
                throw $e;
            }

            throw ValidationException::withMessages([
                'invoice_number' => $manualNumber === null ? 'That invoice number was just taken. Please try saving again.' : 'That invoice number is already in use.',
            ]);
        }

        // Every invoice carries its own PDF from the moment it exists.
        try {
            $documents->invoice($invoice);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('invoices.show', $invoice)
                ->with('warning', 'Invoice saved, but the PDF could not be attached. Use the PDF button to retry.');
        }

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice '.$invoice->invoice_number.' created.');
    }

    public function show(Request $request, Invoice $invoice): View
    {
        $this->authorizeView($request, $invoice);

        return view('invoices.show', [
            'invoice' => $invoice->load(['client.contacts', 'department', 'creator', 'salesQuotation', 'jobCard', 'items.catalogItem', 'payments.recorder']),
            'paymentMethods' => Payment::METHODS,
            'vatRate' => app(FinanceCalculatorService::class)->vatRatePercent(),
        ]);
    }

    public function edit(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->canBeEditedBy($request->user()), 403, 'Only an authorized user can edit this unposted draft.');

        return view('invoices.edit', [
            'invoice' => $invoice->load('items'),
            'clients' => Client::query()->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->where('is_active', true)->when($request->user()->isItOfficer(), fn ($query) => $query->whereKey($request->user()->department_id))->orderBy('name')->get(),
            'catalogItems' => CatalogItem::query()->visibleTo($request->user())->where('is_active', true)->with('department')->orderBy('name')->get(),
            'vatRate' => app(FinanceCalculatorService::class)->vatRatePercent(),
            'paymentTerms' => Invoice::PAYMENT_TERMS,
        ]);
    }

    public function update(Request $request, Invoice $invoice, FinanceCalculatorService $calculator, AccountingService $accounting): RedirectResponse
    {
        abort_unless($invoice->canBeEditedBy($request->user()), 403, 'Only an authorized user can edit this unposted draft.');

        $data = $this->validated($request, $invoice);
        $items = $this->validatedItems($request);

        DB::transaction(function () use ($invoice, $data, $items, $calculator, $accounting, $request): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_unless($locked->canBeEditedBy($request->user()), 403, 'Only an authorized user can edit this unposted draft.');
            $locked->update($data);
            $calculator->syncInvoiceItems($locked, $items);

            if ($data['status'] === Invoice::STATUS_ISSUED) {
                $locked->update(['issued_at' => now()]);
                $accounting->postInvoice($locked, $request->user());
            }
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Invoice updated.');
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->authorizeManage($request);
        DB::transaction(function () use ($invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_unless($locked->canDiscardDraft(), 403, 'Only an unposted draft with no source document can be deleted.');
            $locked->delete();
        }, 3);

        return redirect()->route('invoices.index')->with('success', 'Invoice deleted.');
    }

    public function issue(Request $request, Invoice $invoice, AccountingService $accounting): RedirectResponse
    {
        // Issuing posts to the ledger, so it stays with full finance access.
        abort_unless($request->user()->canManageFinance(), 403);

        DB::transaction(function () use ($invoice, $request, $accounting): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_unless($locked->canEditDraft(), 403, 'Only an unposted draft invoice can be issued.');
            $locked->update(['status' => Invoice::STATUS_ISSUED, 'issued_at' => now()]);
            $accounting->postInvoice($locked, $request->user());
        }, 3);

        return back()->with('success', 'Invoice issued.');
    }

    public function markSent(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($request->user()->canManageFinance(), 403);

        DB::transaction(function () use ($invoice): void {
            $locked = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            abort_unless($locked->canMarkSent(), 403, 'Only an issued invoice that has not been marked sent is eligible.');
            $locked->update([
                'status' => $locked->status === Invoice::STATUS_OVERDUE ? Invoice::STATUS_OVERDUE : Invoice::STATUS_SENT,
                'sent_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Invoice marked as sent.');
    }

    public function print(Request $request, Invoice $invoice): View
    {
        $this->authorizeView($request, $invoice);

        return view('invoices.print', [
            'invoice' => $invoice->load(['client', 'items.catalogItem', 'payments']),
            'vatRate' => app(FinanceCalculatorService::class)->vatRatePercent(),
        ]);
    }

    private function numberCollision(\Throwable $e, string $column): bool
    {
        return $e instanceof UniqueConstraintViolationException
            && str_contains((string) ($e->errorInfo[2] ?? ''), $column);
    }

    private function validated(Request $request, ?Invoice $invoice = null): array
    {
        $actor = $request->user();
        $data = $request->validate([
            'client_id' => ['required', Rule::exists('clients', 'id')->where(fn ($query) => $query
                ->where(fn ($clients) => $clients->where('is_active', true)->when($invoice, fn ($clients) => $clients->orWhere('id', $invoice->client_id))))],
            'department_id' => ['nullable', 'exists:departments,id'],
            'invoice_number' => ['nullable', 'string', 'max:40', Rule::unique('invoices', 'invoice_number')->ignore($invoice)],
            'status' => ['required', Rule::in($actor->canManageFinance() ? [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED] : [Invoice::STATUS_DRAFT])],
            'issue_date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'terms' => ['nullable', 'string', 'max:60'],
            'ship_to' => ['nullable', 'string'],
            'ship_date' => ['nullable', 'date'],
            'ship_via' => ['nullable', 'string', 'max:60'],
            'customer_message' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'source_type' => ['nullable', 'in:custom,quotation,job_card,tender'],
            'tender_proposal_id' => ['nullable', 'exists:tender_proposals,id'],
            'segment_percentage' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'segment_label' => ['nullable', 'string', 'max:120'],
        ]);

        if ($actor->isItOfficer()) {
            $data['department_id'] = $actor->department_id;
        }

        return $data;
    }

    private function validatedItems(Request $request): array
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.catalog_item_id' => ['nullable', Rule::exists('catalog_items', 'id')->where(function ($query) use ($request): void {
                if ($request->user()->isItOfficer()) {
                    $query->where(fn ($items) => $items->whereNull('department_id')->orWhere('department_id', $request->user()->department_id));
                }
            })],
            'items.*.description' => ['required', 'string'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.taxable' => ['nullable', 'boolean'],
        ]);

        return collect($data['items'])
            ->filter(fn (array $item): bool => trim((string) ($item['description'] ?? '')) !== '')
            ->map(fn (array $item): array => $item + ['discount_amount' => 0, 'taxable' => false])
            ->values()
            ->all();
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()->canManageFinanceDocuments()) {
            abort(403);
        }
    }

    private function authorizeView(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->canBeViewedBy($request->user()), 403);
    }

    /**
     * Pull the customer, department and lines from the chosen source record.
     *
     * @return array<string, mixed>
     */
    private function sourcePrefill(string $source, int $id): array
    {
        if ($id <= 0) {
            return [];
        }

        if ($source === 'quotation') {
            $quotation = SalesQuotation::query()->with('items', 'client')->find($id);

            if (! $quotation) {
                return [];
            }

            return [
                'client_id' => $quotation->client_id,
                'department_id' => $quotation->department_id,
                'sales_quotation_id' => $quotation->id,
                'items' => $quotation->items->map(fn ($item): array => [
                    'catalog_item_id' => $item->catalog_item_id ?? null,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount_amount' => $item->discount_amount ?? 0,
                    'taxable' => $item->taxable ?? true,
                ])->all(),
            ];
        }

        if ($source === 'job_card') {
            $jobCard = JobCard::query()->with('salesQuotation.items', 'client')->find($id);

            if (! $jobCard) {
                return [];
            }

            return [
                'client_id' => $jobCard->client_id,
                'department_id' => $jobCard->department_id,
                'job_card_id' => $jobCard->id,
                'sales_quotation_id' => $jobCard->sales_quotation_id,
                'items' => $jobCard->salesQuotation?->items->map(fn ($item): array => [
                    'catalog_item_id' => $item->catalog_item_id ?? null,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'discount_amount' => $item->discount_amount ?? 0,
                    'taxable' => $item->taxable ?? true,
                ])->all() ?? [],
            ];
        }

        if ($source === 'tender') {
            $tender = TenderProposal::query()->find($id);

            return $tender ? ['tender_proposal_id' => $tender->id] : [];
        }

        return [];
    }

}
