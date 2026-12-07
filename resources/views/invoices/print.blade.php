<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        @page { size: A4 portrait; margin: 10mm 11mm; }
        * { box-sizing: border-box; }
        body { margin: 0; color: #171717; background: #fff; font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { padding: 5pt; vertical-align: top; overflow-wrap: break-word; }
        .toolbar { margin-bottom: 12px; }
        .letterhead { border-top: 4pt solid #181449; border-bottom: 5pt solid #26a5cf; }
        .letterhead td { vertical-align: middle; padding: 9pt; }
        .wordmark { text-align: right; color: #fff; background: #181449; font-size: 8pt; }
        .company { font-size: 14pt; font-weight: bold; }
        h1 { margin: 14pt 0 4pt; font-size: 20pt; text-align: center; }
        .status { text-align: center; color: #713100; font-weight: bold; margin-bottom: 4pt; }
        .details { margin: 15pt 0 20pt; }
        .details > tbody > tr > td { padding: 0; }
        .box th, .box td { border: 1px solid #222; }
        .box th { font-weight: normal; text-align: left; }
        .bill { min-height: 58pt; }
        .bill-name { font-weight: bold; }
        .address, .description { white-space: pre-line; }
        .meta { font-size: 8pt; }
        .meta td { text-align: center; }
        .lines td, .lines th { border: 1px solid #222; }
        .lines th { background: #e5e5e5; font-weight: normal; }
        .lines thead { display: table-header-group; }
        .lines tr { page-break-inside: avoid; }
        .num { text-align: right; }
        .no-wrap { white-space: nowrap; }
        .totals { margin-top: 13pt; page-break-inside: avoid; }
        .totals > tbody > tr > td { padding: 0; }
        .payment, .summary th, .summary td { border: 1px solid #222; }
        .payment { padding: 6pt; font-size: 8pt; }
        .payment p { margin: 0; }
        .section { font-weight: bold; margin-bottom: 4pt; }
        .summary th { text-align: left; }
        .summary .total { font-size: 12pt; background: #eee; }
        .message { margin-top: 10pt; white-space: pre-line; }
        @media screen { body { max-width: 188mm; margin: 18px auto; padding: 0 10px; } }
        @media print { .toolbar { display: none; } body { print-color-adjust: exact; -webkit-print-color-adjust: exact; } }
    </style>
</head>
<body>
    @php
        $company = config('company.email_signature', []);
        $bank = config('company.bank', []);
        $vatRegistration = config('company.invoice.vat_registration');
        $paymentContact = config('company.invoice.payment_contact');
        $paymentEmail = config('company.invoice.payment_email');
        $headerEmail = $paymentEmail ?: ($company['email'] ?? null);
        $legalName = config('company.invoice.legal_name') ?: ($company['company'] ?? 'Datamatics Eswatini');
        $logo = public_path('images/app-logo.png');
        $money = fn ($value) => number_format((float) $value, 2);
    @endphp
    @unless($pdfMode ?? false)<div class="toolbar"><button onclick="window.print()">Print / Save PDF</button></div>@endunless
    <table class="letterhead">
        <tr>
            <td style="width: 33%;">
                @if(is_file($logo))
                    <img width="128" src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="Datamatics Eswatini">
                @endif
            </td>
            <td class="wordmark">
                <div class="company">{{ $legalName }}</div>
                @if(!empty($company['address']))<div class="address">{{ $company['address'] }}</div>@endif
                @if(!empty($company['phone']))<div>Tel: {{ $company['phone'] }}</div>@endif
                @if($headerEmail)<div>{{ $headerEmail }}</div>@endif
                @if(!empty($company['website']))<div>{{ $company['website'] }}</div>@endif
            </td>
        </tr>
    </table>

    <h1>Tax Invoice</h1>
    @if(in_array($invoice->status, [\App\Models\Invoice::STATUS_DRAFT, \App\Models\Invoice::STATUS_CANCELLED], true))
        <div class="status">{{ strtoupper($invoice->status) }} · NOT FOR PAYMENT</div>
    @endif

    <table class="details">
        <tr>
            <td style="width: 49%;">
                <table class="box">
                    <tr><th>Name/Address · Bill To</th></tr>
                    <tr><td>
                        <div class="bill">
                            <div class="bill-name">{{ $invoice->client?->name }}</div>
                            <div class="address">{{ $invoice->client?->address }}</div>
                        </div>
                        @if($invoice->ship_to)<div class="address"><strong>Ship To:</strong> {{ $invoice->ship_to }}</div>@endif
                    </td></tr>
                </table>
            </td>
            <td style="width: 12%;"></td>
            <td style="width: 39%;">
                <table class="box meta">
                    <tr><td>Date</td><td>Invoice #</td></tr>
                    <tr><td>{{ $invoice->issue_date?->format('Y/m/d') }}</td><td><strong>{{ $invoice->invoice_number }}</strong></td></tr>
                    @if($vatRegistration)
                        <tr><td>Company VAT Reg</td><td>{{ $vatRegistration }}</td></tr>
                    @endif
                    <tr><td>Due Date</td><td>{{ $invoice->due_date?->format('Y/m/d') }}</td></tr>
                    @if($invoice->po_number)<tr><td>P.O. No.</td><td>{{ $invoice->po_number }}</td></tr>@endif
                    @if($invoice->terms)<tr><td>Terms</td><td>{{ $invoice->terms }}</td></tr>@endif
                    @if($invoice->ship_date || $invoice->ship_via)
                        <tr><td>Shipping</td><td>{{ $invoice->ship_date?->format('Y/m/d') }} {{ $invoice->ship_via }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
            <tr><th style="width: 14%;">Item</th><th style="width: 44%;">Description</th><th style="width: 9%;">Qty</th><th style="width: 16%;">Rate</th><th style="width: 17%;">Amount</th></tr>
        </thead>
        <tbody>
            @foreach($invoice->items as $item)
                <tr>
                    <td>{{ $item->catalogItem?->name ?? '—' }}</td>
                    <td class="description">{{ $item->description }}@if((float) $item->discount_amount > 0)<br><small>Discount: SZL {{ $money($item->discount_amount) }}</small>@endif</td>
                    <td class="num">{{ rtrim(rtrim($money($item->quantity), '0'), '.') }}</td>
                    <td class="num">{{ $money($item->unit_price) }}</td>
                    <td class="num">{{ $money($item->line_subtotal) }}</td>
                </tr>
            @endforeach
            @if($invoice->items->count() <= 5)<tr aria-hidden="true"><td style="height: 140pt;"></td><td></td><td></td><td></td><td></td></tr>@endif
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td style="width: 61%; padding-right: 8pt;">
                <div class="payment">
                    <div class="section">Payment details</div>
                    @foreach(['name' => 'Name', 'bank' => 'Bank Name', 'branch_code' => 'Branch Code', 'branch' => 'Branch Name', 'account_number' => 'Account No.', 'account_type' => 'Type', 'swift' => 'SWIFT Code'] as $key => $label)
                        @if(!empty($bank[$key]))<p>{{ $label }}: {{ $bank[$key] }}</p>@endif
                    @endforeach
                    @if($paymentContact)<p>Contact person: {{ $paymentContact }}</p>@endif
                    @if($paymentEmail)<p>Send proof of payment to: {{ $paymentEmail }}</p>@endif
                </div>
                @if($invoice->customer_message)<div class="message"><strong>Customer Message:</strong> {{ $invoice->customer_message }}</div>@endif
            </td>
            <td style="width: 39%;">
                <table class="summary">
                    <tr><th>Subtotal</th><td class="num no-wrap">SZL {{ $money($invoice->subtotal) }}</td></tr>
                    <tr><th>VAT</th><td class="num no-wrap">SZL {{ $money($invoice->vat_total) }}</td></tr>
                    <tr class="total"><th>Total</th><td class="num no-wrap" style="font-size: 9pt;">SZL {{ $money($invoice->total) }}</td></tr>
                    @if((float) $invoice->amount_paid > 0)
                        <tr><th>Paid</th><td class="num no-wrap">SZL {{ $money($invoice->amount_paid) }}</td></tr>
                        <tr><th>Balance due</th><td class="num no-wrap">SZL {{ $money($invoice->balance_due) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
