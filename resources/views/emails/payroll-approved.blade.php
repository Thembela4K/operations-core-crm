<!doctype html>
<html>
<body style="font-family: Arial, sans-serif; color:#1f2933; line-height:1.6;">
    <h2 style="margin:0 0 12px; color:#0b2a3d;">Payroll approved</h2>

    <p>Dear {{ $run->preparer?->name ?: 'Colleague' }},</p>

    <p>
        The payroll you prepared has been approved by {{ $approver->name }}, Managing Director.
        Payslips have been issued to the staff on the run.
    </p>

    <table style="border-collapse:collapse; margin:16px 0;">
        <tr><td style="padding:4px 16px 4px 0;">Payroll</td><td><strong>{{ $run->reference }}</strong></td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Month</td><td>{{ $run->monthLabel() }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Net total</td><td>E{{ number_format((float) $run->net_total, 2) }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Approved on</td><td>{{ $run->approved_at?->format('d M Y H:i') }}</td></tr>
    </table>

    <p style="margin:20px 0;">
        <a href="{{ $url }}" style="display:inline-block;padding:12px 18px;background:#087aa5;color:#ffffff;text-decoration:none;border-radius:6px;">
            Open the payroll run
        </a>
    </p>

    <p style="margin-top:24px;">Kind regards,<br>Datamatics Eswatini</p>
</body>
</html>
