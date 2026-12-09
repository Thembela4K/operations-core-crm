<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip {{ $payslip->run?->monthLabel() }} — {{ $payslip->user?->name }}</title>
    <style>
        @page { size: A4; margin: 16mm; }
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #111827; font-size: 11px; margin: 0; }
        .wrap { max-width: 760px; margin: 0 auto; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #087aa5; padding-bottom: 12px; }
        .brand { display: flex; gap: 12px; align-items: center; }
        .brand img { height: 54px; width: auto; }
        .brand h1 { font-size: 16px; margin: 0; letter-spacing: 0.08em; text-transform: uppercase; color: #0b2a3d; }
        .brand p { margin: 2px 0 0; font-size: 9px; color: #6b7280; letter-spacing: 0.14em; text-transform: uppercase; }
        .doc { text-align: right; }
        .doc strong { display: block; font-size: 18px; letter-spacing: 0.06em; color: #087aa5; text-transform: uppercase; }
        .doc span { display: block; font-size: 10px; color: #374151; margin-top: 2px; }
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 14px 0; }
        .meta div { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 10px; }
        .meta dt { font-size: 8px; letter-spacing: 0.1em; text-transform: uppercase; color: #6b7280; margin: 0 0 2px; }
        .meta dd { margin: 0; font-size: 11px; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #eef6fa; color: #0b2a3d; font-size: 9px; text-transform: uppercase; letter-spacing: 0.08em; text-align: left; padding: 6px 8px; border-bottom: 1px solid #cfe3ec; }
        td { padding: 6px 8px; border-bottom: 1px solid #eef2f6; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .section { margin-top: 16px; }
        .section h2 { font-size: 10px; text-transform: uppercase; letter-spacing: 0.1em; color: #087aa5; margin: 0 0 4px; }
        .totals { margin-top: 14px; display: grid; grid-template-columns: 1.4fr 1fr; gap: 16px; }
        .summary { border: 2px solid #087aa5; border-radius: 8px; padding: 10px 12px; }
        .summary dl { margin: 0; display: grid; gap: 4px; }
        .summary div { display: flex; justify-content: space-between; gap: 10px; font-size: 10px; }
        .summary .net { border-top: 1px solid #cfe3ec; margin-top: 6px; padding-top: 6px; font-size: 13px; font-weight: 700; color: #0b2a3d; }
        .sign { margin-top: 26px; display: grid; grid-template-columns: 1fr 1fr; gap: 28px; }
        .sign div { border-top: 1px solid #9ca3af; padding-top: 4px; font-size: 9px; color: #6b7280; }
        .foot { margin-top: 22px; border-top: 1px solid #111827; padding-top: 5px; font-size: 8px; color: #6b7280; display: flex; justify-content: space-between; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
<div class="wrap">
    <div class="no-print" style="text-align:right; margin-bottom:10px;">
        <button onclick="window.print()" style="padding:8px 14px;background:#087aa5;color:#fff;border:0;border-radius:6px;cursor:pointer;">Print payslip</button>
    </div>

    <div class="head">
        <div class="brand">
            @if(file_exists(public_path('images/app-logo.png')))
                <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('images/app-logo.png'))) }}" alt="Datamatics Eswatini">
            @endif
            <div>
                <h1>Datamatics Eswatini</h1>
                <p>Business Operations Portal</p>
            </div>
        </div>
        <div class="doc">
            <strong>Payslip</strong>
            <span>{{ $payslip->run?->monthLabel() }}</span>
            <span>Reference {{ $payslip->run?->reference }}</span>
        </div>
    </div>

    <dl class="meta">
        <div><dt>Employee</dt><dd>{{ $payslip->user?->name }}</dd></div>
        <div><dt>Job title</dt><dd>{{ $line->job_title ?: '—' }}</dd></div>
        <div><dt>Department</dt><dd>{{ $payslip->user?->department?->name ?? '—' }}</dd></div>
        <div><dt>Pay date</dt><dd>{{ $payslip->run?->finalised_at?->format('d M Y') ?? '—' }}</dd></div>
    </dl>

    <div class="section">
        <h2>Earnings</h2>
        <table>
            <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
            <tbody>
                <tr><td>Gross pay</td><td class="num">E{{ number_format((float) $line->gross, 2) }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2>Deductions</h2>
        <table>
            <thead><tr><th>Description</th><th class="num">Amount</th></tr></thead>
            <tbody>
                <tr><td>PAYE</td><td class="num">E{{ number_format((float) $line->paye, 2) }}</td></tr>
                <tr><td>ENPF (employee)</td><td class="num">E{{ number_format((float) $line->enpf, 2) }}</td></tr>
                @if((float) $line->other_deductions > 0)
                    <tr><td>Other deductions</td><td class="num">E{{ number_format((float) $line->other_deductions, 2) }}</td></tr>
                @endif
            </tbody>
        </table>
    </div>

    <div class="totals">
        <div>
            <h2 style="font-size:10px;text-transform:uppercase;letter-spacing:.1em;color:#087aa5;margin:0 0 4px;">Employer contribution</h2>
            <table>
                <tbody>
                    <tr><td>ENPF (employer)</td><td class="num">E{{ number_format((float) $line->employer_enpf, 2) }}</td></tr>
                </tbody>
            </table>
            <p style="font-size:9px;color:#6b7280;margin-top:8px;">
                Taxable income for the month: E{{ number_format((float) $line->taxable, 2) }}.
                Figures are for the payroll month shown and were approved by the business.
            </p>
        </div>
        <div class="summary">
            <dl>
                <div><span>Gross pay</span><strong>E{{ number_format((float) $line->gross, 2) }}</strong></div>
                <div><span>Total deductions</span><strong>E{{ number_format((float) $line->gross - (float) $line->net, 2) }}</strong></div>
                <div class="net"><span>Net pay</span><span>E{{ number_format((float) $line->net, 2) }}</span></div>
            </dl>
        </div>
    </div>

    <div class="sign">
        <div>Approved by {{ $payslip->decider?->name ?? 'the business' }} on {{ $payslip->decided_at?->format('d M Y') ?? '—' }}</div>
        <div>Employee signature / date</div>
    </div>

    <div class="foot">
        <span>Datamatics Eswatini</span>
        <span>Generated {{ now()->format('d M Y H:i') }}</span>
    </div>
</div>
</body>
</html>
