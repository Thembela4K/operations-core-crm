<?php

namespace App\Http\Controllers;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Employee payslips: an employee requests one for a payroll month, the business
 * approves it, and the approved slip can be printed.
 */
class PayslipController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $approver = $this->canApprove($user);

        $requests = PayslipRequest::query()
            ->with(['user', 'run', 'decider'])
            ->when(! $approver, fn ($query) => $query->where('user_id', $user->id))
            // A slip only makes sense when the run has a line for that person.
            ->whereExists(fn ($query) => $query->selectRaw('1')
                ->from('payroll_lines')
                ->whereColumn('payroll_lines.payroll_run_id', 'payslip_requests.payroll_run_id')
                ->whereColumn('payroll_lines.user_id', 'payslip_requests.user_id'))
            ->latest('requested_at')
            ->get();

        // Payroll months the employee actually appears in.
        $available = PayrollRun::query()
            ->whereIn('status', [PayrollRun::STATUS_FINALISED])
            ->whereHas('lines', fn ($query) => $query->where('user_id', $user->id))
            ->latest('period_month')
            ->get()
            ->reject(fn (PayrollRun $run): bool => $requests->contains(fn (PayslipRequest $req): bool => $req->payroll_run_id === $run->id && $req->status !== PayslipRequest::STATUS_REJECTED));

        return view('payslips.index', [
            'requests' => $requests,
            'available' => $available,
            'approver' => $approver,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'payroll_run_id' => ['required', 'exists:payroll_runs,id'],
            'employee_note' => ['nullable', 'string', 'max:255'],
        ]);

        $run = PayrollRun::query()->findOrFail($data['payroll_run_id']);

        $hasLine = PayrollLine::query()
            ->where('payroll_run_id', $run->id)
            ->where('user_id', $request->user()->id)
            ->exists();

        if (! $hasLine || $run->status !== PayrollRun::STATUS_FINALISED) {
            return back()->with('warning', 'You can only request a payslip for a finalised payroll month you appear in.');
        }

        PayslipRequest::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'payroll_run_id' => $run->id],
            [
                'status' => PayslipRequest::STATUS_REQUESTED,
                'requested_at' => now(),
                'decided_by' => null,
                'decided_at' => null,
                'decision_note' => null,
                'employee_note' => $data['employee_note'] ?? null,
            ],
        );

        return back()->with('success', 'Payslip requested. The business will review it.');
    }

    public function approve(Request $request, PayslipRequest $payslip, AuditLogService $audit): RedirectResponse
    {
        abort_unless($this->canApprove($request->user()), 403);

        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);

        $payslip->update([
            'status' => PayslipRequest::STATUS_APPROVED,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        $audit->record('payslip_approved', $payslip, 'Payslip approved for '.$payslip->user?->name.'.');

        return back()->with('success', 'Payslip approved.');
    }

    public function reject(Request $request, PayslipRequest $payslip, AuditLogService $audit): RedirectResponse
    {
        abort_unless($this->canApprove($request->user()), 403);

        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);

        $payslip->update([
            'status' => PayslipRequest::STATUS_REJECTED,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        $audit->record('payslip_rejected', $payslip, 'Payslip declined for '.$payslip->user?->name.'.');

        return back()->with('success', 'Payslip declined.');
    }

    /**
     * The printable slip. The employee sees their own once approved; the
     * approver can print any.
     */
    public function print(Request $request, PayslipRequest $payslip): View
    {
        $user = $request->user();
        $owns = $payslip->user_id === $user->id;

        abort_unless($owns || $this->canApprove($user), 403);
        abort_unless($payslip->isApproved(), 403, 'This payslip has not been approved yet.');

        $line = PayrollLine::query()
            ->where('payroll_run_id', $payslip->payroll_run_id)
            ->where('user_id', $payslip->user_id)
            ->first();

        // A payslip must be backed by a payroll line; never render an empty slip.
        abort_if($line === null, 404, 'This payslip has no payroll data.');

        return view('payslips.print', [
            'payslip' => $payslip->load(['user.department', 'run', 'decider']),
            'line' => $line,
        ]);
    }


    /**
     * Approve every payslip still waiting for a decision on a payroll run.
     */
    public function approveAll(Request $request): RedirectResponse
    {
        abort_unless($this->canApprove($request->user()), 403);

        $data = $request->validate(['payroll_run_id' => ['required', 'exists:payroll_runs,id']]);

        $updated = PayslipRequest::query()
            ->where('payroll_run_id', $data['payroll_run_id'])
            ->where('status', PayslipRequest::STATUS_REQUESTED)
            ->update([
                'status' => PayslipRequest::STATUS_APPROVED,
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_note' => 'Approved in bulk.',
            ]);

        return back()->with('success', $updated.' payslip(s) approved.');
    }

    private function canApprove(User $user): bool
    {
        return $user->isBusinessAdmin() || $user->hasRole(User::ROLE_DIRECTOR);
    }
}
