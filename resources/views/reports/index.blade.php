@extends('layouts.app')

@section('content')
    @php
        $definitions = \App\Services\CompanyReportService::FINANCIAL_METRICS;
        $money = fn ($value) => 'E'.number_format($value, 2);
        $range = fn ($from, $to) => $from->format('d M Y').' – '.$to->format('d M Y');
        $selectedName = $department ? $departments[$department] : 'All departments';
        $largest = $receivables['clients']->first();
        $queueCount = $operations['quotes'] + $operations['requisitions'];
        $collectionChange = $metrics['collected']['change'];
        $financialSeries = collect($definitions)->map(fn ($definition, $key) => [
            'label' => $definition['label'], 'class' => 'report-bar report-series-'.$key,
        ])->all();
        $ageingRows = collect($receivables['bands'])->map(fn ($band, $label) => [
            'label' => $label, 'values' => ['balance' => $band['amount']],
            'class' => 'report-bar report-series-'.match ($label) {
                'Not overdue' => 'billed',
                'No due date' => 'previous',
                default => 'overdue',
            },
        ]);
        $departmentRows = $byDepartment->map(fn ($row) => [
            'label' => $row['name'], 'values' => array_intersect_key($row, $definitions),
        ])->filter(fn ($row) => array_sum($row['values']) > 0);
        $queueRows = [
            ['label' => 'Other open work assignments', 'values' => ['count' => $operations['open'] - $operations['late']]],
            ['label' => 'Overdue work assignments', 'values' => ['count' => $operations['late']], 'class' => 'report-bar report-series-overdue'],
            ['label' => 'Sales quotations awaiting approval', 'values' => ['count' => $operations['quotes']]],
            ['label' => 'Requisitions awaiting decision', 'values' => ['count' => $operations['requisitions']]],
        ];
    @endphp
    <div class="company-report space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="page-title">Company Reports</h1>
                <p class="page-subtitle">Compare billing, collections and recorded spending, then see what needs follow-up today.</p>
            </div>
            <div class="flex flex-wrap gap-2 xl:hidden">
                <a class="btn-secondary" href="{{ route('reports.accountability') }}">Accountability</a>
                @if(auth()->user()->canManageLedger() && auth()->user()->canManagePayroll())
                    <a class="btn-secondary" href="{{ route('reports.management') }}">Management Controls</a>
                @endif
            </div>
        </header>

        <form method="GET" action="{{ route('reports.index') }}" class="panel flex flex-wrap items-end gap-3">
            <label class="w-full sm:w-56"><span class="label">Period</span>
                <select class="input" name="period">
                    @foreach(['month' => 'This month', 'last-month' => 'Last month', 'quarter' => 'This quarter', 'last-quarter' => 'Last quarter'] as $key => $label)
                        <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="w-full sm:w-56"><span class="label">Department</span>
                <select class="input" name="department">
                    <option value="">All departments</option>
                    @foreach($departments as $id => $name)
                        <option value="{{ $id }}" @selected($department === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn-primary" type="submit">Apply filters</button>
        </form>

        <section aria-labelledby="report-performance" class="space-y-3">
            <div class="flex flex-wrap justify-between gap-2">
                <div>
                    <h2 id="report-performance" class="section-title">Period performance</h2>
                    <p class="page-subtitle">{{ $selectedName }} · {{ $range($start, $end) }}</p>
                </div>
                <p class="text-sm text-neutral-600">Compared with {{ $range($previousStart, $previousEnd) }}
                    @if($partial)
                        <span class="block">Period to date. The comparison uses the same elapsed days up to the previous period end.</span>
                    @endif
                </p>
            </div>
        </section>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
            <section class="panel chart-panel" aria-labelledby="report-trend">
                <div class="panel-heading">
                    <h2 id="report-trend" class="section-title">Financial trend</h2>
                    <span>{{ $quarter ? 'Monthly totals' : 'Seven-day intervals' }} · Emalangeni (E)</span>
                </div>
                <div class="trend-legend">
                    @foreach($definitions as $key => $definition)
                        <span class="report-series-{{ $key }}"><i aria-hidden="true"></i>{{ $definition['label'] }}</span>
                    @endforeach
                </div>
                @if($trend->sum(fn ($point) => $point['billed'] + $point['collected'] + $point['expenses']) > 0)
                    <div class="report-chart mt-4" aria-hidden="true">
                        <div class="report-chart-axis text-right text-xs tabular-nums text-neutral-600">
                            @foreach([1, .75, .5, .25, 0] as $tick)
                                <span>{{ number_format($axis * $tick, $axis < 20 ? 2 : 0) }}</span>
                            @endforeach
                        </div>
                        <div class="report-chart-plot">
                            @foreach($trend as $point)
                                <div class="report-chart-group min-w-0 flex-1 text-center">
                                    <div class="report-bars">
                                        @foreach($definitions as $key => $definition)
                                            <span class="report-bar report-series-{{ $key }}" style="height: {{ max(0, $point[$key] / $axis * 100) }}%"></span>
                                        @endforeach
                                    </div>
                                    <span class="mt-2 block px-1 text-xs leading-tight text-neutral-600">{{ $point['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <details class="mt-4">
                        <summary class="link cursor-pointer text-sm">View exact trend values</summary>
                        <div class="report-scroll" tabindex="0" role="region" aria-label="Trend values">
                            <table class="data-table">
                                <thead><tr><th scope="col">Dates</th>@foreach($definitions as $definition)<th scope="col">{{ $definition['label'] }}</th>@endforeach</tr></thead>
                                <tbody>@foreach($trend as $point)
                                    <tr><th scope="row">{{ $point['label'] }}</th>@foreach($definitions as $key => $definition)<td>{{ $money($point[$key]) }}</td>@endforeach</tr>
                                @endforeach</tbody>
                            </table>
                        </div>
                    </details>
                @else
                    <p class="empty">No invoices, payments or recorded expenses in this period.</p>
                @endif
            </section>

            <aside class="panel chart-panel" aria-labelledby="report-insights">
                <div class="panel-heading"><h2 id="report-insights" class="section-title">Where to focus</h2></div>
                <div class="divide-y divide-neutral-200 text-sm">
                <div class="py-3">
                    <h3 class="font-semibold">Check what drove collections</h3>
                    @if($metrics['collected']['actual'] > 0 || $metrics['collected']['prior'] > 0)
                        <p class="mt-1 text-neutral-600">
                            @if($collectionChange == 0)
                                Collections matched the comparison period.
                            @else
                                Collections were {{ $money(abs($collectionChange)) }} {{ $collectionChange > 0 ? 'higher' : 'lower' }} than the comparison period.
                            @endif
                            {{ $money($olderCollections) }} came from invoices issued before this period.
                        </p>
                    @else
                        <p class="mt-1 text-neutral-600">Neither period has recorded collections for this selection.</p>
                    @endif
                    @if(auth()->user()->canAccessModule('finance'))
                        <a class="link" href="{{ route('statements.index') }}">Open client statements</a>
                    @endif
                </div>
                <div class="py-3">
                    <h3 class="font-semibold">Prioritise overdue balances</h3>
                    @if($largest)
                        <p class="mt-1 text-neutral-600">{{ $largest['name'] }} accounts for {{ number_format($largest['amount'] / $receivables['overdueTotal'] * 100) }}% of overdue balances in this selection.</p>
                        <a class="link" href="#report-overdue-clients">See overdue clients</a>
                    @else
                        <p class="mt-1 text-neutral-600">There are no invoices past a recorded due date in this selection.</p>
                    @endif
                </div>
                <div class="pt-3">
                    <h3 class="font-semibold">Review work waiting for action</h3>
                    @if($operations['late'] || $queueCount)
                        <p class="mt-1 text-neutral-600">{{ number_format($operations['late']) }} overdue work {{ Str::plural('assignment', $operations['late']) }} and {{ number_format($queueCount) }} {{ Str::plural('item', $queueCount) }} awaiting a quotation or requisition decision.</p>
                    @else
                        <p class="mt-1 text-neutral-600">There are no overdue work assignments or pending quotation and requisition decisions.</p>
                    @endif
                    <a class="link" href="#report-operations">See workflow backlog</a>
                </div>
                </div>
            </aside>
        </div>

        <div class="grid gap-4 md:grid-cols-3" aria-label="Period totals and changes">
            @foreach($definitions as $key => $definition)
                @php($metric = $metrics[$key])
                <article class="metric-card" data-metric="{{ $key }}">
                    <span>{{ $definition['label'] }}</span>
                    <strong>{{ $money($metric['actual']) }}</strong>
                    <p class="metric-foot">{{ $definition['basis'] }}</p>
                    <p class="mt-2 border-t border-neutral-200 pt-2 text-sm font-semibold">
                        @if($metric['actual'] == 0 && $metric['prior'] == 0)
                            No activity in either period
                        @elseif($metric['percent'] === null)
                            No previous-period activity
                        @else
                            {{ $metric['change'] > 0 ? '+' : '' }}{{ number_format($metric['percent'], 1) }}% · Previously {{ $money($metric['prior']) }}
                        @endif
                    </p>
                </article>
            @endforeach
        </div>

        <div class="grid gap-6 xl:grid-cols-2">
            <section class="panel chart-panel space-y-4" id="report-receivables" aria-labelledby="report-receivables-title">
                <div class="panel-heading">
                    <h2 id="report-receivables-title" class="section-title">Open invoices and ageing</h2>
                    <a class="link text-sm" href="{{ route('invoices.index') }}">Open invoice register</a>
                </div>
                <p class="text-sm text-neutral-600">Current balances at {{ $today->format('d M Y') }} · All invoice periods</p>
                <div class="flex flex-wrap gap-x-8 gap-y-2">
                    <div><p class="text-xs text-neutral-600">Open balance · {{ $receivables['count'] }} {{ Str::plural('invoice', $receivables['count']) }}</p><strong class="text-xl font-semibold tabular-nums">{{ $money($receivables['open']) }}</strong></div>
                    <div><p class="text-xs text-neutral-600">Overdue · {{ $receivables['overdueCount'] }} {{ Str::plural('invoice', $receivables['overdueCount']) }}</p><strong class="text-xl font-semibold tabular-nums">{{ $money($receivables['overdueTotal']) }}</strong></div>
                </div>
                @if($receivables['open'] > 0)
                    @include('reports.partials.horizontal-chart', [
                        'chartLabel' => 'Open invoice balance by age',
                        'chartRows' => $ageingRows,
                        'chartSeries' => ['balance' => ['label' => 'Open balance', 'class' => 'report-bar report-series-billed']],
                        'chartCurrency' => true,
                    ])
                    <details>
                        <summary class="link cursor-pointer text-sm">View balances and invoice counts by age</summary>
                        <div class="report-scroll mt-2" tabindex="0" role="region" aria-label="Invoice ageing">
                            <table class="data-table">
                                <thead><tr><th scope="col">Days past due</th><th scope="col">Invoices</th><th scope="col" class="text-right">Open balance</th></tr></thead>
                                <tbody>
                                    @foreach($receivables['bands'] as $label => $band)
                                        <tr><th scope="row">{{ $label }}</th><td>{{ $band['count'] }}</td><td class="text-right tabular-nums">{{ $money($band['amount']) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @else
                    <p class="empty">No open invoice balances for this selection.</p>
                @endif
            </section>
            <section class="panel chart-panel" aria-labelledby="report-overdue-clients">
                <div class="panel-heading">
                    <h2 class="section-title" id="report-overdue-clients">Largest overdue client balances</h2>
                    <span>Overdue today</span>
                </div>
                @if($largest)
                    <ul class="bar-stack mt-4">
                        @foreach($receivables['clients'] as $client)
                            <li class="bar-row">
                                <div class="bar-row-meta">
                                    <span>{{ $client['name'] }}</span>
                                    <strong class="tabular-nums">{{ $money($client['amount']) }}</strong>
                                </div>
                                <div class="bar-track" aria-hidden="true">
                                    <i class="report-bar report-series-overdue" style="width: {{ $client['amount'] / $largest['amount'] * 100 }}%"></i>
                                </div>
                                <p class="text-xs text-neutral-600">{{ $client['count'] }} overdue · <a class="link" href="{{ route('invoices.show', $client['invoice']) }}">{{ $client['invoice']->invoice_number }}</a></p>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="empty">No clients with overdue invoices in this selection.</p>
                @endif
            </section>
        </div>

        <section class="panel chart-panel" id="report-operations" aria-labelledby="report-operations-title">
            <div class="panel-heading">
                <h2 class="section-title" id="report-operations-title">Operational throughput and backlog</h2>
                <a class="link text-sm" href="{{ route(auth()->user()->canAccessModule('approvals') ? 'approvals.index' : 'reports.accountability') }}">Review outstanding work</a>
            </div>
            <div class="mt-4 grid gap-6 lg:grid-cols-2">
                <div class="min-w-0 space-y-3">
                    <h3 class="section-title">Work assignments completed</h3>
                    @include('reports.partials.horizontal-chart', [
                        'chartLabel' => 'Completed work assignments by period',
                        'chartRows' => [
                            ['label' => 'Selected period', 'values' => ['count' => $operations['completed']]],
                            ['label' => 'Previous period', 'values' => ['count' => $operations['previousCompleted']], 'class' => 'report-bar report-series-previous'],
                        ],
                        'chartSeries' => ['count' => ['label' => 'Assignments', 'class' => 'report-bar report-series-collected']],
                    ])
                </div>
                <div class="min-w-0 space-y-3">
                    <h3 class="section-title">Open work and approvals today</h3>
                    @include('reports.partials.horizontal-chart', [
                        'chartLabel' => 'Open work and approvals today',
                        'chartRows' => $queueRows,
                        'chartSeries' => ['count' => ['label' => 'Items', 'class' => 'report-bar report-series-billed']],
                    ])
                    @if($operations['oldestQuote'] || $operations['oldestRequisition'])
                        <p class="text-xs text-neutral-600">
                            @if($operations['oldestQuote']) Oldest sales quotation submission {{ \Illuminate\Support\Carbon::parse($operations['oldestQuote'])->format('d M Y') }}. @endif
                            @if($operations['oldestRequisition']) Oldest requisition submission {{ \Illuminate\Support\Carbon::parse($operations['oldestRequisition'])->format('d M Y') }}. @endif
                        </p>
                    @endif
                </div>
            </div>
        </section>

        <section class="panel chart-panel space-y-4" aria-labelledby="report-departments">
            <div class="panel-heading">
                <h2 class="section-title" id="report-departments">{{ $department ? 'Department breakdown' : 'Department comparison' }}</h2>
                <span>Selected period · Emalangeni (E)</span>
            </div>
            @if($departmentRows->isNotEmpty())
                @if($departmentRows->count() > 6)
                    <p class="text-sm text-neutral-600">Showing six departments ranked by invoiced sales. The table lists every department with activity or overdue balances.</p>
                @endif
                @include('reports.partials.horizontal-chart', [
                    'chartLabel' => 'Financial activity by department',
                    'chartRows' => $departmentRows->take(6),
                    'chartSeries' => $financialSeries,
                    'chartCurrency' => true,
                ])
            @else
                <p class="empty">No department financial activity in the selected period.</p>
            @endif
            @if($byDepartment->isNotEmpty())
                <details>
                    <summary class="link cursor-pointer text-sm">View all department values and overdue balances</summary>
                    <div class="report-scroll mt-2" tabindex="0" role="region" aria-label="Department comparison">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th scope="col">Department</th>
                                    @foreach($definitions as $definition)
                                        <th scope="col" class="text-right">{{ $definition['label'] }}</th>
                                    @endforeach
                                    <th scope="col" class="text-right">Overdue today</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($byDepartment as $row)
                                    <tr>
                                        <th scope="row">{{ $row['name'] }}</th>
                                        @foreach([...array_keys($definitions), 'overdue'] as $key)
                                            <td class="text-right tabular-nums">{{ $money($row[$key] ?? 0) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </section>
    </div>
@endsection
