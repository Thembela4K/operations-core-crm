@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Management Controls</h1>
            <p class="page-subtitle">Outstanding obligations and the day-to-day figures that need a decision.</p>
        </div>
        <span class="rounded-full border border-neutral-200 bg-white px-3 py-1 text-xs font-semibold uppercase tracking-wide text-neutral-600">
            As of {{ $today->format('d M Y') }}
        </span>
    </div>

    {{-- Money owed, by group --}}
    <div class="mt-6 grid gap-4 md:grid-cols-3">
        @foreach($groups as $key => $label)
            <section class="metric-card">
                <span>{{ $label }}</span>
                <strong>E{{ number_format($summary[$key]['total'], 2) }}</strong>
                <dl class="mt-4 space-y-1.5 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-neutral-500">Overdue</dt>
                        <dd class="font-medium {{ $summary[$key]['overdue'] > 0 ? 'text-rose-700' : '' }}">E{{ number_format($summary[$key]['overdue'], 2) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-neutral-500">30+ days late</dt>
                        <dd class="font-medium {{ $summary[$key]['aged'] > 0 ? 'text-rose-700' : '' }}">E{{ number_format($summary[$key]['aged'], 2) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-neutral-500">No due date</dt>
                        <dd class="font-medium">{{ $summary[$key]['undated'] }}</dd>
                    </div>
                </dl>
            </section>
        @endforeach
    </div>

    {{-- Collections and people --}}
    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Collections and People</h2>
            <span>This month</span>
        </div>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <a class="rounded-xl border border-neutral-200 p-4 transition hover:border-[#087aa5]/40 hover:shadow-sm" href="{{ route('invoices.index') }}">
                <span class="label">Payments received</span>
                <strong class="mt-1 block text-xl font-semibold text-neutral-900">E{{ number_format($receivedThisMonth, 2) }}</strong>
                <small class="mt-1 block text-xs text-neutral-500">Invoices settled this month</small>
            </a>
            <a class="rounded-xl border border-neutral-200 p-4 transition hover:border-[#087aa5]/40 hover:shadow-sm" href="{{ route('payroll.index') }}">
                <span class="label">Payroll drafts</span>
                <strong class="mt-1 block text-xl font-semibold text-neutral-900">{{ $draftPayroll }}</strong>
                <small class="mt-1 block text-xs text-neutral-500">Runs through this month</small>
            </a>
            <a class="rounded-xl border border-neutral-200 p-4 transition hover:border-[#087aa5]/40 hover:shadow-sm" href="{{ route('leave.index') }}">
                <span class="label">Leave awaiting review</span>
                <strong class="mt-1 block text-xl font-semibold {{ $pendingLeave > 0 ? 'text-amber-700' : 'text-neutral-900' }}">{{ $pendingLeave }}</strong>
                <small class="mt-1 block text-xs text-neutral-500">Applications to decide</small>
            </a>
            <a class="rounded-xl border border-neutral-200 p-4 transition hover:border-[#087aa5]/40 hover:shadow-sm" href="{{ route('ledger.index') }}">
                <span class="label">Debtors and creditors</span>
                <strong class="mt-1 block text-xl font-semibold text-neutral-900">Open register</strong>
                <small class="mt-1 block text-xs text-neutral-500">Who owes us, who we owe</small>
            </a>
        </div>
    </section>

    {{-- Outstanding items --}}
    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Outstanding Items</h2>
            <span>{{ $rows->count() }} line{{ $rows->count() === 1 ? '' : 's' }}</span>
        </div>
        <p class="mt-2 text-sm text-neutral-600">
            Supplier balances come from the creditors register. Enter a due date from the supplier's payment terms and record confirmed payments separately from proposals.
        </p>

        <form method="GET" action="{{ route('reports.management') }}" class="mt-4 grid gap-3 sm:grid-cols-[minmax(0,200px)_minmax(0,200px)_auto_auto] sm:items-end">
            <label>
                <span class="label">Group</span>
                <select class="input" name="group">
                    <option value="">All groups</option>
                    @foreach($groups as $key => $label)
                        <option value="{{ $key }}" @selected(request('group') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span class="label">Due status</span>
                <select class="input" name="state">
                    <option value="">All statuses</option>
                    @foreach(['Overdue', 'Due today', 'Due soon', 'No due date', 'Upcoming'] as $state)
                        <option @selected(request('state') === $state)>{{ $state }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn-secondary" type="submit">Filter</button>
            <a class="link pb-2" href="{{ route('reports.management') }}">Clear filters</a>
        </form>

        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Party or obligation</th>
                    <th>Group</th>
                    <th>Due date</th>
                    <th>Risk</th>
                    <th class="text-right">Outstanding</th>
                </tr>
            </thead>
            <tbody>
                @if(count($rows) === 0)
                    <tr><td colspan="6"><p class="empty">No outstanding items match these filters.</p></td></tr>
                @else
                    @foreach($rows as $row)
                        @php
                            $state = $row['state'];
                            $badge = $state === 'Overdue' ? 'bg-rose-100 text-rose-800'
                                : ($state === 'Due today' ? 'bg-amber-100 text-amber-800'
                                : ($state === 'Due soon' ? 'bg-sky-100 text-sky-800'
                                : ($state === 'No due date' ? 'bg-neutral-100 text-neutral-600'
                                : 'bg-emerald-100 text-emerald-800')));
                        @endphp
                        <tr>
                            <td><a class="link" href="{{ $row['url'] }}">{{ $row['reference'] }}</a></td>
                            <td>{{ $row['name'] }}</td>
                            <td>{{ $groups[$row['group']] }}</td>
                            <td>{{ $row['due']?->format('d M Y') ?? '—' }}</td>
                            <td>
                                <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $badge }}">{{ $state }}</span>
                                @if($row['days_late'])
                                    <span class="ml-1 text-xs text-neutral-500">{{ $row['days_late'] }} days</span>
                                @endif
                            </td>
                            <td class="text-right font-medium tabular-nums">E{{ number_format($row['balance'], 2) }}</td>
                        </tr>
                    @endforeach
                @endif
            </tbody>
        </table>
    </section>
@endsection
