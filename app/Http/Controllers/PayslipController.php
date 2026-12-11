<?php

namespace App\Http\Controllers;

use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Employee payslips. A payslip is issued the moment an employee asks for it:
 * there is no approval step, and nobody can open anyone else's slip.
 */
class PayslipController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $requests = PayslipRequest::query()
            ->with(['user', 'run', 'decider'])
            ->where('user_id', $user->id)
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

        // No approval step: the slip is issued immediately.
        $slip = PayslipRequest::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'payroll_run_id' => $run->id],
            [
                'status' => PayslipRequest::STATUS_APPROVED,
                'requested_at' => now(),
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decision_note' => 'Issued on request.',
                'employee_note' => $data['employee_note'] ?? null,
            ],
        );

        return redirect()->route('payslips.print', $slip);
    }

    /**
     * The printable slip. The employee sees their own once approved; the
     * approver can print any.
     */
    public function print(Request $request, PayslipRequest $payslip): View
    {
        // A payslip belongs to the employee named on it.
        abort_unless($payslip->user_id === $request->user()->id, 403);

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


}
