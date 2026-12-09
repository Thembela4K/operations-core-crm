<!doctype html>
<html>
<body style="font-family: Arial, sans-serif; color:#1f2933; line-height:1.6;">
    <h2 style="margin:0 0 12px; color:#0b2a3d;">Payroll awaiting your approval</h2>

    <p>Dear {{ $run->approver?->name ?: 'Managing Director' }},</p>

    <p>
        A payroll has been prepared and is now waiting for your approval before payslips are issued.
        This is the final check before the figures reach staff.
    </p>

    <table style="border-collapse:collapse; margin:16px 0;">
        <tr><td style="padding:4px 16px 4px 0;">Payroll</td><td><strong>{{ $run->reference }}</strong></td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Month</td><td>{{ $run->monthLabel() }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Gross</td><td>E{{ number_format((float) $run->gross_total, 2) }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">PAYE</td><td>E{{ number_format((float) $run->paye_total, 2) }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">ENPF</td><td>E{{ number_format((float) $run->enpf_total + (float) $run->employer_enpf_total, 2) }}</td></tr>
        <tr><td style="padding:4px 16px 4px 0;">Net</td><td><strong>E{{ number_format((float) $run->net_total, 2) }}</strong></td></tr>
    </table>

    <p>Please review the run and approve it in the portal. Payslips are generated at the moment you approve.</p>

    <p style="margin:20px 0;">
        <a href="{{ $approveUrl }}" style="display:inline-block;padding:12px 18px;background:#087aa5;color:#ffffff;text-decoration:none;border-radius:6px;">
            Review and approve payroll
        </a>
    </p>

    <p style="font-size:13px;color:#6b7280;word-break:break-all;">{{ $approveUrl }}</p>

    <p style="margin-top:24px;">Kind regards,<br>Datamatics Eswatini</p>
</body>
</html>
