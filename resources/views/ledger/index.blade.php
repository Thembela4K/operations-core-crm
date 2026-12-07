@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Debtors &amp; Creditors</h1>
            <p class="page-subtitle">Who owes us, who we owe, and what is overdue.</p>
            <p class="mt-1 text-sm font-semibold text-[#087fa9]">Period: {{ $periodLabel }}</p>
        </div>
        <form method="POST" action="{{ route('forwardings.store') }}" class="flex items-end gap-2">
            @csrf
            <input type="hidden" name="kind" value="ledger">
            <input type="hidden" name="period" value="{{ $periodLabel }}">
            <input type="hidden" name="label" value="Debtors &amp; Creditors — {{ $periodLabel }}">
            <button class="btn-secondary" type="submit">Forward to Managing Director</button>
        </form>
    </div>

    @php($statuses = \App\Models\LedgerEntry::STATUSES)

    <form class="panel mt-6 flex flex-wrap items-end gap-3" method="GET">
        <label class="w-52">
            <span class="label">Month</span>
            <select class="input" name="month" onchange="this.form.submit()">
                <option value="">Custom range</option>
                @foreach(range(1, 12) as $m)
                    @php($value = now()->year.'-'.str_pad((string) $m, 2, '0', STR_PAD_LEFT))
                    <option value="{{ $value }}" @selected($selectedMonth === $value)>{{ now()->setMonth($m)->format('F') }} {{ now()->year }}</option>
                @endforeach
            </select>
        </label>
        <label class="w-40">
            <span class="label">From</span>
            <input class="input" type="date" name="from" value="{{ optional($from)->format('Y-m-d') }}">
        </label>
        <label class="w-40">
            <span class="label">To</span>
            <input class="input" type="date" name="to" value="{{ optional($to)->format('Y-m-d') }}">
        </label>
        <button class="btn-secondary" type="submit">Filter</button>
        @if($from || $to)
            <a class="btn-secondary" href="{{ route('ledger.index') }}">Clear</a>
        @endif
        <a class="btn-primary ml-auto" href="{{ route('ledger.print', array_filter(['from' => optional($from)->format('Y-m-d'), 'to' => optional($to)->format('Y-m-d')])) }}" target="_blank" rel="noopener">Print</a>
    </form>

    @foreach([
        ['title' => 'Debtors', 'rows' => $debtors, 'total' => $debtorTotal, 'balance' => $debtorBalance, 'type' => 'debtor', 'empty' => 'Nothing outstanding.'],
        ['title' => 'Creditors', 'rows' => $creditors, 'total' => $creditorTotal, 'balance' => $creditorBalance, 'type' => 'creditor', 'empty' => 'Nothing owed.'],
    ] as $section)
        <section class="panel mt-6 overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">{{ $section['title'] }}</h2>
                <span>E{{ number_format($section['balance'], 2) }} {{ $section['type'] === 'debtor' ? 'outstanding' : 'to pay' }}</span>
            </div>

            <table class="data-table mt-4">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th class="text-right w-40">Amount</th>
                        <th class="w-40">{{ $section["type"] === "creditor" ? "Proposed" : "Status" }}</th>
                        <th class="text-right w-40">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($section['rows'] as $row)
                        <tr>
                            <td>
                                {{ $row['name'] }}
                                @if($canEdit && $row['entry'])
                                    <form class="inline" method="POST" action="{{ route('ledger.entries.destroy', $row['entry']) }}" onsubmit="return confirm('Remove this entry?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="ml-2 text-xs text-neutral-500 hover:text-red-700" type="submit">remove</button>
                                    </form>
                                @endif
                            </td>
                            <td class="text-right">E{{ number_format($row['amount'], 2) }}</td>
                            <td class="{{ $row['status'] === 'Overdue' ? 'font-semibold text-red-700' : '' }}">{{ $row['status'] }}</td>
                            <td class="text-right"><strong>E{{ number_format($row['balance'], 2) }}</strong></td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><p class="empty">{{ $section['empty'] }}</p></td></tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="font-semibold">
                        <td>Total</td>
                        <td class="text-right">E{{ number_format($section['total'], 2) }}</td>
                        <td></td>
                        <td class="text-right">E{{ number_format($section['balance'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>

            @if($canEdit)
                <form class="mt-4 border-t border-neutral-200 pt-4" method="POST" action="{{ route('ledger.entries.store') }}">
                    @csrf
                    <input type="hidden" name="type" value="{{ $section['type'] }}">
                    <p class="text-xs uppercase tracking-wide text-neutral-500">Add a {{ $section['type'] }}</p>
                    <div class="mt-2 grid gap-2 md:grid-cols-4">
                        <input class="input" name="name" placeholder="Name" required>
                        <input class="input" type="number" step="0.01" min="0" name="amount" placeholder="Amount" required>
                        @if($section['type'] === 'creditor')
                            <input class="input" type="number" step="0.01" min="0" name="proposed" placeholder="Proposed to pay" required>
                        @else
                        <select class="input" name="status">
                            @foreach($statuses as $status)
                                <option value="{{ $status }}">{{ $status }}</option>
                            @endforeach
                        </select>
                        @if($section['type'] === 'debtor')
                            <input class="input" type="number" step="0.01" min="0" name="balance" placeholder="Balance" required>
                        @endif
                        @endif
                    </div>
                    <div class="mt-2 flex justify-end">
                        <button class="btn-secondary" type="submit">Add {{ ucfirst($section['type']) }}</button>
                    </div>
                </form>
            @endif
        </section>
    @endforeach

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
