<?php

namespace App\Http\Controllers;

use App\Models\PayrollObligation;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollObligationController extends Controller
{
    public function __invoke(Request $request, PayrollRun $payroll, string $kind, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->role === User::ROLE_DIRECTOR, 403);
        abort_unless(isset(PayrollObligation::LABELS[$kind]), 404);

        $data = $request->validate([
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'settled_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'required_with:settlement_reference'],
            'settlement_reference' => ['nullable', 'string', 'max:120', 'required_with:settled_on'],
        ]);
        $values = [
            'due_on' => $data['due_on'] ?? null,
            'settled_on' => $data['settled_on'] ?? null,
            'settlement_reference' => $data['settlement_reference'] ?? null,
        ];

        DB::transaction(function () use ($payroll, $kind, $values, $audit): void {
            $run = PayrollRun::query()->lockForUpdate()->findOrFail($payroll->id);
            abort_unless($run->status === PayrollRun::STATUS_FINALISED && $run->obligationAmounts()[$kind] > 0, 422);
            $obligation = $run->obligations()->firstOrNew(['kind' => $kind]);
            $before = $obligation->only(array_keys($values));
            $obligation->fill($values);

            if ($obligation->isDirty()) {
                $obligation->save();
                $audit->record('payroll_obligation_updated', $obligation, PayrollObligation::LABELS[$kind].' dates or settlement updated', $before, $values);
            }
        });

        return redirect(route('payroll.show', $payroll).'#payroll-obligations')->with('success', 'Payroll obligation updated.');
    }
}
