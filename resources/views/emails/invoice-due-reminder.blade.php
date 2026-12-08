<!doctype html>
<html>
<body style="font-family: Arial, sans-serif; color: #1f2933; line-height: 1.6;">
    <h2 style="margin: 0 0 12px;">{{ $overdue ? 'Invoice overdue' : 'Invoice due soon' }}</h2>

    <p>Dear {{ $client->name }},</p>

    <p>
        @if($overdue)
            Our invoice <strong>{{ $invoice->invoice_number }}</strong> fell due on
            {{ $invoice->due_date?->format('d M Y') }} and remains outstanding.
        @else
            A reminder that invoice <strong>{{ $invoice->invoice_number }}</strong> is due on
            {{ $invoice->due_date?->format('d M Y') }}.
        @endif
    </p>

    <table style="border-collapse: collapse; margin: 16px 0;">
        <tr><td style="padding: 4px 16px 4px 0;">Invoice</td><td><strong>{{ $invoice->invoice_number }}</strong></td></tr>
        <tr><td style="padding: 4px 16px 4px 0;">Total</td><td>E{{ number_format((float) $invoice->total, 2) }}</td></tr>
        <tr><td style="padding: 4px 16px 4px 0;">Paid</td><td>E{{ number_format((float) $invoice->amount_paid, 2) }}</td></tr>
        <tr><td style="padding: 4px 16px 4px 0;">Balance</td><td><strong>E{{ number_format((float) $invoice->balance_due, 2) }}</strong></td></tr>
    </table>

    <p>Please arrange payment or contact us if you have any questions.</p>

    <p style="margin-top: 24px;">Datamatics Eswatini</p>
</body>
</html>
