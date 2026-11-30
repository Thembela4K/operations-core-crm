@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Debtors &amp; Creditors</h1>
            <p class="page-subtitle">Who owes us, who we owe, and what is overdue.</p>
        </div>
    </div>

    @php($statuses = \App\Models\LedgerEntry::STATUSES)

    <form class="panel mt-6 flex flex-wrap items-end gap-3" method="GET">
        <label class="w-44">
            <span class="label">From</span>
            <input class="input" type="date" name="from" value="{{ optional($from)->format('Y-m-d') }}">
        </label>
        <label class="w-44">
            <span class="label">To</span>
            <input class="input" type="date" name="to" value="{{ optional($to)->format('Y-m-d') }}">
        </label>
        <button class="btn-secondary" type="submit">Filter</button>
        @if($from || $to)
            <a class="btn-secondary" href="{{ route('ledger.index') }}">Clear</a>
        @endif
        <a class="btn-primary ml-auto" href="{{ route('ledger.print', array_filter(['from' => optional($from)->format('Y-m-d'), 'to' => optional($to)->format('Y-m-d')])) }}" target="_blank" rel="noopener">
            Print
        </a>
    </form>

    <div class="mt-6 space-y-6">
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
                        @if($canEdit)<th class="w-16"></th>@endif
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
                                    @if($row['entry']) | <em>recorded by hand</em> @endif
                                </span>
                            </td>
                            <td class="text-right">E{{ number_format($row['amount'], 2) }}</td>
                            <td>
                                <span class="{{ $row['status'] === 'Overdue' ? 'font-semibold text-red-700' : '' }}">{{ $row['status'] }}</span>
                            </td>
                            <td class="text-right"><strong>E{{ number_format($row['balance'], 2) }}</strong></td>
                            @if($canEdit)
                                <td class="text-right">
                                    @if($row['entry'])
                                        <form method="POST" action="{{ route('ledger.entries.destroy', $row['entry']) }}" onsubmit="return confirm('Remove this entry?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link" type="submit">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 5 : 4 }}"><p class="empty">Nothing outstanding.</p></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>Total</td>
                        <td class="text-right">E{{ number_format($debtorTotal, 2) }}</td>
                        <td></td>
                        <td class="text-right">E{{ number_format($debtorBalance, 2) }}</td>
                        @if($canEdit)<td></td>@endif
                    </tr>
                </tfoot>
            </table>

            @if($canEdit)
                <form class="mt-4 border-t border-neutral-200 pt-4" method="POST" action="{{ route('ledger.entries.store') }}">
                    @csrf
                    <input type="hidden" name="type" value="debtor">
                    <p class="text-xs uppercase tracking-wide text-neutral-500">Add a debtor</p>
                    <div class="mt-2 grid gap-2 md:grid-cols-3">
                        <input class="input" name="name" placeholder="Name" required>
                        <input class="input" name="reference" placeholder="Reference">
                        <input class="input" type="number" step="0.01" min="0" name="amount" placeholder="Amount" required>
                        <input class="input" type="number" step="0.01" min="0" name="balance" placeholder="Balance" required>
                        <select class="input" name="status">
                            @foreach($statuses as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        <input class="input" type="date" name="due_date">
                    </div>
                    <div class="mt-2 flex justify-end">
                        <button class="btn-secondary" type="submit">Add Debtor</button>
                    </div>
                </form>
            @endif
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
                        @if($canEdit)<th class="w-16"></th>@endif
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
                                    @if($row['entry']) | <em>recorded by hand</em> @endif
                                </span>
                            </td>
                            <td class="text-right">E{{ number_format($row['amount'], 2) }}</td>
                            <td>
                                <span class="{{ $row['status'] === 'Overdue' ? 'font-semibold text-red-700' : '' }}">{{ $row['status'] }}</span>
                            </td>
                            <td class="text-right"><strong>E{{ number_format($row['balance'], 2) }}</strong></td>
                            @if($canEdit)
                                <td class="text-right">
                                    @if($row['entry'])
                                        <form method="POST" action="{{ route('ledger.entries.destroy', $row['entry']) }}" onsubmit="return confirm('Remove this entry?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="link" type="submit">Remove</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canEdit ? 5 : 4 }}"><p class="empty">Nothing owed.</p></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>Total</td>
                        <td class="text-right">E{{ number_format($creditorTotal, 2) }}</td>
                        <td></td>
                        <td class="text-right">E{{ number_format($creditorBalance, 2) }}</td>
                        @if($canEdit)<td></td>@endif
                    </tr>
                </tfoot>
            </table>

            @if($canEdit)
                <form class="mt-4 border-t border-neutral-200 pt-4" method="POST" action="{{ route('ledger.entries.store') }}">
                    @csrf
                    <input type="hidden" name="type" value="creditor">
                    <p class="text-xs uppercase tracking-wide text-neutral-500">Add a creditor</p>
                    <div class="mt-2 grid gap-2 md:grid-cols-3">
                        <input class="input" name="name" placeholder="Name" required>
                        <input class="input" name="reference" placeholder="Reference">
                        <input class="input" type="number" step="0.01" min="0" name="amount" placeholder="Amount" required>
                        <input class="input" type="number" step="0.01" min="0" name="balance" placeholder="Balance" required>
                        <select class="input" name="status">
                            @foreach($statuses as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        <input class="input" type="date" name="due_date">
                    </div>
                    <div class="mt-2 flex justify-end">
                        <button class="btn-secondary" type="submit">Add Creditor</button>
                    </div>
                </form>
            @endif
        </section>
    </div>

    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Notes</h2>
            <span>Position commentary</span>
        </div>

        @if($canEdit)
            <form class="mt-4" method="POST" action="{{ route('ledger.notes') }}">
                @csrf
                <textarea class="input min-h-28" name="notes" placeholder="Anything worth recording about the debtors and creditors position">{{ $notes }}</textarea>
                <div class="mt-3 flex justify-end">
                    <button class="btn-primary" type="submit">Save Notes</button>
                </div>
            </form>
        @else
            <p class="mt-4 text-sm whitespace-pre-line">{{ $notes ?: 'No notes recorded.' }}</p>
        @endif
    </section>
@endsection
