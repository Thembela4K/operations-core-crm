<?php

namespace App\Http\Controllers;

use App\Services\ManagementObligationService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ManagementReportController extends Controller
{
    public function __invoke(Request $request, ManagementObligationService $obligations): View
    {
        abort_unless($request->user()->canManagePayroll() && $request->user()->canManageLedger(), 403);

        $snapshot = $obligations->snapshot();
        $groups = ['receivable' => 'Money owed to us', 'payable' => 'Money we owe suppliers', 'payroll' => 'Payroll obligations'];
        $summary = [];
        foreach ($groups as $key => $label) {
            $summary[$key] = $obligations->summary($snapshot['rows'], $key);
        }

        $rows = $snapshot['rows'];
        $data = $request->validate([
            'group' => ['nullable', 'in:receivable,payable,payroll'],
            'state' => ['nullable', 'in:Overdue,Due today,Due soon,No due date,Upcoming'],
        ]);
        foreach (['group', 'state'] as $filter) {
            if (! empty($data[$filter])) {
                $rows = $rows->where($filter, $data[$filter]);
            }
        }

        return view('reports.management', array_merge($snapshot, [
            'groups' => $groups,
            'summary' => $summary,
            'rows' => $rows,
        ]));
    }
}
