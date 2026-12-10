@extends('layouts.app')

@section('content')
    <div class="analytics-page">
        <header class="analytics-head">
            <div>
                <h1 class="page-title">Finance</h1>
                <p class="page-subtitle">What came in, what was recorded as spending, and what is still owed.</p>
            </div>
            @include('analytics.partials.filters')
        </header>

        <div class="analytics-kpis">
            @include('analytics.partials.kpi', ['label' => 'Revenue', 'value' => 'E'.number_format($data['totals']['collected'], 2), 'note' => $data['range'], 'tone' => 'blue'])
            @include('analytics.partials.kpi', ['label' => 'Recorded expenses', 'value' => 'E'.number_format($data['totals']['spent'], 2), 'note' => 'Expense date · includes VAT', 'tone' => 'orange'])
            @include('analytics.partials.kpi', ['label' => 'Difference', 'value' => 'E'.number_format($data['totals']['difference'], 2), 'note' => 'Collected minus recorded spending', 'tone' => 'cyan'])
            @include('analytics.partials.kpi', ['label' => 'Issued billing', 'value' => 'E'.number_format($data['totals']['billed'], 2), 'note' => 'Invoice issue date · includes VAT', 'tone' => 'green'])
        </div>

        <div class="analytics-grid">
            <section class="panel analytics-panel analytics-panel--hero">
                <div class="panel-heading">
                    <h2 class="section-title">{{ auth()->user()->canManageLedger() ? 'Debtors, creditors and expenses' : 'Revenue vs expenses' }}</h2>
                    <span title="{{ $data['range'] }} · previous {{ $data['previousRange'] }}">{{ $data['range'] }}</span>
                </div>
                @if($data['chartMonthly'])
                    @php
                        $labels = collect($data['monthly'])->pluck('label')->all();
                        $series = [
                            ['label' => 'Debtors', 'color' => 'blue', 'values' => collect($data['monthly'])->pluck('debtors')->all()],
                            ['label' => 'Creditors', 'color' => 'orange', 'values' => collect($data['monthly'])->pluck('creditors')->all()],
                            ['label' => 'Expenses', 'color' => 'green', 'values' => collect($data['monthly'])->pluck('spent')->all()],
                        ];
                        // One shared axis is honest but can crush the smaller series.
                        // "Separate scales" draws each line against its own axis instead.
                        $separate = request()->boolean('separate');
                    @endphp

                    @if($separate)
                        @foreach($series as $line)
                            @include('analytics.partials.line-chart', [
                                'title' => $line['label'].' by month',
                                'labels' => $labels,
                                'series' => [$line],
                                'single' => true,
                            ])
                        @endforeach
                    @else
                        @include('analytics.partials.line-chart', [
                            'title' => 'Month-end debtors, creditors and expenses',
                            'labels' => $labels,
                            'series' => $series,
                        ])
                    @endif

                    <div class="analytics-scale-toggle">
                        <a href="{{ request()->fullUrlWithQuery(['separate' => null]) }}" class="{{ $separate ? '' : 'is-active' }}">One shared scale</a>
                        <a href="{{ request()->fullUrlWithQuery(['separate' => 1]) }}" class="{{ $separate ? 'is-active' : '' }}">Separate scales</a>
                    </div>
                    <p class="analytics-note">
                        Debtors and creditors are entered at month end, so each monthly point is that month's position from the ledger register. Expenses are by expense date and are a flow, not a position — the series are not netted against each other.
                    </p>
                @else
                    @include('analytics.partials.line-chart', [
                        'title' => 'Expenses by interval',
                        'labels' => collect($data['points'])->pluck('label')->all(),
                        'series' => [
                            ['label' => 'Expenses', 'color' => 'green', 'values' => collect($data['points'])->pluck('spent')->all()],
                        ],
                    ])
                    @if(auth()->user()->canManageLedger())
                        <dl class="analytics-snapshot">
                            <div>
                                <dt>Debtors at {{ $data['ledgerSnapshot']['as_at']->format('d M Y') }}</dt>
                                <dd>E{{ number_format((float) $data['ledgerSnapshot']['debtors'], 2) }}</dd>
                            </div>
                            <div>
                                <dt>Creditors at {{ $data['ledgerSnapshot']['as_at']->format('d M Y') }}</dt>
                                <dd>E{{ number_format((float) $data['ledgerSnapshot']['creditors'], 2) }}</dd>
                            </div>
                        </dl>
                    @endif
                    <p class="analytics-note">
                        Debtors and creditors are entered at month end, so they are shown as that month's position rather than a daily line. Expenses are by expense date.
                    </p>
                @endif
            </section>

            <aside class="panel analytics-panel">
                <div class="panel-heading">
                    <h2 class="section-title">Obligations</h2>
                    @if(auth()->user()->canManageLedger())
                        <a class="link text-sm" href="{{ route('ledger.index') }}">Register</a>
                    @endif
                </div>

                @if(auth()->user()->canManageLedger())
                <h3 class="analytics-subhead">Creditors</h3>
                <ul class="analytics-list">
                    @forelse($data['creditors'] as $entry)
                        <li>
                            <span class="min-w-0">
                                <strong class="block truncate">{{ $entry->name }}</strong>
                                <small>{{ $entry->due_date?->format('d M Y') ?? 'No due date' }}</small>
                            </span>
                            <span class="tabular-nums">E{{ number_format((float) $entry->balance, 2) }}</span>
                        </li>
                    @empty
                        <li class="analytics-empty">No outstanding creditors.</li>
                    @endforelse
                </ul>
                @endif

                @if(auth()->user()->canManagePayroll())
                    <h3 class="analytics-subhead">Finalised payroll obligations</h3>
                    @if($data['payroll'])
                        <ul class="analytics-list">
                            <li>
                                <span>PAYE</span>
                                <span class="tabular-nums">
                                    @if($data['payroll']['paye_settled'])
                                        <span class="analytics-settled">Settled</span>
                                    @else
                                        E{{ number_format($data['payroll']['paye_open'], 2) }}
                                    @endif
                                </span>
                            </li>
                            <li>
                                <span>ENPF</span>
                                <span class="tabular-nums">
                                    @if($data['payroll']['enpf_settled'])
                                        <span class="analytics-settled">Settled</span>
                                    @else
                                        E{{ number_format($data['payroll']['enpf_open'], 2) }}
                                    @endif
                                </span>
                            </li>
                        </ul>
                        <p class="analytics-note">{{ $data['payroll']['period'] }} · aggregated, no individual salaries.</p>
                    @else
                        <p class="analytics-empty">No finalised payroll run yet.</p>
                    @endif
                @endif
            </aside>
        </div>

        <section class="panel analytics-panel">
            <div class="panel-heading">
                <h2 class="section-title">Open receivables as of {{ now()->format('d M Y') }}</h2>
                <span>E{{ number_format($data['totals']['outstanding'], 2) }}</span>
            </div>
            <table class="data-table">
                <thead><tr><th>Ageing</th><th class="text-right">Invoices</th><th class="text-right">Outstanding</th><th>Oldest examples</th></tr></thead>
                <tbody>
                    @foreach($data['buckets'] as $bucket)
                        <tr>
                            <td>{{ $bucket['label'] }}</td>
                            <td class="text-right">{{ $bucket['count'] }}</td>
                            <td class="text-right tabular-nums">E{{ number_format($bucket['amount'], 2) }}</td>
                            <td class="text-sm">
                                @foreach($bucket['rows'] as $invoice)
                                    <a class="link mr-2" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                    <tr>
                        <td>No due date</td>
                        <td class="text-right">{{ $data['undated']['count'] }}</td>
                        <td class="text-right tabular-nums">E{{ number_format($data['undated']['amount'], 2) }}</td>
                        <td class="text-sm">@foreach($data['undated']['rows'] as $invoice)<a class="link mr-2" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>@endforeach</td>
                    </tr>
                </tbody>
            </table>
            <p class="analytics-note">
                Manual debtor entries are tracked separately ({{ $data['manualDebtors']['count'] }} entries, E{{ number_format($data['manualDebtors']['amount'], 2) }}) and are not added to invoice balances.
            </p>
        </section>
    </div>
@endsection
