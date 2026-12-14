<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Operations Core CRM — Access Matrix</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; color: #171717; font-size: 10px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 7mm 9mm 10mm; }
        .masthead { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0b2a3d; padding-bottom: 5px; }
        .masthead h1 { margin: 0; font-size: 16px; letter-spacing: .14em; text-transform: uppercase; color: #0b2a3d; }
        .masthead p { margin: 2px 0 0; font-size: 8.6px; letter-spacing: .16em; text-transform: uppercase; color: #6b7280; }
        table.matrix { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.matrix th, table.matrix td { border: 1px solid #cbd5e1; padding: 3.4px 5px; vertical-align: middle; }
        table.matrix th.cap, table.matrix tbody th { width: 32%; }
        table.matrix thead th { background: #eef6fa; color: #0b2a3d; font-size: 8.4px; text-transform: uppercase; letter-spacing: .05em; text-align: center; }
        table.matrix thead th.cap { text-align: left; }
        table.matrix thead th small { display: block; margin-top: 2px; font-size: 7px; letter-spacing: .04em; color: #64748b; text-transform: none; }
        table.matrix tbody th { text-align: left; font-weight: 400; font-size: 9.4px; }
        table.matrix td { text-align: center; font-size: 12px; width: 16%; }
        table.matrix tr.section th { background: #0b2a3d; color: #ffffff; font-size: 8.6px; text-transform: uppercase; letter-spacing: .1em; padding: 3.6px 5px; }
        .yes { color: #047857; font-weight: 700; font-size: 13px; line-height: 1; }
        .no { color: #b91c1c; font-size: 13px; line-height: 1; }
        .tag { display: block; margin-top: 2px; font-size: 7.2px; line-height: 1.2; letter-spacing: .01em; color: #475569; }
        .scope { display: block; font-size: 8px; color: #64748b; line-height: 1.25; }
    </style>
</head>
<body>
@php
    $roles = [
        ['Management', 'Director and Managing Director'],
        ['Business Development', 'Projects and operations'],
        ['Business Administration', 'Office Administrator — Human Resources, Finance, Front Desk'],
        ['Departmental Users', 'IT, MIS, GIS and other teams'],
    ];

    // [task, management, business development, business administration, departmental users]
    // Cells: [mark, note, sub-field tag]
    $sections = [
        'People, plans and support' => [
            ['Create a staff account', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Edit staff account details', ['×'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Deactivate a staff account', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['View anyone\'s week plan', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Create or update own week plan', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Submit own weekly report', ['✓'], ['✓'], ['✓'], ['✓']],
            ['View all weekly reports', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Set a meeting and invite colleagues', ['✓'], ['✓'], ['✓'], ['✓']],
            ['View year plans', ['✓'], ['×'], ['×'], ['×']],
            ['Add or update a year plan item', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Raise an IT ticket', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Triage, assign and resolve IT tickets', ['×'], ['×'], ['×'], ['✓', 'IT only']],
        ],
        'Policies' => [
            ['Read a policy', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Acknowledge a policy', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Create or update a policy', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Publish or withdraw a policy', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
        ],
        'Projects' => [
            ['Register a project', ['✓'], ['✓'], ['×'], ['✓', 'Own projects']],
            ['Assign a project owner', ['✓'], ['✓'], ['×'], ['×']],
            ['Set project department scopes', ['✓'], ['✓'], ['×'], ['×']],
            ['Update project progress and status', ['✓'], ['✓'], ['×'], ['✓', 'Own or assigned']],
            ['Attach documents to a project', ['✓'], ['✓'], ['×'], ['✓', 'Own or assigned']],
        ],
        'Operations and sales' => [
            ['Create a job card', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'Own or assigned']],
            ['Move a job card through progress to completion', ['✓'], ['✓'], ['×'], ['✓', 'Own or assigned']],
            ['Create a sales quotation', ['×'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Submit a sales quotation', ['×'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Approve a sales quotation', ['✓'], ['×'], ['×'], ['×']],
            ['Convert an accepted quotation to an invoice', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
            ['Record work in the week plan', ['✓'], ['✓'], ['✓'], ['✓']],
        ],
        'Tenders' => [
            ['Create a tender', ['✓'], ['✓'], ['×'], ['×']],
            ['Assign a department to a tender', ['✓'], ['✓'], ['×'], ['×']],
            ['Share tender documents with a department', ['✓'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Add tender important dates', ['✓'], ['✓'], ['×'], ['×']],
            ['Update tender status', ['✓'], ['✓'], ['×'], ['×']],
            ['Record a tender submission', ['✓'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Provide a report on an assigned tender', ['✓'], ['✓'], ['×'], ['✓', 'Assigned only']],
        ],
        'Human resources' => [
            ['Apply for leave or view own requests', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Approve or decline leave', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Maintain the holiday calendar', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['View or maintain staff contracts', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Request a payslip for a payroll month', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Download, print or view own payslip', ['✓'], ['✓'], ['✓'], ['✓']],
        ],
        'Finance' => [
            ['Create an invoice', ['✓'], ['✓'], ['✓', '', 'Finance'], ['✓', 'IT only']],
            ['Issue an invoice', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
            ['Record an invoice payment', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Create and manage delivery notes', ['✓'], ['×'], ['✓', '', 'Front Desk'], ['×']],
            ['Record or maintain expenses', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Raise a requisition', ['✓'], ['✓'], ['✓'], ['✓', 'Scoped']],
            ['Administer requisition paperwork', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Approve requisitions and expenditure', ['✓'], ['×'], ['×'], ['×']],
            ['Confirm release of requisition funds', ['✓'], ['×'], ['×'], ['×']],
            ['Maintain debtor and creditor records', ['✓'], ['×'], ['×'], ['×']],
            ['Forward the monthly debtors and creditors pack', ['✓'], ['×'], ['×'], ['×']],
            ['Prepare payroll', ['✓'], ['×'], ['×'], ['×']],
            ['Approve submitted payroll', ['✓'], ['×'], ['×'], ['×']],
            ['Record a receipt against an issued invoice', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['View or download an invoice receipt', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
            ['View the finance dashboard and reports', ['✓'], ['✓', 'Scoped'], ['✓', '', 'Finance'], ['×']],
        ],
        'Clients, suppliers and documents' => [
            ['Manage client records', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['×']],
            ['View the supplier register', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'IT only']],
            ['Add or edit suppliers', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'IT only']],
            ['Upload a company document', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['×']],
            ['Download a company document', ['✓'], ['✓'], ['✓'], ['✓']],
        ],
        'Management tools' => [
            ['View the audit log', ['✓'], ['×'], ['×'], ['×']],
            ['View the access matrix', ['✓'], ['×'], ['×'], ['×']],
        ],
    ];

    $cell = function ($mark): string {
        $value = is_array($mark) ? $mark : [$mark];
        $icon = trim((string) ($value[0] ?? '×'));
        $note = trim((string) ($value[1] ?? ''));
        $tag = trim((string) ($value[2] ?? ''));
        $class = $icon === '✓' ? 'yes' : 'no';
        $html = '<td><span class="'.$class.'">'.$icon.'</span>';

        if ($note !== '') {
            $html .= '<span class="scope">'.$note.'</span>';
        }

        if ($tag !== '') {
            $html .= '<span class="tag">'.$tag.'</span>';
        }

        return $html.'</td>';
    };
@endphp

@include('documents.partials.letterhead')

<div class="print-page">
    <div class="masthead">
        <div>
            <h1>Operations Core CRM</h1>
            <p>Datamatics Eswatini / Access Matrix</p>
        </div>
    </div>

    <table class="matrix">
        <thead>
            <tr>
                <th class="cap">Task</th>
                @foreach($roles as [$role, $note])
                    <th>{{ $role }}<small>{{ $note }}</small></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($sections as $name => $rows)
                <tr class="section"><th colspan="5">{{ $name }}</th></tr>
                @foreach($rows as $row)
                    <tr>
                        <th>{{ array_shift($row) }}</th>
                        @foreach($row as $mark)
                            {!! $cell($mark) !!}
                        @endforeach
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</div>
</body>
</html>
