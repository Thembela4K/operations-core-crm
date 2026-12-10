<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Expenses statement — {{ $periodLabel }}</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; color: #171717; font-size: 11px; margin: 0; }
        .head { display: flex; justify-content: space-between; border-bottom: 3px solid #087aa5; padding-bottom: 10px; }
        .head h1 { font-size: 15px; margin: 0; letter-spacing: .08em; text-transform: uppercase; color: #0b2a3d; }
        .head p { margin: 2px 0 0; font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: .12em; }
        .doc { text-align: right; }
        .doc strong { display: block; font-size: 15px; color: #087aa5; text-transform: uppercase; letter-spacing: .06em; }
        .doc span { font-size: 9px; color: #4b5563; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th { background: #eef6fa; color: #0b2a3d; font-size: 8.5px; text-transform: uppercase; letter-spacing: .07em; text-align: left; padding: 5px 6px; border-bottom: 1px solid #cfe3ec; }
        td { padding: 5px 6px; border-bottom: 1px solid #eef2f6; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        h2 { font-size: 10px; text-transform: uppercase; letter-spacing: .09em; color: #087aa5; margin: 16px 0 2px; }
        .month-total { background: #f7fafc; font-weight: 700; }
        .grand { margin-top: 16px; border: 2px solid #087aa5; border-radius: 6px; padding: 8px 10px; display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; color: #0b2a3d; }
        .foot { margin-top: 18px; border-top: 1px solid #111827; padding-top: 4px; font-size: 8px; color: #6b7280; }
    
        /* Full-bleed letterhead, then padded content below it. */
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 8mm 12mm 12mm; }
    </style>
</head>
<body>
    @include('documents.partials.letterhead')
    <div class="print-page">

    <div class="head">
        <div>
            <h1>Datamatics Eswatini</h1>
            <p>Business Operations Portal</p>
        </div>
        <div class="doc">
            <strong>Expenses Statement</strong>
            <span>{{ $periodLabel }}</span>
            <span>Generated {{ now()->format('d M Y H:i') }}</span>
        </div>
    </div>

    @forelse($groups as $month => $expenses)
        <h2>{{ $month }}</h2>
        <table>
            <thead>
                <tr><th>Date</th><th>Reference</th><th>Payee</th><th>Category</th><th class="num">Amount</th></tr>
            </thead>
            <tbody>
                @foreach($expenses as $expense)
                    <tr>
                        <td>{{ $expense->expense_date?->format('d M Y') }}</td>
                        <td>{{ $expense->expense_number }}</td>
                        <td>{{ $expense->payee }}</td>
                        <td>{{ $expense->category }}</td>
                        <td class="num">E{{ number_format((float) ($expense->total_amount ?? $expense->amount), 2) }}</td>
                    </tr>
                @endforeach
                <tr class="month-total">
                    <td colspan="4">{{ $month }} total</td>
                    <td class="num">E{{ number_format($expenses->sum(fn ($e) => (float) ($e->total_amount ?? $e->amount)), 2) }}</td>
                </tr>
            </tbody>
        </table>
    @empty
        <p style="margin-top:20px;">No expenses recorded for this period.</p>
    @endforelse

    <div class="grand"><span>Total for {{ $periodLabel }}</span><span>E{{ number_format($total, 2) }}</span></div>

    <div class="foot">Datamatics Eswatini · Expenses statement · {{ $periodLabel }}</div>
    </div>
</body>
</html>
