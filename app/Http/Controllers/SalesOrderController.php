<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Department;
use App\Models\JobCard;
use App\Models\SalesOrder;
use App\Models\SalesQuotation;
use App\Services\AuditLogService;
use App\Services\FinanceNumberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sales Orders (report 2.4).
 *
 * An accepted quotation becomes an order; the order may then be fulfilled by
 * any number of job cards, and staged deliveries hang off those job cards.
 */
class SalesOrderController extends Controller
{
    public function index(Request $request): View
    {
        $orders = SalesOrder::query()
            ->visibleTo($request->user())
            ->with(['client', 'department', 'quotation'])
            ->withCount('jobCards')
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('order_number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhereHas('client', fn ($client) => $client->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest('order_date')
            ->paginate(12)
            ->withQueryString();

        return view('sales-orders.index', [
            'orders' => $orders,
            'statuses' => SalesOrder::STATUSES,
        ]);
    }

    public function create(Request $request, FinanceNumberService $numbers): View
    {
        $this->authorizeManage($request);

        // Pre-populate from an accepted quotation when arriving from its page.
        $quotation = null;

        if ($request->filled('sales_quotation_id')) {
            $quotation = $this->availableQuotations($request)->with('items')
                ->findOrFail($request->integer('sales_quotation_id'));
        }

        return view('sales-orders.create', [
            'order' => new SalesOrder([
                'sales_quotation_id' => $quotation?->id,
                'client_id' => $quotation?->client_id,
                'department_id' => $quotation?->department_id,
                'title' => $quotation?->title,
                'scope' => $quotation?->items
                    ->map(fn ($item) => trim($item->description.' x '.rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.')))
                    ->implode("\n"),
                'value' => $quotation?->total ?? 0,
                'order_date' => now()->toDateString(),
                'status' => SalesOrder::STATUS_CONFIRMED,
            ]),
            ...$this->formData($request),
        ]);
    }

    public function store(Request $request, FinanceNumberService $numbers, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $this->validated($request);
        $order = DB::transaction(function () use ($request, $data, $numbers): SalesOrder {
            $data = $this->applyRecordScope($request, $data);
            $data['order_number'] = ($data['order_number'] ?? null) ?: $numbers->salesOrderNumber();
            $data['created_by'] = $request->user()->id;
            $data['accepted_at'] = now();

            return SalesOrder::query()->create($data);
        }, 3);
        $audit->record('created', $order, "Sales order {$order->order_number} created.");

        return redirect()->route('sales-orders.show', $order)->with('success', 'Sales order created.');
    }

    public function show(Request $request, SalesOrder $salesOrder): View
    {
        $this->authorizeView($request, $salesOrder);

        return view('sales-orders.show', [
            'order' => $salesOrder->load(['client', 'department', 'quotation', 'creator', 'jobCards.invoice']),
            'canEdit' => $this->canEdit($request, $salesOrder),
        ]);
    }

    public function print(Request $request, SalesOrder $salesOrder): View
    {
        $this->authorizeView($request, $salesOrder);

        return view('sales-orders.print', [
            'order' => $salesOrder->load(['client', 'department', 'quotation']),
        ]);
    }

    public function edit(Request $request, SalesOrder $salesOrder): View
    {
        abort_unless($this->canEdit($request, $salesOrder), 403);

        return view('sales-orders.edit', [
            'order' => $salesOrder->load('quotation'),
            ...$this->formData($request),
        ]);
    }

    public function update(Request $request, SalesOrder $salesOrder, AuditLogService $audit): RedirectResponse
    {
        abort_unless($this->canEdit($request, $salesOrder), 403);
        $data = $this->validated($request, $salesOrder);

        [$salesOrder, $before] = DB::transaction(function () use ($request, $data, $salesOrder): array {
            $locked = SalesOrder::query()->lockForUpdate()->findOrFail($salesOrder->id);
            abort_unless($this->canEdit($request, $locked), 403);
            $before = $locked->only(['status', 'value']);
            $locked->update($this->applyRecordScope($request, $data, $locked));

            return [$locked, $before];
        }, 3);
        $audit->record('updated', $salesOrder, "Sales order {$salesOrder->order_number} updated.", $before, $salesOrder->only(['status', 'value']));

        return redirect()->route('sales-orders.show', $salesOrder)->with('success', 'Sales order updated.');
    }

    private function validated(Request $request, ?SalesOrder $order = null): array
    {
        return $request->validate([
            'sales_quotation_id' => ['nullable', 'exists:sales_quotations,id'],
            'client_id' => ['required', 'exists:clients,id'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'order_number' => ['nullable', 'string', 'max:40', Rule::unique('sales_orders', 'order_number')->ignore($order)],
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(SalesOrder::STATUSES)],
            'client_po_reference' => ['nullable', 'string', 'max:80'],
            'scope' => ['nullable', 'string'],
            'value' => ['nullable', 'numeric', 'min:0'],
            'order_date' => ['nullable', 'date'],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'delivery_requirements' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    /**
     * An accepted quotation may only be turned into one order. Keep existing links
     * intact so a later edit cannot free a quotation for a duplicate order.
     */
    private function applyRecordScope(Request $request, array $data, ?SalesOrder $current = null): array
    {
        $actor = $request->user();
        $quotationId = $data['sales_quotation_id'] ?? $current?->sales_quotation_id;
        if ($current?->sales_quotation_id !== null) {
            abort_if((int) $quotationId !== $current->sales_quotation_id, 422, 'The original quotation link is kept on this order.');
            // Preserve legacy links without rewriting the original client or department.
            $data['sales_quotation_id'] = $current->sales_quotation_id;
            $data['client_id'] = $current->client_id;
            $data['department_id'] = $current->department_id;

            return $data;
        }

        if ($quotationId === null) {
            if (! $actor->canManage()) {
                $data['department_id'] = $current ? $current->department_id : $actor->department_id;
            }

            return $data;
        }

        $quotation = SalesQuotation::query()->visibleTo($actor)->lockForUpdate()->find($quotationId);
        abort_unless($quotation, 403);
        abort_unless($quotation->status === SalesQuotation::STATUS_ACCEPTED, 422, 'Accept the quotation before creating its order.');
        abort_if(SalesOrder::query()->where('sales_quotation_id', $quotation->id)->exists(), 422, 'That quotation already has a sales order.');
        abort_if((int) $data['client_id'] !== $quotation->client_id, 422, 'Use the client on the accepted quotation.');

        $data['department_id'] = $quotation->department_id;

        return $data;
    }

    private function availableQuotations(Request $request): \Illuminate\Database\Eloquent\Builder
    {
        return SalesQuotation::query()
            ->visibleTo($request->user())
            ->where('status', SalesQuotation::STATUS_ACCEPTED)
            ->whereDoesntHave('salesOrder');
    }

    private function formData(Request $request): array
    {
        return [
            'statuses' => SalesOrder::STATUSES,
            'clients' => Client::query()->where('is_active', true)->orderBy('name')->get(),
            'departments' => Department::query()->where('is_active', true)
                ->when(! $request->user()->canManage(), fn ($query) => $query->whereKey($request->user()->department_id))
                ->orderBy('name')->get(),
            'quotations' => $this->availableQuotations($request)
                ->latest('issue_date')
                ->limit(100)
                ->get(),
        ];
    }

    private function authorizeView(Request $request, SalesOrder $order): void
    {
        abort_unless(SalesOrder::query()->visibleTo($request->user())->whereKey($order->id)->exists(), 403);
    }

    private function canEdit(Request $request, SalesOrder $order): bool
    {
        $user = $request->user();

        return ! $user->isReadOnly() && (
            $user->canManage()
            || ($user->canDraftFinance() && (
                $order->created_by === $user->id
                || ($user->department_id !== null && $order->department_id === $user->department_id)
            ))
        );
    }

    private function authorizeManage(Request $request): void
    {
        if (! $request->user()->canManage() && ! $request->user()->canDraftFinance()) {
            abort(403);
        }
    }
}
