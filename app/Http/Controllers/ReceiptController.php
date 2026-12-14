<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Receipts: money actually received against issued invoices. A paid invoice is
 * evidenced by a receipt, not assumed.
 */
class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless(
            $user->canAccessModule('finance')
                || $user->canManageFinance()
                || $user->canAccessModule('finance_docs')
                || $user->isDirector() || $user->isManagingDirector(),
            403,
        );

        $payments = Payment::query()
            ->with(['invoice.client'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('payment_number', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%")
                        ->orWhereHas('invoice', fn ($invoice) => $invoice->where('invoice_number', 'like', "%{$search}%"));
                });
            })
            ->latest('payment_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('receipts.index', [
            'payments' => $payments,
            'canRecord' => $user->canManageFinance(),
        ]);
    }
}
