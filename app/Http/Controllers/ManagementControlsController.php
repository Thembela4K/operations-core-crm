<?php

namespace App\Http\Controllers;

use App\Models\DeductionRule;
use App\Models\Department;
use App\Models\Document;
use App\Models\Forwarding;
use App\Models\PublicHoliday;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One screen for the rules that govern the system: who may do what, who
 * approves, and the rates that drive payroll.
 */
class ManagementControlsController extends Controller
{
    public function index(Request $request, PayrollService $payroll): View
    {
        // Hidden on request: the page stays in the codebase but is not reachable.
        // Remove this line and restore the Admin tab to bring it back.
        abort(404);

        if (! $request->user()->canAccessModule('admin')) {
            abort(403);
        }

        $roles = [
            User::ROLE_BUSINESS_ADMIN,
            User::ROLE_DIRECTOR,
            User::ROLE_MANAGING_DIRECTOR,
            User::ROLE_RECEPTION,
            User::ROLE_DEPARTMENT_USER,
        ];

        $counts = User::query()
            ->selectRaw('role, COUNT(*) as total')
            ->where('is_active', true)
            ->groupBy('role')
            ->pluck('total', 'role');

        $modules = collect(User::MODULE_ACCESS)
            ->map(fn (array $allowed, string $module): array => [
                'module' => $module,
                'roles' => $roles,
                'allowed' => $allowed,
            ]);

        $capabilities = [
            'Approve requisitions' => fn (User $u) => $u->canApproveRequisitions(),
            'Release requisition funds' => fn (User $u) => $u->canReleaseRequisitionFunds(),
            'Approve leave' => fn (User $u) => $u->canApproveLeave(),
            'Approve finance' => fn (User $u) => $u->canApproveFinance(),
            'Manage payroll' => fn (User $u) => $u->canManagePayroll(),
            'Manage finance' => fn (User $u) => $u->canManageFinance(),
            'Manage clients' => fn (User $u) => $u->canManageClients(),
            'Upload company documents' => fn (User $u) => $u->canUploadDocuments(),
            'View supplier register' => fn (User $u) => $u->canViewSuppliers(),
            'Add or delete users' => fn (User $u) => $u->canManageUsers(),
            'Edit user accounts' => fn (User $u) => $u->isBusinessAdmin() || $u->hasRole(User::ROLE_RECEPTION),
        ];

        $matrix = [];
        foreach ($capabilities as $label => $test) {
            $matrix[$label] = collect($roles)->mapWithKeys(function (string $role) use ($test): array {
                $probe = new User(['role' => $role, 'is_active' => true]);

                return [$role => $test($probe)];
            })->all();
        }

        return view('management.controls', [
            'roles' => $roles,
            'counts' => $counts,
            'modules' => $modules,
            'matrix' => $matrix,
            'departments' => Department::query()->orderBy('name')->get(),
            'staff' => User::query()->where('is_active', true)->count(),
            'holidays' => PublicHoliday::query()->where('is_active', true)
                ->whereDate('holiday_date', '>=', now()->toDateString())
                ->orderBy('holiday_date')->limit(3)->get(),
            'documents' => Document::query()->count(),
            'deductions' => DeductionRule::query()->where('is_active', true)->get(),
            'forwards' => Forwarding::query()->latest('forwarded_at')->limit(5)->get(),
            'bands' => $payroll->bands(),
            'rebate' => $payroll->rebate(),
            'enpfRate' => $payroll->enpfRate(),
            'enpfCap' => $payroll->enpfEarningsCap(),
        ]);
    }
}
