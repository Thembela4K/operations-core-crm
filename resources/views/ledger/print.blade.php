<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Debtors &amp; Creditors — Datamatics Eswatini</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; margin: 18px; font-size: 10.5px; }
        .toolbar { margin-bottom: 12px; }
        .toolbar button { padding: 6px 14px; font-size: 12px; cursor: pointer; }

        .head { border-bottom: 2px solid #1a1a1a; padding-bottom: 10px; display: flex; align-items: center; justify-content: space-between; }
        .brand { display: flex; align-items: center; gap: 12px; }
        .logo { width: 150px; height: auto; }
        .company { font-size: 16px; font-weight: 700; letter-spacing: .6px; line-height: 1.25; }

        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        th, td { border: 1px solid #1a1a1a; padding: 4px 6px; vertical-align: top; word-wrap: break-word; }
        th { background: #eef6f9; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; text-align: left; }
        .num { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 700; background: #f7f7f7; }

        .section-title { margin: 14px 0 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .6px; }
        .notes { margin-top: 14px; border: 1px solid #1a1a1a; padding: 8px; font-size: 9.5px; line-height: 1.5; }
        .footer { margin-top: 14px; border-top: 1px solid #1a1a1a; padding-top: 5px; font-size: 8px; color: #333; }

        @if($pdfMode ?? false)
        body { margin: 0; }
        .head, .brand { display: block; }
        @endif
        @media print { .toolbar { display: none; } html, body { width: 190mm; margin: 0; } }
    </style>
</head>
<body>
    @unless($pdfMode ?? false)<div class="toolbar"><button onclick="window.print()">Print</button></div>@endunless

    <div class="head">
        <div class="brand">
            @if(file_exists($logo))
                <img class="logo" src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" alt="Datamatics Eswatini">
            @endif
            <div class="company">DATAMATICS ESWATINI</div>
        </div>
        <div style="text-align: right;">
            <div style="font-size: 14px; font-weight: 700;">{{ isset($recordType) ? strtoupper($recordType).' RECORD' : 'DEBTORS & CREDITORS' }}</div>
            <div style="font-size: 9px; color: #444;">
                @if(isset($recordType))
                    Reference: {{ $recordReference }} | Status: {{ $recordStatus }}
                    @if($recordDue) | Due: {{ $recordDue->format('d M Y') }} @endif
                    @if($recordDate) | Figures as of {{ $recordDate->format('d M Y') }} @endif
                @else
                    {{ $from || $to ? 'Period: '.($from?->format('d M Y') ?? 'start').' – '.($to?->format('d M Y') ?? 'today') : 'As at '.now()->format('d M Y') }}
                @endif
            </div>
        </div>
    </div>

    @if(!isset($recordType) || $recordType === 'debtor')
    <div class="section-title">Debtors</div>
    <table>
        <thead>
            <tr>
                <th style="width: 46%;">Name</th>
                <th class="num" style="width: 18%;">Amount</th>
                <th style="width: 18%;">Status</th>
                <th class="num" style="width: 18%;">Balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($debtors as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2) }}</td>
                    <td>{{ $row['status'] }}</td>
                    <td class="num">{{ number_format($row['balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Nothing outstanding.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL</td>
                <td class="num">{{ number_format($debtorTotal, 2) }}</td>
                <td></td>
                <td class="num">{{ number_format($debtorBalance, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @endif
    @if(!isset($recordType) || $recordType === 'creditor')
    <div class="section-title">Creditors</div>
    <table>
        <thead>
            <tr>
                <th style="width: 46%;">Name</th>
                <th class="num" style="width: 18%;">Amount</th>
                <th style="width: 18%;">Proposed</th>
                <th class="num" style="width: 18%;">Balance</th>
            </tr>
        </thead>
        <tbody>
            @forelse($creditors as $row)
                <tr>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ number_format($row['amount'], 2) }}</td>
                    <td>{{ number_format($row['proposed'] ?? 0, 2) }}</td>
                    <td class="num">{{ number_format($row['balance'], 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Nothing owed.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td>TOTAL</td>
                <td class="num">{{ number_format($creditorTotal, 2) }}</td>
                <td></td>
                <td class="num">{{ number_format($creditorBalance, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    @endif

    @if(filled($notes))
        <div class="notes">
            <strong>NOTES</strong><br>
            {{ $notes }}
        </div>
    @endif

    <div class="footer">Datamatics Eswatini</div>
</body>
</html>
