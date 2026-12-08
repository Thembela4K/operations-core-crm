<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\CompanyReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(Request $request, CompanyReportService $reports): View
    {
        $user = $request->user();
        abort_unless($user->canViewReports(), 403);

        $filters = $request->validate([
            'period' => ['nullable', 'in:month,last-month,quarter,last-quarter'],
            'department' => ['nullable', 'integer', 'exists:departments,id'],
        ]);
        $period = $filters['period'] ?? 'month';
        $department = isset($filters['department']) ? (int) $filters['department'] : null;
        $departments = Department::query()->orderBy('name')->pluck('name', 'id');

        return view('reports.index', [
            ...$reports->build($user, $period, $department, $departments),
            'period' => $period,
            'department' => $department,
            'departments' => $departments,
        ]);
    }
}
