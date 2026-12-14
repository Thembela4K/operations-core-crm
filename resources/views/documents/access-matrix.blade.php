<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Operations Core CRM — Access Matrix</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; color: #171717; font-size: 9.6px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 6mm 8mm 9mm; }
        .masthead { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0b2a3d; padding-bottom: 4px; }
        .masthead h1 { margin: 0; font-size: 15px; letter-spacing: .14em; text-transform: uppercase; color: #0b2a3d; }
        .masthead p { margin: 2px 0 0; font-size: 8px; letter-spacing: .16em; text-transform: uppercase; color: #6b7280; }
        .lede { margin: 5px 0 2px; font-size: 8.8px; color: #334155; line-height: 1.35; }
        table.matrix { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.matrix th, table.matrix td { border: 1px solid #cbd5e1; padding: 3px 4px; vertical-align: middle; }
        table.matrix thead th { background: #eef6fa; color: #0b2a3d; font-size: 7.6px; text-transform: uppercase; letter-spacing: .04em; text-align: center; }
        table.matrix thead th.cap, table.matrix thead th.where { text-align: left; }
        table.matrix thead th small { display: block; margin-top: 2px; font-size: 6.6px; letter-spacing: .03em; color: #64748b; text-transform: none; }
        table.matrix tbody th { text-align: left; font-weight: 400; font-size: 8.8px; width: 27%; }
        table.matrix tbody td.where { text-align: left; font-size: 7.6px; color: #475569; width: 19%; }
        table.matrix td { text-align: center; font-size: 11px; width: 13.5%; }
        table.matrix tr.section th { background: #0b2a3d; color: #ffffff; font-size: 8px; text-transform: uppercase; letter-spacing: .1em; padding: 3px 4px; }
        .yes { color: #047857; font-weight: 700; font-size: 12px; line-height: 1; }
        .no { color: #b91c1c; font-size: 12px; line-height: 1; }
        .tag { display: block; margin-top: 2px; font-size: 6.8px; line-height: 1.15; color: #475569; }
        .scope { display: block; font-size: 7.4px; color: #64748b; line-height: 1.2; }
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

    // [task, where, management, business development, business administration, departmental users]
    $sections = [
        'People and plans' => [
            ['Create a staff account', 'People › New account', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Edit staff account details', 'People › Account', ['×'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Deactivate a staff account', 'People › Account', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Plan the week', 'Week Plan › New Entry', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Submit a weekly report', 'Week Plan › Weekly Report', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Set a meeting and invite colleagues', 'Week Plan › Meetings', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Add a year plan item', 'Week Plan › Year Plan', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Raise an IT ticket', 'IT Service Desk › New ticket', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Triage, assign and resolve IT tickets', 'IT Service Desk › Ticket', ['×'], ['×'], ['×'], ['✓', 'IT only']],
        ],
        'Policies' => [
            ['Read and acknowledge a policy', 'Policies › Policy', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Create or update a policy', 'Policies › New Policy', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Publish or withdraw a policy', 'Policies › Policy', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
        ],
        'Projects' => [
            ['Register a project', 'Projects › New Project', ['✓'], ['✓'], ['×'], ['✓', 'Own projects']],
            ['Assign a project owner', 'Projects › Assign', ['✓'], ['✓'], ['×'], ['×']],
            ['Set project department scopes', 'Projects › Scopes', ['✓'], ['✓'], ['×'], ['×']],
            ['Update project progress and status', 'Projects › Edit', ['✓'], ['✓'], ['×'], ['✓', 'Own or assigned']],
            ['Attach documents to a project', 'Projects › Attachments', ['✓'], ['✓'], ['×'], ['✓', 'Own or assigned']],
        ],
        'Operations and sales' => [
            ['Create a job card', 'Operations › New Job Card', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'Own or assigned']],
            ['Move a job card through to completion', 'Operations › Job Card', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'Own or assigned']],
            ['Create a sales quotation', 'Operations › New Quotation', ['×'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Submit a sales quotation', 'Operations › Quotation', ['×'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Approve a sales quotation', 'Operations › Quotation', ['✓'], ['×'], ['×'], ['×']],
            ['Convert an accepted quotation to an invoice', 'Operations › Quotation', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
        ],
        'Tenders' => [
            ['Create a tender', 'Tenders › New Tender', ['✓'], ['✓'], ['×'], ['×']],
            ['Assign a department to a tender', 'Tenders › Assign', ['✓'], ['✓'], ['×'], ['×']],
            ['Share tender documents with a department', 'Tenders › Share', ['✓'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Add tender important dates', 'Tenders › Important dates', ['✓'], ['✓'], ['×'], ['×']],
            ['Update tender status', 'Tenders › Status', ['✓'], ['✓'], ['×'], ['×']],
            ['Record a tender submission', 'Tenders › Submission', ['✓'], ['✓'], ['×'], ['✓', 'Scoped']],
            ['Provide a report on an assigned tender', 'Tenders › Report', ['✓'], ['✓'], ['×'], ['✓', 'Assigned only']],
        ],
        'Human resources' => [
            ['Apply for leave', 'People › Leave', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Approve or decline leave', 'People › Leave', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Maintain the holiday calendar', 'People › Calendar', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Maintain staff contracts', 'People › Contracts', ['✓'], ['×'], ['✓', '', 'Human Resources'], ['×']],
            ['Request a payslip', 'Payslips › Request', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Download own payslip', 'Payslips › Download', ['✓'], ['✓'], ['✓'], ['✓']],
        ],
        'Finance' => [
            ['Create an invoice', 'Finance › Invoices', ['✓'], ['✓'], ['✓', '', 'Finance'], ['✓', 'IT only']],
            ['Issue an invoice', 'Finance › Invoice', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
            ['Record an invoice payment', 'Finance › Invoice', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Record a receipt against an issued invoice', 'Finance › Receipts', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Create and manage delivery notes', 'Finance › Delivery Notes', ['✓'], ['×'], ['✓', '', 'Front Desk'], ['×']],
            ['Record or maintain expenses', 'Finance › Expenses', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Raise a requisition', 'Operations › Requisitions', ['✓'], ['✓'], ['✓'], ['✓', 'Scoped']],
            ['Administer requisition paperwork', 'Operations › Requisition', ['✓'], ['×'], ['✓', '', 'Finance'], ['×']],
            ['Approve requisitions and expenditure', 'Approvals › Requisitions', ['✓'], ['×'], ['×'], ['×']],
            ['Confirm release of requisition funds', 'Approvals › Requisitions', ['✓'], ['×'], ['×'], ['×']],
            ['Maintain debtor and creditor records', 'Finance › Debtors & Creditors', ['✓'], ['×'], ['×'], ['×']],
            ['Prepare payroll', 'Finance › Payroll', ['✓'], ['×'], ['×'], ['×']],
            ['Approve submitted payroll', 'Finance › Payroll', ['✓'], ['×'], ['×'], ['×']],
        ],
        'Clients, suppliers and documents' => [
            ['Manage client records', 'Clients › Client', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['×']],
            ['Add or edit suppliers', 'Suppliers › Supplier', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'IT only']],
            ['Upload a company document', 'Documents › Upload', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['×']],
            ['Download a company document', 'Documents', ['✓'], ['✓'], ['✓'], ['✓']],
        ],
        'Reports' => [
            ['Read weekly reports', 'Reports › Weekly Reports', ['✓'], ['✓'], ['✓'], ['✓']],
            ['Read year plans', 'Week Plan › Year Plan', ['✓'], ['×'], ['×'], ['×']],
            ['Review workload and sales pipeline', 'Reports › Workload, Pipeline', ['✓'], ['✓'], ['✓'], ['✓', 'Scoped']],
            ['Review the finance dashboard', 'Reports › Finance', ['✓'], ['✓', 'Scoped'], ['✓', '', 'Finance'], ['×']],
            ['Review the monthly debtors and creditors pack', 'Finance › Debtors & Creditors', ['✓'], ['×'], ['×'], ['×']],
            ['View or download an invoice receipt', 'Finance › Receipts', ['✓'], ['✓'], ['✓', '', 'Finance'], ['×']],
            ['View the supplier register', 'Suppliers', ['✓'], ['✓'], ['✓', '', 'Front Desk'], ['✓', 'IT only']],
            ['Read the audit log', 'Management › Audit Log', ['✓'], ['×'], ['×'], ['×']],
            ['View the access matrix', 'Management › Access Matrix', ['✓'], ['×'], ['×'], ['×']],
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

    <p class="lede">
        A <strong>task</strong> row is something a person does in the system — the column beside it names the screen where they do it,
        so each row maps to a button or a form. A <strong>report</strong> row is something a person reads to judge performance;
        those are collected together in the Reports block at the end.
    </p>

    <table class="matrix">
        <thead>
            <tr>
                <th class="cap">Task or report</th>
                <th class="where">Where in the system</th>
                @foreach($roles as [$role, $note])
                    <th>{{ $role }}<small>{{ $note }}</small></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($sections as $name => $rows)
                <tr class="section"><th colspan="6">{{ $name }}</th></tr>
                @foreach($rows as $row)
                    <tr>
                        <th>{{ array_shift($row) }}</th>
                        <td class="where">{{ array_shift($row) }}</td>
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
