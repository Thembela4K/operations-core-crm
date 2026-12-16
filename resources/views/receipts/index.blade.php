@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Receipts</h1>
            <p class="page-subtitle">Money received against issued invoices. A paid invoice is evidenced by a receipt here.</p>
        </div>
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-[1fr_auto]" method="GET">
        <input class="input" name="search" value="{{ request('search') }}" placeholder="Search receipt, reference or invoice number">
        <button class="btn-secondary" type="submit">Search</button>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Receipts</h2>
            <span>{{ $payments->total() }} receipt{{ $payments->total() === 1 ? '' : 's' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Receipt</th><th>Date</th><th>Invoice</th><th>Client</th><th>Method</th>
                    <th class="text-right">Amount</th><th class="text-right">Download</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr>
                        <td>{{ $payment->payment_number }}</td>
                        <td>{{ $payment->payment_date?->format('d M Y') }}</td>
                        <td>
                            @if($payment->invoice?->canBeViewedBy(auth()->user()))
                                <a class="link" href="{{ route('invoices.show', $payment->invoice) }}">{{ $payment->invoice->invoice_number }}</a>
                            @else
                                {{ $payment->invoice?->invoice_number ?? '-' }}
                            @endif
                        </td>
                        <td>{{ $payment->invoice?->client?->name ?? '—' }}</td>
                        <td>{{ $payment->method ?: '—' }}</td>
                        <td class="text-right tabular-nums">E{{ number_format((float) $payment->amount, 2) }}</td>
                        <td class="text-right">
                            @if(auth()->user()->canViewReports() || auth()->user()->canManageFinance())
                                <a class="link" target="_blank" rel="noopener" href="{{ route('payments.pdf', $payment) }}">Download receipt</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><p class="empty">No receipts recorded yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $payments->links() }}</div>
    </section>
@endsection
