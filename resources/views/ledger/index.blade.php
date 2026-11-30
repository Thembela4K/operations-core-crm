@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Debtors &amp; Creditors</h1>
            <p class="page-subtitle">Who owes us, who we owe, and what is overdue.</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="panel overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">Debtors</h2>
                <span>E{{ number_format($debtorBalance, 2) }} outstanding</span>
            </div>

            <table class="data-table mt-4">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th class="text-right">Amount</th>
                        <th>Status</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($debtors as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong>
                                <span class="block text-xs text-neutral-500">
                                    {{ $row['reference'] }}
                                    @if($row['due']) | due {{ $row['due']->format('d M Y') }} @endif
                                </span>
                            </td>
                            <td class="text-right">E{{ number_format($row['amount'], 2) }}</td>
                            <td>
                                <span class="{{ $row['status'] === 'Overdue' ? 'font-semibold text-red-700' : '' }}">
                                    {{ $row['status'] }}
                                </span>
                            </td>
                            <td class="text-right"><strong>E{{ number_format($row['balance'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><p class="empty">Nothing outstanding.</p></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>Total</td>
                        <td class="text-right">E{{ number_format($debtorTotal, 2) }}</td>
                        <td></td>
                        <td class="text-right">E{{ number_format($debtorBalance, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <section class="panel overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">Creditors</h2>
                <span>E{{ number_format($creditorBalance, 2) }} to pay</span>
            </div>

            <table class="data-table mt-4">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th class="text-right">Amount</th>
                        <th>Status</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($creditors as $row)
                        <tr>
                            <td>
                                <strong>{{ $row['name'] }}</strong>
                                <span class="block text-xs text-neutral-500">
                                    {{ $row['reference'] }}
                                    @if($row['due']) | {{ $row['due']->format('d M Y') }} @endif
                                </span>
                            </td>
                            <td class="text-right">E{{ number_format($row['amount'], 2) }}</td>
                            <td>
                                <span class="{{ $row['status'] === 'Overdue' ? 'font-semibold text-red-700' : '' }}">
                                    {{ $row['status'] }}
                                </span>
                            </td>
                            <td class="text-right"><strong>E{{ number_format($row['balance'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><p class="empty">Nothing owed.</p></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>Total</td>
                        <td class="text-right">E{{ number_format($creditorTotal, 2) }}</td>
                        <td></td>
                        <td class="text-right">E{{ number_format($creditorBalance, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </section>
    </div>
@endsection
