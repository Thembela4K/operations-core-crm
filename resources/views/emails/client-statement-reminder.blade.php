<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Statement of account</title></head>
<body style="font-family: Arial, Helvetica, sans-serif; color:#1a1a1a; font-size:13px; line-height:1.5;">
    <p>Dear {{ $client->name }},</p>

    <p>Our records show the following invoices are outstanding on your account, with a total balance of
        <strong>E{{ number_format($balance, 2) }}</strong>.</p>

    <table cellpadding="6" cellspacing="0" border="0" style="border-collapse:collapse; width:100%; font-size:12px;">
        <thead>
            <tr>
                <th align="left" style="border-bottom:1px solid #1a1a1a;">Invoice</th>
                <th align="left" style="border-bottom:1px solid #1a1a1a;">Issue date</th>
                <th align="left" style="border-bottom:1px solid #1a1a1a;">Due date</th>
                <th align="right" style="border-bottom:1px solid #1a1a1a;">Total</th>
                <th align="right" style="border-bottom:1px solid #1a1a1a;">Balance</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoices as $invoice)
                <tr>
                    <td style="border-bottom:1px solid #ddd;">{{ $invoice->invoice_number }}</td>
                    <td style="border-bottom:1px solid #ddd;">{{ $invoice->issue_date?->format('d M Y') }}</td>
                    <td style="border-bottom:1px solid #ddd;">{{ $invoice->due_date?->format('d M Y') }}</td>
                    <td align="right" style="border-bottom:1px solid #ddd;">E{{ number_format((float) $invoice->total, 2) }}</td>
                    <td align="right" style="border-bottom:1px solid #ddd;">E{{ number_format((float) $invoice->balance_due, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <p style="margin-top:16px;">Please arrange payment at your earliest convenience, or contact us if
        there is anything to query on these invoices.</p>

    <p style="margin-top:16px; font-size:11px; color:#444;">
        <strong>Banking details</strong><br>
        {{ config('company.bank')['name'] ?? '' }} · {{ config('company.bank')['bank'] ?? '' }} ·
        {{ config('company.bank')['branch'] ?? '' }} · Account {{ config('company.bank')['account_number'] ?? '' }}
    </p>

    <p style="margin-top:20px;">Kind regards,<br>Datamatics Eswatini</p>
</body>
</html>
