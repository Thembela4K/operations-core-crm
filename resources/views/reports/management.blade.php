@extends('layouts.app')

@section('content')
    <div class="space-y-5">
        <header>
            <h1 class="page-title">Management Controls</h1>
            <p class="text-sm text-neutral-600">Outstanding obligations as of {{ $today->format('d M Y') }}. Due soon covers the next seven days. Aged balances are at least 30 days overdue.</p>
        </header>
        <div class="grid gap-3 md:grid-cols-3">
            @foreach($groups as $key => $label)
                <section class="panel">
                    <h2 class="section-title">{{ $label }}</h2>
                    <p class="my-2 text-xl font-semibold">E{{ number_format($summary[$key]['total'], 2) }}</p>
                    <dl class="space-y-1 text-sm">
                        <div>Overdue <strong>E{{ number_format($summary[$key]['overdue'], 2) }}</strong></div>
                        <div>At least 30 days overdue <strong>E{{ number_format($summary[$key]['aged'], 2) }}</strong></div>
                        <div>Missing due date <strong>{{ $summary[$key]['undated'] }}</strong></div>
                    </dl>
                </section>
            @endforeach
        </div>
        <section class="panel space-y-2">
            <h2 class="section-title">Collections and people</h2>
            <p class="text-sm">Invoice payments received this month <strong>E{{ number_format($receivedThisMonth, 2) }}</strong></p>
            <p class="text-sm"><a class="link" href="{{ route('payroll.index') }}">Payroll drafts through this month</a> <strong>{{ $draftPayroll }}</strong></p>
            <p class="text-sm"><a class="link" href="{{ route('leave.index') }}">Leave applications awaiting review</a> <strong>{{ $pendingLeave }}</strong></p>
            <p class="text-sm"><a class="link" href="{{ route('users.index') }}">Staff administration</a> · <a class="link" href="{{ route('ledger.index') }}">Debtors and creditors</a></p>
        </section>
        <section class="panel space-y-3">
            <h2 class="section-title">Outstanding items</h2>
            <p class="text-sm text-neutral-600">Supplier balances come from liabilities entered in the creditors register. Enter a due date from the supplier's payment terms and record confirmed payments separately from proposals.</p>
            <form method="GET" class="flex flex-wrap items-end gap-3" action="{{ route('reports.management') }}">
                <label><span class="label">Group</span><select class="input" name="group"><option value="">All groups</option>
                    @foreach($groups as $key => $label)<option value="{{ $key }}" @selected(request('group') === $key)>{{ $label }}</option>@endforeach
                </select></label>
                <label><span class="label">Due status</span><select class="input" name="state"><option value="">All statuses</option>
                    @foreach(['Overdue', 'Due today', 'Due soon', 'No due date', 'Upcoming'] as $state)<option @selected(request('state') === $state)>{{ $state }}</option>@endforeach
                </select></label>
                <button class="btn-secondary" type="submit">Filter</button>
                <a class="link" href="{{ route('reports.management') }}">Clear filters</a>
            </form>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th scope="col">Reference</th><th scope="col">Party or obligation</th><th scope="col">Group</th><th scope="col">Due date</th><th scope="col">Risk</th><th scope="col" class="text-right">Outstanding</th></tr></thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr><td><a class="link" href="{{ $row['url'] }}">{{ $row['reference'] }}</a></td><td>{{ $row['name'] }}</td><td>{{ $groups[$row['group']] }}</td><td>{{ $row['due']?->format('d M Y') ?? '—' }}</td><td>{{ $row['state'] }}@if($row['days_late']) · {{ $row['days_late'] }} days @endif</td><td class="text-right tabular-nums">E{{ number_format($row['balance'], 2) }}</td></tr>
                        @empty
                            <tr><td colspan="6">No outstanding items match these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
