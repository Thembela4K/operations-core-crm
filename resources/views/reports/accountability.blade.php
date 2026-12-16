@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Accountability</h1>
            <p class="page-subtitle">Overdue work and overdue money, by owner and by department.</p>
        </div>
        @if(auth()->user()->canAccessModule('finance'))
            <a class="btn-secondary" href="{{ route('ledger.index') }}">Debtors &amp; Creditors</a>
        @endif
    </div>

    <div class="mt-6 grid gap-4 md:grid-cols-3 xl:grid-cols-5">
        @foreach([
            'Overdue tasks' => $totals['tasks'],
            'Overdue assignments' => $totals['assignments'],
            'Overdue invoices' => $totals['invoices'],
            'Awaiting approval' => $totals['requisitions'],
        ] as $label => $value)
            <div class="rounded border border-neutral-200 px-4 py-3">
                <span class="block text-xs uppercase tracking-wide text-neutral-500">{{ $label }}</span>
                <strong class="text-2xl {{ $value > 0 ? 'text-red-700' : '' }}">{{ $value }}</strong>
            </div>
        @endforeach
        <div class="rounded border border-neutral-200 px-4 py-3">
            <span class="block text-xs uppercase tracking-wide text-neutral-500">Overdue money</span>
            <strong class="text-2xl text-red-700">E{{ number_format($totals['money'], 2) }}</strong>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="panel overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">By Owner</h2>
                <span>{{ $people->count() }} people with overdue items</span>
            </div>
            <table class="data-table mt-4">
                <thead>
                    <tr>
                        <th>Owner</th>
                        <th>Department</th>
                        <th class="text-right">Tasks</th>
                        <th class="text-right">Assignments</th>
                        <th class="text-right">Oldest</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($people as $row)
                        <tr>
                            <td><strong>{{ $row['name'] }}</strong></td>
                            <td>{{ $row['department'] }}</td>
                            <td class="text-right">{{ $row['tasks'] }}</td>
                            <td class="text-right">{{ $row['assignments'] }}</td>
                            <td class="text-right {{ $row['oldest'] > 14 ? 'font-semibold text-red-700' : '' }}">{{ $row['oldest'] }} days</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><p class="empty">Nothing overdue.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <section class="panel overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">By Department</h2>
                <span>Money and approvals</span>
            </div>
            <table class="data-table mt-4">
                <thead>
                    <tr>
                        <th>Department</th>
                        <th class="text-right">Overdue invoices</th>
                        <th class="text-right">Overdue value</th>
                        <th class="text-right">Awaiting approval</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($departments as $row)
                        <tr>
                            <td><strong>{{ $row['name'] }}</strong></td>
                            <td class="text-right">{{ $row['invoices'] }}</td>
                            <td class="text-right">E{{ number_format($row['money'], 2) }}</td>
                            <td class="text-right">{{ $row['requisitions'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4"><p class="empty">No overdue money.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Escalation</h2>
            <span>Age of overdue items</span>
        </div>
        <div class="mt-4 grid gap-3 md:grid-cols-4">
            @foreach($bands as $label => $count)
                <div class="rounded border px-4 py-3 {{ $label === 'Over 30 days' && $count > 0 ? 'border-red-300 bg-red-50' : 'border-neutral-200' }}">
                    <span class="block text-xs uppercase tracking-wide text-neutral-500">{{ $label }}</span>
                    <strong class="text-xl">{{ $count }}</strong>
                </div>
            @endforeach
        </div>
    </section>
@endsection
