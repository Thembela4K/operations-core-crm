@php
    $canAssignDepartment = auth()->user()->canManageFinance();
    $canAddCustomer = auth()->user()->canCreateInvoices();
    $clientId = (int) old('client_id', $salesQuotation->client_id);
    $selectedClient = $clients->firstWhere('id', $clientId);
    $back = $editing ? route('sales-quotations.show', $salesQuotation) : route('sales-quotations.index');
    $items = $salesQuotation->items->map(fn ($item) => $item->only([
        'catalog_item_id', 'description', 'quantity', 'unit_price', 'discount_amount', 'taxable',
    ]))->all();
@endphp

<form class="invoice-editor" method="POST"
    action="{{ $editing ? route('sales-quotations.update', $salesQuotation) : route('sales-quotations.store') }}"
    data-invoice-editor>
    @csrf
    @if($editing) @method('PUT') @endif

    <header class="invoice-editor__header">
        <div>
            <a class="invoice-editor__back" href="{{ $back }}">&larr; {{ $editing ? $salesQuotation->quotation_number : 'Sales Quotations' }}</a>
            <h1>{{ $editing ? 'Edit Sales Quotation' : 'New Sales Quotation' }}</h1>
        </div>
        <div class="invoice-editor__balance">
            <span>Quotation total &middot; SZL</span>
            <strong data-invoice-balance>{{ number_format((float) $salesQuotation->total, 2, '.', '') }}</strong>
        </div>
    </header>

    <section class="invoice-editor__customer" aria-label="Customer and quotation details">
        <div>
            <div class="invoice-editor__customer-picker">
                <label>
                    <span class="label">Customer</span>
                    <select class="input" name="client_id" required data-invoice-customer>
                        <option value="">Select a customer</option>
                        @foreach($clients as $client)
                            <option value="{{ $client->id }}" data-address="{{ $client->address }}" @selected($clientId === $client->id)>{{ $client->name }}</option>
                        @endforeach
                    </select>
                </label>
                @if($canAddCustomer)
                    <button class="btn-secondary" type="button" data-invoice-add-customer>+ Add customer</button>
                @endif
            </div>
            <span class="label mt-4">Bill To</span>
            <div class="invoice-editor__bill" data-invoice-bill>{{ $selectedClient ? trim($selectedClient->name."\n".$selectedClient->address) : 'Select a customer to show their billing address.' }}</div>
            <label class="block mt-4">
                <span class="label">Quotation title</span>
                <input class="input" name="title" maxlength="255" value="{{ old('title', $salesQuotation->title) }}" required>
            </label>
        </div>
        <div class="invoice-editor__dates">
            <label>
                <span class="label">Quotation number</span>
                <input class="input" name="quotation_number" maxlength="40"
                    value="{{ old('quotation_number', $editing ? $salesQuotation->quotation_number : '') }}"
                    placeholder="{{ $editing ? '' : $salesQuotation->quotation_number }}"
                    aria-describedby="quotation-number-help" @error('quotation_number') aria-invalid="true" @enderror>
                <small id="quotation-number-help" class="invoice-editor__muted">{{ $editing ? 'Keep the existing number or enter a unique replacement.' : 'Leave blank to assign the next number on save.' }}</small>
                @error('quotation_number')<div class="invoice-editor__field-error" role="alert">{{ $message }}</div>@enderror
            </label>
            <label>
                <span class="label">Department</span>
                <select class="input" name="department_id" @disabled(!$canAssignDepartment)>
                    <option value="">Unassigned</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}" @selected((int) old('department_id', $salesQuotation->department_id) === $department->id)>{{ $department->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span class="label">Quotation date</span>
                <input class="input" type="date" name="issue_date" value="{{ old('issue_date', $salesQuotation->issue_date?->toDateString()) }}" required data-invoice-date>
            </label>
            <label>
                <span class="label">Valid until</span>
                <input class="input" type="date" name="valid_until" value="{{ old('valid_until', $salesQuotation->valid_until?->toDateString()) }}" required data-invoice-due>
            </label>
        </div>
    </section>

    @include('finance.editor-lines', [
        'editorItems' => $items,
        'editorLineLabel' => 'Quotation line items',
        'editorMessages' => 'sales_quotations.editor-messages',
    ])

    <footer class="invoice-editor__actions">
        <a class="btn-secondary" href="{{ $back }}">Cancel</a>
        <div><button class="invoice-editor__primary" type="submit">Save Draft</button></div>
    </footer>
</form>

@if($canAddCustomer)
    @include('finance.editor-customer-dialog', ['draftDocument' => 'quotation'])
@endif
