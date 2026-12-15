<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement — {{ $client->name }}</title>
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; margin: 18px; font-size: 11px; }
        .toolbar { margin-bottom: 12px; }
        .toolbar button { padding: 6px 14px; font-size: 12px; cursor: pointer; }

        .head { border-bottom: 2px solid #1a1a1a; padding-bottom: 8px; }
        .doc-title { font-size: 18px; font-weight: 700; text-align: right; letter-spacing: 1px; }

        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #ccc; padding: 5px 4px; }
        th { border-bottom: 1px solid #1a1a1a; text-transform: uppercase; font-size: 9px; letter-spacing: .3px; text-align: left; }
        .num { text-align: right; }
        tfoot td { border-top: 2px solid #1a1a1a; border-bottom: 0; font-weight: 700; }

        .client { margin-top: 12px; font-size: 10.5px; line-height: 1.5; }
        .footer { margin-top: 16px; border-top: 1px solid #1a1a1a; padding-top: 5px; font-size: 8.5px; color: #333; }

        @media print { .toolbar { display: none; } html, body { width: 190mm; margin: 0; } }
    
        /* Full-bleed letterhead, then padded content below it. */
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 8mm 12mm 12mm; }
    </style>
</head>
<body>
    @include('documents.partials.letterhead')
    <div class="print-page">

    <div class="toolbar">
        <button onclick="window.print()">Print</button>
        <form method="POST" action="{{ route('statements.remind', $client) }}" style="display:inline">
            @csrf
            <button type="submit">Email this statement</button>
        </form>
    </div>

    
    <table style="border: 0;">
        <tr>
            <td style="border: 0; padding: 0;">
                <div style="font-size: 9px; color: #444; margin-top: 3px;">
                    {{ $bank['bank'] ?? '' }} · {{ $bank['branch'] ?? '' }} · Account {{ $bank['account_number'] ?? '' }}
                </div>
            </td>
            <td style="border: 0; padding: 0;">
                <div class="doc-title">STATEMENT OF ACCOUNT</div>
                <div style="text-align: right; font-size: 9px; color: #444;">{{ now()->format('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <div class="client">
        <strong>{{ $client->name }}</strong><br>
        {{ $client->address }} {{ $client->city }}<br>
        {{ $client->billing_email ?: $client->email }}
        @if($client->tin_number)<br>TIN: {{ $client->tin_number }}@endif
    </div>

    <table style="margin-top: 12px;">
        <thead>
            <tr>
                <th>Invoice</th>
                <th>Issue date</th>
                <th>Due date</th>
                <th class="num">Total</th>
                <th class="num">Paid</th>
                <th class="num">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoices as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->issue_date?->format('d M Y') }}</td>
                    <td>
                        {{ $invoice->due_date?->format('d M Y') }}
                        @if($invoice->due_date && $invoice->due_date->isPast())
                            <span style="color:#b91c1c;"> (overdue)</span>
                        @endif
                    </td>
                    <td class="num">E{{ number_format((float) $invoice->total, 2) }}</td>
                    <td class="num">E{{ number_format((float) $invoice->amount_paid, 2) }}</td>
                    <td class="num">E{{ number_format((float) $invoice->balance_due, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="5">TOTAL OUTSTANDING</td>
                <td class="num">E{{ number_format($balance, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <p style="margin-top: 14px; font-size: 10px;">
        Please arrange payment at your earliest convenience, or contact us should anything need to be queried.
    </p>

    <div class="footer">Datamatics Eswatini</div>
    </div>
</body>
</html>
