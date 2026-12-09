@extends('layouts.app')

@section('content')
    @php
        $canIssue = auth()->user()->canManageFinance();
        $termsValue = old('terms', 'Net 30');
        $clientId = (int) old('client_id', $invoice->client_id);
        $selectedClient = $clients->firstWhere('id', $clientId);
        $extra = old('po_number') || old('ship_to') || old('ship_date') || old('ship_via')
            || $errors->hasAny(['po_number', 'ship_to', 'ship_date', 'ship_via', 'department_id']);
    @endphp
    <section class="panel mb-4">
        <form method="GET" action="{{ route('invoices.create') }}" class="flex flex-wrap items-end gap-3">
            <label class="w-52">
                <span class="label">Invoice source</span>
                <select class="input" name="source" onchange="this.form.submit()">
                    @foreach(['custom' => 'Custom invoice', 'quotation' => 'From a quotation', 'job_card' => 'From a job card', 'tender' => 'From a tender'] as $value => $label)
                        <option value="{{ $value }}" @selected($source === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>

            @if($source !== 'custom')
                <label class="min-w-64">
                    <span class="label">{{ $source === 'tender' ? 'Tender' : ($source === 'quotation' ? 'Quotation' : 'Job card') }}</span>
                    <select class="input" name="source_id">
                        <option value="">Choose…</option>
                        @foreach(($sourceOptions[$source] ?? collect()) as $option)
                            <option value="{{ $option->id }}" @selected($sourceId === $option->id)>
                                {{ $source === 'tender' ? $option->title.' — E'.number_format((float) $option->budget, 2) : ($option->quotation_number ?? $option->job_card_number) }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <button class="btn-secondary" type="submit">Pull details</button>
            @endif
        </form>
    </section>

    <form class="invoice-editor" method="POST" action="{{ route('invoices.store') }}" data-invoice-editor>
        @csrf
        <input type="hidden" name="status" value="{{ \App\Models\Invoice::STATUS_DRAFT }}">
        <input type="hidden" name="source_type" value="{{ $invoice->source_type ?? 'custom' }}">
        <input type="hidden" name="sales_quotation_id" value="{{ $invoice->sales_quotation_id }}">
        <input type="hidden" name="job_card_id" value="{{ $invoice->job_card_id }}">
        <input type="hidden" name="tender_proposal_id" value="{{ $invoice->tender_proposal_id }}">
        @if($invoice->tender_proposal_id)
            <input type="hidden" name="segment_label" value="{{ old('segment_label') }}">
        @endif
        <header class="invoice-editor__header">
            <div>
                <a class="invoice-editor__back" href="{{ route('invoices.index') }}">← Invoices</a>
                <h1>New Invoice</h1>
            </div>
            <div class="invoice-editor__balance">
                <span>Balance due · SZL</span>
                <strong data-invoice-balance>0.00</strong>
            </div>
        </header>

        <section class="invoice-editor__customer" aria-label="Customer and invoice dates">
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
                <button class="btn-secondary" type="button" data-invoice-add-customer>+ Add customer</button>
                </div>
                <span class="label mt-4">Bill To</span>
                <div class="invoice-editor__bill" data-invoice-bill>{{ $selectedClient ? trim($selectedClient->name."\n".$selectedClient->address) : 'Select a customer to show their billing address.' }}</div>
            </div>
            <div class="invoice-editor__dates">
                <label>
                    <span class="label">Invoice number</span>
                    <input class="input" name="invoice_number" maxlength="40" value="{{ old('invoice_number') }}" placeholder="{{ $nextInvoiceNumber }}" aria-describedby="invoice-number-help" @error('invoice_number') aria-invalid="true" @enderror>
                    <small id="invoice-number-help" class="invoice-editor__muted">Leave blank to assign the next available number on save.</small>
                    @error('invoice_number')<div class="invoice-editor__field-error" role="alert">{{ $message }}</div>@enderror
                </label>
                <label>
                    <span class="label">Terms</span>
                    <select class="input" name="terms" data-invoice-terms>
                        <option value="">Custom</option>
                        @foreach($paymentTerms as $label => $days)
                            <option value="{{ $label }}" data-days="{{ $days }}" @selected($termsValue === $label)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span class="label">Invoice date</span>
                    <input class="input" type="date" name="issue_date" value="{{ old('issue_date', $invoice->issue_date?->toDateString()) }}" required data-invoice-date>
                </label>
                <label>
                    <span class="label">Due date</span>
                    <input class="input" type="date" name="due_date" value="{{ old('due_date', $invoice->due_date?->toDateString()) }}" required data-invoice-due>
                </label>
            </div>
            <details class="invoice-editor__details" @if($extra) open @endif>
                <summary>More invoice details</summary>
                <div class="invoice-editor__extras">
                    <label>
                        <span class="label">P.O. No.</span>
                        <input class="input" name="po_number" maxlength="60" value="{{ old('po_number') }}">
                    </label>
                    <label>
                        <span class="label">Department</span>
                        <select class="input" name="department_id" @disabled(auth()->user()->isItOfficer())>
                            <option value="">Unassigned</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}" @selected((int) old('department_id', $invoice->department_id) === $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span class="label">Ship date</span>
                        <input class="input" type="date" name="ship_date" value="{{ old('ship_date') }}">
                    </label>
                    <label>
                        <span class="label">Ship via</span>
                        <input class="input" name="ship_via" maxlength="60" value="{{ old('ship_via') }}">
                    </label>
                    <label>
                        <span class="label">Ship To</span>
                        <textarea class="input" rows="2" name="ship_to" placeholder="Leave blank if same as Bill To">{{ old('ship_to') }}</textarea>
                    </label>
                </div>
            </details>
        </section>

        @include('finance.editor-lines', ['editorItems' => $prefillItems])

        <footer class="invoice-editor__actions">
            <a class="btn-secondary" href="{{ route('invoices.index') }}">Cancel</a>
            <div>
                <button class="{{ $canIssue ? 'btn-secondary' : 'invoice-editor__primary' }}" type="submit">Save draft</button>
                @if($canIssue)
                    <button class="invoice-editor__primary" type="submit" name="status" value="{{ \App\Models\Invoice::STATUS_ISSUED }}">Save &amp; issue</button>
                @endif
            </div>
        </footer>
    </form>

    @include('finance.editor-customer-dialog', ['draftDocument' => 'invoice'])
@endsection
