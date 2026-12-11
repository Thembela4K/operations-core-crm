<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Operations Core CRM — Access Matrix</title>
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; color: #171717; font-size: 8.4px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .doc-letterhead { display: block; width: 100%; height: auto; margin: 0; padding: 0; }
        .print-page { padding: 7mm 10mm 10mm; }
        .masthead { display: flex; justify-content: space-between; align-items: flex-end; border-bottom: 2px solid #0b2a3d; padding-bottom: 5px; }
        .masthead h1 { margin: 0; font-size: 14px; letter-spacing: .14em; text-transform: uppercase; color: #0b2a3d; }
        .masthead p { margin: 2px 0 0; font-size: 7.2px; letter-spacing: .16em; text-transform: uppercase; color: #6b7280; }
        .masthead .stamp { text-align: right; font-size: 7.4px; color: #6b7280; line-height: 1.5; }
        .lede { margin: 7px 0 3px; font-size: 8.8px; color: #334155; }
        .lede strong { color: #0b2a3d; }
        table.matrix { width: 100%; border-collapse: collapse; margin-top: 4px; }
        table.matrix th, table.matrix td { border: 1px solid #cbd5e1; padding: 2.6px 4px; vertical-align: middle; }
        table.matrix thead th { background: #eef6fa; color: #0b2a3d; font-size: 6.8px; text-transform: uppercase; letter-spacing: .06em; text-align: center; }
        table.matrix thead th.cap { text-align: left; }
        table.matrix tbody th { text-align: left; font-weight: 400; font-size: 7.6px; background: #ffffff; }
        table.matrix td { text-align: center; font-size: 8.6px; }
        table.matrix tr.section th { background: #0b2a3d; color: #ffffff; font-size: 7.2px; text-transform: uppercase; letter-spacing: .1em; padding: 3.4px 5px; }
        .yes { color: #047857; font-weight: 700; }
        .no { color: #b91c1c; }
        .scope { font-size: 6.6px; color: #64748b; display: block; line-height: 1.25; }
        .legend { margin-top: 6px; display: flex; gap: 12px; font-size: 6.9px; color: #475569; }
        .legend b { color: #0b2a3d; }
        .notes { margin-top: 6px; display: grid; grid-template-columns: 1fr 1fr; gap: 3px 12px; font-size: 6.9px; color: #475569; }
        .notes div b { color: #0b2a3d; letter-spacing: .04em; }
        .foot { margin-top: 8px; border-top: 1px solid #111827; padding-top: 3px; font-size: 6.6px; color: #6b7280; display: flex; justify-content: space-between; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
@php
    $roles = ['Management', 'Business Development Manager', 'Human Resources', 'Front Desk', 'Departmental Users'];
    // ✓ allowed, × not allowed, or [mark, note]
    $sections = [
        'People, plans & support' => [
            ['Create staff accounts', ['✓', 'Managers may create any account'], ['×', ''], ['✓', 'Owns account administration'], ['×', ''], ['×', '']],
            ['Edit staff account details and roles', ['✓', 'Managers may edit any account'], ['×', ''], ['✓', 'Owns account administration'], ['×', ''], ['×', '']],
            ['Deactivate or delete staff accounts', ['✓', ''], ['×', ''], ['✓', 'Deactivation is not deletion'], ['×', ''], ['×', '']],
            ['Edit own account details', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['View anyone\'s Week Plan', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Create or update own Week Plan', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Submit own Weekly Report', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['View all Weekly Reports', ['✓', 'Public to all staff'], ['✓', 'Public to all staff'], ['✓', 'Public to all staff'], ['✓', 'Public to all staff'], ['✓', 'Public to all staff']],
            ['Call a meeting or invite colleagues', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['View Year Plans', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
            ['Add or update Year Plan items', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
            ['Raise an IT ticket', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Triage, assign or resolve IT tickets', ['×', ''], ['×', ''], ['×', ''], ['×', ''], ['✓', 'IT only']],
        ],
        'Policies' => [
            ['View policies', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Create or update policies', ['×', ''], ['×', ''], ['✓', 'HR owns policies'], ['×', ''], ['×', '']],
            ['Publish or withdraw a policy', ['×', ''], ['×', ''], ['✓', 'HR owns policies'], ['×', ''], ['×', '']],
            ['Acknowledge a policy', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
        ],
        'Projects, operations & sales' => [
            ['Lead Projects and Operations coordination', ['×', 'Management oversees, does not lead'], ['✓', 'BDM owns Projects and Operations'], ['×', ''], ['×', ''], ['×', '']],
            ['Oversee Projects and Operations', ['✓', 'Oversight only'], ['✓', ''], ['×', ''], ['✓', 'Support scope'], ['✓', 'Scoped']],
            ['Create or update projects', ['✓', ''], ['✓', ''], ['×', ''], ['✓', 'Own or assigned'], ['✓', 'Own or assigned']],
            ['Assign or reassign a project owner', ['✓', ''], ['✓', ''], ['×', ''], ['×', ''], ['×', '']],
            ['Update tasks and assignments', ['✓', 'Scoped'], ['✓', 'Scoped'], ['×', ''], ['✓', 'Scoped'], ['✓', 'Own or assigned']],
            ['Coordinate direct and ESSPRA tenders', ['✓', 'Oversight'], ['✓', ''], ['×', ''], ['✓', 'Support'], ['✓', 'Scoped']],
            ['Prepare sales quotations', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['✓', 'Scoped']],
            ['Approve sales quotations', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
            ['Manage client records', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['×', '']],
            ['View, add or edit suppliers', ['×', ''], ['✓', ''], ['×', ''], ['✓', ''], ['✓', 'IT only']],
            ['Review workload and sales pipeline', ['✓', ''], ['✓', ''], ['×', ''], ['✓', 'Scoped'], ['✓', 'Scoped']],
        ],
        'Human resources' => [
            ['Apply for leave or view own requests', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Approve or decline leave', ['✓', 'Management only'], ['×', ''], ['✓', 'HR processes leave'], ['×', ''], ['×', '']],
            ['Maintain the holiday calendar', ['✓', ''], ['×', ''], ['✓', 'HR owns the calendar'], ['×', ''], ['×', '']],
            ['Clock in or clock out (suspended)', ['×', ''], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
            ['View or maintain staff contracts', ['✓', ''], ['×', ''], ['✓', 'HR owns contracts'], ['×', ''], ['×', '']],
            ['Request a payslip for a payroll month', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', ''], ['✓', '']],
            ['Approve or reject a payslip request', ['✓', ''], ['×', ''], ['✓', 'HR processes payslips'], ['×', ''], ['×', '']],
            ['Download, print or view own payslip', ['✓', 'Anyone may take their own'], ['✓', 'Anyone may take their own'], ['✓', 'Anyone may take their own'], ['✓', 'Anyone may take their own'], ['✓', 'Anyone may take their own']],
            ['View, print or download someone else\'s payslip', ['×', ''], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ],
    ];

    $financeRows = [
        ['Record or maintain expenses', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['×', '']],
        ['Raise a requisition', ['✓', ''], ['✓', ''], ['✓', ''], ['✓', 'Scoped'], ['✓', 'Scoped']],
        ['Administer requisition paperwork', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['×', '']],
        ['Approve requisitions and expenditure', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Confirm release of requisition funds', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Manage day-to-day Finance', ['×', ''], ['×', ''], ['×', ''], ['✓', ''], ['×', '']],
        ['Create standalone invoices', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['✓', 'IT only']],
        ['Create or manage delivery notes', ['✓', ''], ['✓', ''], ['×', ''], ['✓', ''], ['×', '']],
        ['Record invoice payments', ['×', ''], ['×', ''], ['×', ''], ['✓', ''], ['×', '']],
        ['Maintain debtor and creditor records', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Forward the monthly Debtors and Creditors pack', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Prepare payroll', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Approve submitted payroll', ['✓', 'Management only'], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['View the Finance dashboard and reports', ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['×', '']],
        ['View audit logs (read only)', ['✓', ''], ['×', ''], ['×', ''], ['×', ''], ['×', '']],
        ['Receive CRM email notifications', ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped']],
        ['Use CRM AI assistance', ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped'], ['✓', 'Scoped']],
    ];
    $sections['Finance, audit & shared tools'] = $financeRows;

    $cell = function ($mark) {
        $value = is_array($mark) ? $mark : [$mark, ''];
        $icon = trim($value[0]);
        $note = trim($value[1] ?? '');
        $class = $icon === '✓' ? 'yes' : 'no';

        return '<td><span class="'.$class.'">'.$icon.'</span>'.($note !== '' ? '<span class="scope">'.$note.'</span>' : '').'</td>';
    };
@endphp

@include('documents.partials.letterhead')

<div class="print-page">
    <div class="masthead">
        <div>
            <h1>Operations Core CRM</h1>
            <p>Datamatics Eswatini / Access Matrix</p>
        </div>
        <div class="stamp">
            {{ count($sections) }} capability groups<br>
            {{ now()->format('d M Y') }} · Review copy<br>
            Proposed access, not a live system change
        </div>
    </div>

    <p class="lede">
        <strong>Who can do what.</strong> Directors and the Managing Director appear together as <em>Management</em>.
        Human Resources owns all account work: creation, editing and deletion. Weekly Reports are public to every member of staff;
        Year Plans are visible to Management only. Payslips are personal — anyone may download their own and nobody may open another person’s.
    </p>

    <table class="matrix">
        <thead>
            <tr>
                <th class="cap">Capability</th>
                @foreach($roles as $role)
                    <th>{{ $role }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($sections as $name => $rows)
                <tr class="section"><th colspan="6">{{ $name }}</th></tr>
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

    <div class="legend">
        <span><b>✓</b> Allowed</span>
        <span><b>×</b> Not allowed</span>
        <span>A note under a tick limits what that role may do.</span>
        <span><b>Scoped</b> existing role or record limits apply.</span>
    </div>

    <div class="notes">
        <div><b>ACCOUNTS</b> Human Resources creates, edits and deactivates staff accounts. Deactivation is not deletion; records remain for audit.</div>
        <div><b>WEEKLY REPORTS</b> Read access is public; writing is limited to your own report. Week Plans and Weekly Reports are separate.</div>
        <div><b>YEAR PLANS</b> Visible and editable by Management only — plans are strategic, not operational, documents.</div>
        <div><b>PROJECTS & OPERATIONS</b> The Business Development Manager leads coordination across teams; Management oversees without taking the lead.</div>
        <div><b>POLICIES</b> Human Resources owns the policy library: drafting, publishing and withdrawing. Everyone reads and acknowledges.</div>
        <div><b>PAYSLIPS</b> Request, approval and viewing are separate. Only the named employee may open, print or download a payslip.</div>
        <div><b>ATTENDANCE</b> Clock-in and clock-out remain suspended following staff feedback. Biometric timekeeping is a future option.</div>
        <div><b>FINANCE</b> Debtors and creditors travel to Management as one monthly pack; payroll is forwarded and approved individually.</div>
    </div>

    <div class="foot">
        <span>Datamatics Eswatini · Operations Core CRM · Access Matrix</span>
        <span>Review copy · {{ now()->format('d M Y') }}</span>
    </div>
</div>
</body>
</html>
