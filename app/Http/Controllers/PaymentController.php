<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\AccountingService;
use App\Services\AuditLogService;
use App\Services\FinanceCalculatorService;
use App\Services\FinanceNumberService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function store(Request $request, Invoice $invoice, FinanceNumberService $numbers, FinanceCalculatorService $calculator, AuditLogService $audit, AccountingService $accounting): RedirectResponse
    {
        if (! $request->user()->canManageFinance()) {
            abort(403);
        }

        abort_unless($invoice->canRecordPayment(), 403, 'This invoice cannot accept another payment.');

        $data = $request->validate([
            'payment_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'method' => ['required', Rule::in(Payment::METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string'],
        ]);

        $data['recorded_by'] = $request->user()->id;

        DB::transaction(function () use ($request, $invoice, $data, $numbers, $calculator, $audit, $accounting): void {
            $payment = $calculator->recordPayment($invoice, $data, $numbers);
            $accounting->postPayment($payment, $request->user());
            $audit->record('payment_recorded', $payment, "Payment {$payment->payment_number} recorded for invoice {$invoice->invoice_number}.");
        }, 3);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Payment recorded.');
    }
}
