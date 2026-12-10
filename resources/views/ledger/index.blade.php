@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Debtors &amp; Creditors</h1>
            <p class="page-subtitle">Track amounts to collect from customers and amounts to pay suppliers or other payees.</p>
            <p class="mt-1 text-sm font-semibold text-neutral-700">Showing: {{ $periodLabel }}</p>
        </div>
        <a class="btn-secondary" href="{{ route('ledger.print', array_filter(['from' => $from?->format('Y-m-d'), 'to' => $to?->format('Y-m-d')])) }}" target="_blank" rel="noopener">Print full ledger</a>
    </div>

    <form class="panel mt-6 flex flex-wrap items-end gap-3" method="GET">
        <label class="w-52">
            <span class="label">Month</span>
            <select class="input" name="month">
                <option value="">Any month / custom dates</option>
                @foreach(range(1, 12) as $m)
                    @php
                        $value = now()->year.'-'.str_pad((string) $m, 2, '0', STR_PAD_LEFT);
                    @endphp
                    <option value="{{ $value }}" @selected($selectedMonth === $value)>{{ now()->startOfYear()->addMonths($m - 1)->format('F Y') }}</option>
                @endforeach
            </select>
        </label>
        <label class="w-40">
            <span class="label">Custom from</span>
            <input class="input" type="date" name="from" value="{{ $selectedMonth ? '' : $from?->format('Y-m-d') }}">
        </label>
        <label class="w-40">
            <span class="label">Custom to</span>
            <input class="input" type="date" name="to" value="{{ $selectedMonth ? '' : $to?->format('Y-m-d') }}">
        </label>
        <button class="btn-secondary" type="submit">Apply filters</button>
        @if($from || $to)
            <a class="btn-secondary" href="{{ route('ledger.index') }}">Clear filters</a>
        @endif
        <p class="w-full text-sm text-neutral-600">Choose a month or use a custom date range. Invoices follow their due date and manual entries follow the date recorded.</p>
    </form>

    @if($selectedMonth)
        <section class="panel mt-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="section-title">Monthly pack: {{ $periodLabel }}</h2>
                <p class="page-subtitle">One PDF with both Debtors and Creditors for this month.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a class="btn-secondary" href="{{ route('ledger.month.pdf', $selectedMonth) }}">Download monthly PDF</a>
                @if($canEdit)
                    <form method="POST" action="{{ route('ledger.month.forward', $selectedMonth) }}">
                        @csrf
                        <button class="btn-primary" type="submit">Forward monthly pack to Managing Director</button>
                    </form>
                @endif
            </div>
        </section>
    @elseif($canEdit)
        <p class="mt-4 text-sm text-neutral-600">Select and apply a month above to forward Debtors &amp; Creditors together.</p>
    @endif

    @foreach([
        ['title' => 'Debtors', 'subtitle' => 'People and organisations that owe us.', 'party' => 'Customer / payer', 'rows' => $debtors, 'total' => $debtorTotal, 'balance' => $debtorBalance, 'type' => 'debtor', 'balance_label' => 'Still to collect', 'empty' => 'No debtor entries for these filters.'],
        ['title' => 'Creditors', 'subtitle' => 'Suppliers and other people we owe.', 'party' => 'Supplier / payee', 'rows' => $creditors, 'total' => $creditorTotal, 'balance' => $creditorBalance, 'type' => 'creditor', 'balance_label' => 'Remaining balance', 'empty' => 'No creditor entries for these filters.'],
    ] as $section)
        <section class="panel mt-6">
            <div class="panel-heading">
                <div>
                    <h2 class="section-title">{{ $section['title'] }}</h2>
                    <p class="page-subtitle">{{ $section['subtitle'] }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs text-neutral-600">{{ $section['balance_label'] }}</p>
                    <strong class="text-lg tabular-nums">E{{ number_format($section['balance'], 2) }}</strong>
                </div>
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $section['party'] }} / source</th>
                            <th scope="col">Date</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Original amount</th>
                            <th scope="col" class="text-right">{{ $section['balance_label'] }}</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($section['rows'] as $row)
                            @php
                                $rowRoute = ['kind' => $row['kind'], 'record' => $row['source_id']];
                                $date = $row['display_date'] ?? $row['due'];
                                $caption = $row['reference'] ?: $row['name'];
                            @endphp
                            <tr @if($row['entry']) id="ledger-entry-{{ $row['entry']->id }}" @endif>
                                <td>
                                    <strong>{{ $row['name'] }}</strong>
                                    <span class="block text-xs text-neutral-600">{{ $row['source_label'] }}{{ $row['reference'] ? ' · '.$row['reference'] : '' }}</span>
                                </td>
                                <td>
                                    @if($date)
                                        <time datetime="{{ $date->format('Y-m-d') }}">{{ $date->format('d M Y') }}</time>
                                        <span class="block text-xs text-neutral-600">{{ $row['date_label'] }}</span>
                                    @else
                                        <span class="text-neutral-600">Not set</span>
                                    @endif
                                </td>
                                <td>
                                    <span @class(['font-semibold', 'text-rose-700' => $row['status'] === 'Overdue'])>{{ $row['status'] }}</span>
                                    @if(isset($row['source_status']) && $row['source_status'] !== $row['status'])
                                        <span class="block text-xs text-neutral-600">{{ $row['source_label'] }}: {{ $row['source_status'] }}</span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">E{{ number_format($row['amount'], 2) }}</td>
                                <td class="text-right tabular-nums">
                                    <strong>E{{ number_format($row['balance'], 2) }}</strong>
                                    @if($row['entry']?->confirmed_paid !== null)
                                        <span class="block text-xs text-neutral-600">Confirmed paid E{{ number_format((float) $row['entry']->confirmed_paid, 2) }}</span>
                                    @endif
                                    @if(($row['proposed'] ?? 0) > 0)
                                        <span class="block text-xs text-neutral-600">Proposed: E{{ number_format((float) $row['proposed'], 2) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <a class="btn-secondary" href="{{ route('finance-records.pdf', $rowRoute) }}" target="_blank" rel="noopener" aria-label="PDF for {{ $caption }}">PDF</a>

                                    </div>
                                    @if($canEdit && $row['entry'])
                                        <details class="mt-2">
                                            <summary class="cursor-pointer text-sm font-semibold">Manage manual entry</summary>
                                            <form method="POST" action="{{ route('ledger.entries.update', $row['entry']) }}" class="mt-2 grid gap-2 text-sm">
                                                @csrf
                                                @method('PUT')
                                                <label><span class="label">Original amount (E)</span><input class="input" type="number" step="0.01" min="0" name="amount" value="{{ $row['entry']->amount }}" required></label>
                                                @if($section['type'] === 'creditor')
                                                    <label><span class="label">Proposed payment (E)</span><input class="input" type="number" step="0.01" min="0" name="proposed" value="{{ $row['entry']->proposed ?? 0 }}"></label>
                                                @endif
                                                <label><span class="label">Total confirmed payments (E)</span><input class="input" type="number" step="0.01" min="0" name="confirmed_paid" value="{{ $row['entry']->confirmed_paid ?? ($section['type'] === 'debtor' ? max(0, (float) $row['entry']->amount - (float) $row['entry']->balance) : '') }}"></label>
                                                <label><span class="label">Due date</span><input class="input" type="date" name="due_date" value="{{ $row['entry']->due_date?->toDateString() }}"></label>
                                                <label><span class="label">Disposition</span><select class="input" name="status">
                                                    <option value="Outstanding">Track balance</option>
                                                    <option value="Written off" @selected($row['entry']->status === 'Written off')>Written off</option>
                                                </select></label>
                                                <label><span class="label">Notes</span><textarea class="input" name="notes" maxlength="1000">{{ $row['entry']->notes }}</textarea></label>
                                                <button class="btn-secondary" type="submit">Save entry</button>
                                            </form>
                                            <form class="mt-2" method="POST" action="{{ route('ledger.entries.destroy', $row['entry']) }}" onsubmit="return confirm('Remove this manual ledger entry?')">
                                                @csrf
                                                @method('DELETE')
                                                <button class="text-sm font-semibold text-rose-700" type="submit">Remove manual entry</button>
                                            </form>
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><p class="empty">{{ $section['empty'] }}</p></td></tr>
                        @endforelse
                    </tbody>
                    @if($section['rows']->isNotEmpty())
                        <tfoot>
                            <tr class="font-semibold">
                                <td colspan="3">Total shown</td>
                                <td class="text-right tabular-nums">E{{ number_format($section['total'], 2) }}</td>
                                <td class="text-right tabular-nums">E{{ number_format($section['balance'], 2) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            @if($canEdit)
                <details class="mt-4 border-t border-neutral-200 pt-4" @if($errors->any() && old('type') === $section['type']) open @endif>
                    <summary class="cursor-pointer font-semibold">Add manual {{ $section['type'] }}</summary>
                    <form class="mt-3" method="POST" action="{{ route('ledger.entries.store') }}">
                        @csrf
                        <input type="hidden" name="type" value="{{ $section['type'] }}">
                        @php
                            $isRetry = old('type') === $section['type'];
                        @endphp
                        <p class="mb-2 text-sm text-neutral-600">Record a verified liability or receivable once. Use the payment terms for the due date and check the supplier invoice or payment evidence before recording a balance.</p>
                        <div class="grid gap-3 md:grid-cols-4">
                            <label><span class="label">{{ $section['party'] }}</span><input class="input" name="name" value="{{ $isRetry ? old('name') : '' }}" maxlength="160" required></label>
                            <label><span class="label">Reference (optional)</span><input class="input" name="reference" value="{{ $isRetry ? old('reference') : '' }}" maxlength="80"></label>
                            <label><span class="label">Original amount (E)</span><input class="input" type="number" step="0.01" min="0" name="amount" value="{{ $isRetry ? old('amount') : '' }}" required></label>
                            <label><span class="label">Due date (optional)</span><input class="input" type="date" name="due_date" value="{{ $isRetry ? old('due_date') : '' }}"></label>
                            @if($section['type'] === 'creditor')
                                <label><span class="label">Proposed payment (E)</span><input class="input" type="number" step="0.01" min="0" name="proposed" value="{{ $isRetry ? old('proposed', 0) : 0 }}" required></label>
                            @endif
                            <label><span class="label">Total confirmed payments (E)</span><input class="input" type="number" step="0.01" min="0" name="confirmed_paid" value="{{ $isRetry ? old('confirmed_paid') : '' }}"></label>
                        </div>
                        <div class="mt-3 flex justify-end">
                            <button class="btn-secondary" type="submit">Save {{ $section['type'] }}</button>
                        </div>
                    </form>
                </details>
            @endif
        </section>
    @endforeach

    @if($sourceDocuments->isNotEmpty())
        @php
            $months = $sourceDocuments->groupBy('label')->sortKeys();
            $documentTotal = $sourceDocuments->sum('amount');
        @endphp
        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Purchase and expense documents</h2>
                <span>{{ $months->count() }} month{{ $months->count() === 1 ? '' : 's' }} · E{{ number_format($documentTotal, 2) }}</span>
            </div>
            <p class="mt-2 text-sm text-neutral-600">
                Grouped by month for {{ $periodLabel }}. Open the expenses statement for the whole period instead of individual PDFs.
            </p>
            <p class="mt-3">
                <a class="btn-secondary" href="{{ route('ledger.expenses-statement', array_filter(['from' => $from?->toDateString(), 'to' => $to?->toDateString()])) }}" target="_blank" rel="noopener">
                    Open expenses statement (PDF)
                </a>
            </p>

            <div class="mt-4 space-y-2">
                @foreach($months as $month => $documents)
                    <details class="rounded-lg border border-neutral-200 p-3" @if($loop->first) open @endif>
                        <summary class="cursor-pointer">
                            <strong>{{ $month }}</strong>
                            <span class="text-sm text-neutral-500">— {{ $documents->count() }} document{{ $documents->count() === 1 ? '' : 's' }} · E{{ number_format($documents->sum('amount'), 2) }}</span>
                        </summary>
                        <ul class="mt-2 space-y-1 text-sm">
                            @foreach($documents as $source)
                                <li class="flex justify-between gap-3">
                                    <a class="link" href="{{ route('finance-records.pdf', ['kind' => $source['kind'], 'record' => $source['id']]) }}" target="_blank" rel="noopener">
                                        {{ ucfirst($source['kind']) }} {{ $source['reference'] }}@if($source['party']) — {{ $source['party'] }}@endif
                                    </a>
                                    <span class="text-neutral-500">E{{ number_format($source['amount'], 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Ledger notes</h2>
            <span>Shared notes, not tied to a date filter</span>
        </div>

        @if($canEdit)
            <form class="mt-4" method="POST" action="{{ route('ledger.notes') }}">
                @csrf
                <label><span class="label">Notes</span><textarea class="input min-h-28" name="notes" maxlength="5000" placeholder="General notes about amounts to collect or pay">{{ $notes }}</textarea></label>
                <div class="mt-3 flex justify-end">
                    <button class="btn-primary" type="submit">Save notes</button>
                </div>
            </form>
        @else
            <p class="mt-4 whitespace-pre-line text-sm">{{ $notes ?: 'No notes recorded.' }}</p>
        @endif
    </section>
@endsection
