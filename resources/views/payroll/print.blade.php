<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>PAYROLL {{ $run->reference }} — {{ $run->monthLabel() }}</title>
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1a1a1a; margin: 16px; font-size: 10px; }
        .toolbar { margin-bottom: 10px; }
        .toolbar button { padding: 6px 14px; font-size: 12px; cursor: pointer; }

        .head { border-bottom: 2px solid #1a1a1a; padding-bottom: 8px; }
        .company-meta { font-size: 9px; color: #444; margin-top: 3px; line-height: 1.4; }
        .doc-title { font-size: 16px; font-weight: 700; text-align: right; letter-spacing: 1px; }

        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        th, td { border: 1px solid #1a1a1a; padding: 4px 5px; vertical-align: top; word-wrap: break-word; }
        th { background: #eef6f9; font-size: 8.5px; text-transform: uppercase; letter-spacing: .3px; text-align: left; }
        .num { text-align: right; }
        td.num { white-space: nowrap; }
        thead { display: table-header-group; }
        tfoot { display: table-row-group; }
        tr { page-break-inside: avoid; }
        tfoot td { font-weight: 700; background: #f7f7f7; }

        .meta { margin-top: 8px; font-size: 9.5px; }
        .meta span { display: inline-block; margin-right: 26px; }
        .signatures { margin-top: 16px; }
        .signatures td { border: 0; border-top: 1px solid #1a1a1a; padding-top: 4px; font-size: 9px; }
        .footer { margin-top: 10px; border-top: 1px solid #1a1a1a; padding-top: 5px; font-size: 8px; color: #333; }

        @media print {
            html, body { margin: 0; }
            .toolbar { display: none; }
        }
    
        /* Full-bleed letterhead, then padded content below it. */
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 8mm 12mm 12mm; }
    </style>
</head>
<body @if($pdfMode ?? false) style="margin: 0;" @endif>
    @include('documents.partials.letterhead')
    <div class="print-page">

    @unless($pdfMode ?? false)
        <div class="toolbar"><button onclick="window.print()">Print</button></div>
    @endunless

    @include('documents.partials.letterhead', ['letterheadWidth' => '68%'])

    <table style="border: 0;">
        <tr>
            <td style="border: 0; padding: 0;">
                <div class="company-meta">
                    {{ $bank['bank'] ?? '' }} · {{ $bank['branch'] ?? '' }} · Account {{ $bank['account_number'] ?? '' }}<br>
                    Payroll period: <strong>{{ $run->monthLabel() }}</strong>
                </div>
            </td>
            <td style="border: 0; padding: 0;">
                <div class="doc-title">PAYROLL SCHEDULE</div>
                <div class="company-meta" style="text-align: right;">
                    Reference: {{ $run->reference }}<br>
                    Status: {{ $run->status }}
                </div>
            </td>
        </tr>
    </table>

    <table style="margin-top: 10px;">
        <thead>
            <tr>
                <th style="width: 4%;">#</th>
                <th style="width: 19%;">Employee</th>
                <th style="width: 14%;">Position</th>
                <th class="num" style="width: 9%;">Gross</th>
                <th class="num" style="width: 9%;">Employee ENPF</th>
                <th class="num" style="width: 9%;">Employer ENPF</th>
                <th class="num" style="width: 9%;">Taxable</th>
                <th class="num" style="width: 9%;">PAYE</th>
                <th class="num" style="width: 9%;">Other</th>
                <th class="num" style="width: 9%;">Net</th>
            </tr>
        </thead>
        <tbody>
            @foreach($run->lines as $line)
                <tr>
                    <td>{{ $line->position }}</td>
                    <td>{{ $line->employee_name }}{{ $line->is_external ? ' (ext.)' : '' }}</td>
                    <td>{{ $line->job_title }}</td>
                    <td class="num">{{ number_format((float) $line->gross, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->enpf, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->employer_enpf, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->taxable, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->paye, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->other_deductions, 2) }}</td>
                    <td class="num">{{ number_format((float) $line->net, 2) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3">TOTAL ({{ $run->lines->count() }} people)</td>
                <td class="num">{{ number_format((float) $run->gross_total, 2) }}</td>
                <td class="num">{{ number_format((float) $run->enpf_total, 2) }}</td>
                <td class="num">{{ number_format((float) $run->employer_enpf_total, 2) }}</td>
                <td></td>
                <td class="num">{{ number_format((float) $run->paye_total, 2) }}</td>
                <td class="num">{{ number_format((float) $run->deductions_total, 2) }}</td>
                <td class="num">{{ number_format((float) $run->net_total, 2) }}</td>
            </tr>
        </tfoot>
    </table>

    <div class="meta">
        <span><strong>Month:</strong> {{ $run->monthLabel() }}</span>
        <span><strong>Prepared by:</strong> {{ $run->preparer?->name ?? '—' }}</span>
        <span><strong>Date:</strong> {{ ($run->finalised_at ?? $run->updated_at ?? now())->format('d/m/Y') }}</span>
    </div>

    <p style="font-size: 8.5px; margin-top: 8px; line-height: 1.45;">
        Figures shown were saved for this payroll month. The employer ENPF share does not reduce take-home pay.
    </p>

    <table class="signatures">
        <tr>
            <td style="width: 48%;">Prepared by (name &amp; signature)</td>
            <td style="width: 4%; border-top: 0;"></td>
            <td style="width: 48%;">Approved by director (name &amp; signature)</td>
        </tr>
    </table>

    <div class="footer">Datamatics Eswatini</div>
    </div>
</body>
</html>
