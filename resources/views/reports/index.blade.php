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
    @endphp
    <div class="company-report space-y-5">
        <header class="report-header">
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

        <form method="GET" action="{{ route('reports.index') }}" class="panel report-filters">
            <label><span class="label">Period</span>
                <select class="input" name="period">
                    @foreach(['month' => 'This month', 'last-month' => 'Last month', 'quarter' => 'This quarter', 'last-quarter' => 'Last quarter'] as $key => $label)
                        <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="label">Department</span>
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
            <div class="report-heading">
                <div>
                    <h2 id="report-performance" class="section-title">Period performance</h2>
                    <p class="report-muted">{{ $selectedName }} · {{ $range($start, $end) }}</p>
                </div>
                <p class="report-muted">Compared with {{ $range($previousStart, $previousEnd) }}
                    @if($partial)
                        <span class="block">Period to date. The comparison uses the same elapsed days up to the previous period end.</span>
                    @endif
                </p>
            </div>
            <div class="report-metrics">
                @foreach($definitions as $key => $definition)
                    @php($metric = $metrics[$key])
                    <article class="panel report-metric report-series-{{ $key }}" data-metric="{{ $key }}">
                        <h3>{{ $definition['label'] }}</h3>
                        <p class="report-number">{{ $money($metric['actual']) }}</p>
                        <p class="report-muted">{{ $definition['basis'] }}</p>
                        <div class="report-delta">
                            @if($metric['actual'] == 0 && $metric['prior'] == 0)
                                <strong>No activity in either period</strong>
                            @elseif($metric['percent'] === null)
                                <strong>No previous-period activity</strong>
                            @else
                                <strong>{{ $metric['change'] > 0 ? '+' : '' }}{{ number_format($metric['percent'], 1) }}%</strong>
                                <span>Previously {{ $money($metric['prior']) }}</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="report-analysis">
            <section class="panel space-y-4" aria-labelledby="report-trend">
                <div>
                    <h2 id="report-trend" class="section-title">Financial trend</h2>
                    <p class="report-muted">Selected period · {{ $quarter ? 'Monthly totals' : 'Seven-day intervals' }} · Emalangeni (E)</p>
                </div>
                <ul class="report-legend">
                    @foreach($definitions as $key => $definition)
                        <li class="report-series-{{ $key }}"><i aria-hidden="true"></i>{{ $definition['label'] }}</li>
                    @endforeach
                </ul>
                @if($trend->sum(fn ($point) => $point['billed'] + $point['collected'] + $point['expenses']) > 0)
                    <div class="report-chart" aria-hidden="true">
                        <div class="report-chart-axis">
                            @foreach([1, .75, .5, .25, 0] as $tick)
                                <span>{{ number_format($axis * $tick, $axis < 20 ? 2 : 0) }}</span>
                            @endforeach
                        </div>
                        <div class="report-chart-plot">
                            @foreach($trend as $point)
                                <div class="report-chart-group">
                                    <div class="report-bars">
                                        @foreach($definitions as $key => $definition)
                                            <span class="report-series-{{ $key }}" style="height: {{ max(0, $point[$key] / $axis * 100) }}%"></span>
                                        @endforeach
                                    </div>
                                    <span class="report-chart-label">{{ $point['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <details class="report-values">
                        <summary>View exact trend values</summary>
                        <div class="report-scroll" tabindex="0" role="region" aria-label="Trend values">
                            <table class="data-table report-wide-table">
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

            <aside class="panel report-insights" aria-labelledby="report-insights">
                <h2 id="report-insights" class="section-title">Where to focus</h2>
                <div>
                    <h3>Check what drove collections</h3>
                    @if($metrics['collected']['actual'] > 0 || $metrics['collected']['prior'] > 0)
                        <p>
                            @if($collectionChange == 0)
                                Collections matched the comparison period.
                            @else
                                Collections were {{ $money(abs($collectionChange)) }} {{ $collectionChange > 0 ? 'higher' : 'lower' }} than the comparison period.
                            @endif
                            {{ $money($olderCollections) }} came from invoices issued before this period.
                        </p>
                    @else
                        <p>Neither period has recorded collections for this selection.</p>
                    @endif
                    <a class="link" href="{{ route('statements.index') }}">Open client statements</a>
                </div>
                <div>
                    <h3>Prioritise overdue balances</h3>
                    @if($largest)
                        <p>{{ $largest['name'] }} accounts for {{ number_format($largest['amount'] / $receivables['overdueTotal'] * 100) }}% of overdue balances in this selection.</p>
                        <a class="link" href="#report-receivables">See overdue clients</a>
                    @else
                        <p>There are no invoices past a recorded due date in this selection.</p>
                    @endif
                </div>
                <div>
                    <h3>Review work waiting for action</h3>
                    @if($operations['late'] || $queueCount)
                        <p>{{ number_format($operations['late']) }} overdue work {{ Str::plural('assignment', $operations['late']) }} and {{ number_format($queueCount) }} {{ Str::plural('item', $queueCount) }} awaiting a quotation or requisition decision.</p>
                    @else
                        <p>There are no overdue work assignments or pending quotation and requisition decisions.</p>
                    @endif
                    <a class="link" href="#report-operations">See workflow backlog</a>
                </div>
            </aside>
        </div>

        <div class="report-analysis">
            <section class="panel space-y-3" id="report-receivables" aria-labelledby="report-receivables-title">
                <div class="report-heading">
                    <div>
                        <h2 id="report-receivables-title" class="section-title">Open invoices and ageing</h2>
                        <p class="report-muted">Current balances at {{ $today->format('d M Y') }} · All invoice periods</p>
                    </div>
                    <a class="link" href="{{ route('invoices.index') }}">Open invoice register</a>
                </div>
                <div class="report-balance">
                    <div><span>Open balance · {{ $receivables['count'] }} {{ Str::plural('invoice', $receivables['count']) }}</span><strong>{{ $money($receivables['open']) }}</strong></div>
                    <div><span>Overdue · {{ $receivables['overdueCount'] }} {{ Str::plural('invoice', $receivables['overdueCount']) }}</span><strong>{{ $money($receivables['overdueTotal']) }}</strong></div>
                </div>
                <div class="report-scroll" tabindex="0" role="region" aria-label="Invoice ageing">
                    <table class="data-table">
                        <thead><tr><th scope="col">Days past due</th><th scope="col">Invoices</th><th scope="col" class="text-right">Open balance</th></tr></thead>
                        <tbody>
                            @foreach($receivables['bands'] as $label => $band)
                                <tr><th scope="row">{{ $label }}</th><td>{{ $band['count'] }}</td><td class="text-right tabular-nums">{{ $money($band['amount']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="panel space-y-3" aria-labelledby="report-overdue-clients">
                <div>
                    <h2 class="section-title" id="report-overdue-clients">Largest overdue client balances</h2>
                    <p class="report-muted">Ranked by overdue amount today.</p>
                </div>
                <ul class="report-client-list">
                    @forelse($receivables['clients'] as $client)
                        <li>
                            <div><strong>{{ $client['name'] }}</strong><small>{{ $client['count'] }} overdue · <a class="link" href="{{ route('invoices.show', $client['invoice']) }}">{{ $client['invoice']->invoice_number }}</a></small></div>
                            <strong>{{ $money($client['amount']) }}</strong>
                        </li>
                    @empty
                        <li>No clients with overdue invoices in this selection.</li>
                    @endforelse
                </ul>
            </section>
        </div>

        <section class="panel space-y-3" id="report-operations" aria-labelledby="report-operations-title">
            <div class="report-heading">
                <div><h2 class="section-title" id="report-operations-title">Operational throughput and backlog</h2><p class="report-muted">Recorded completions in the selected period and queues today.</p></div>
                <a class="link" href="{{ route(auth()->user()->canAccessModule('approvals') ? 'approvals.index' : 'reports.accountability') }}">Review outstanding work</a>
            </div>
            <div class="report-operation-grid">
                <article><h3>Work assignments completed</h3><strong>{{ $operations['completed'] }}</strong><p>Compared with {{ $operations['previousCompleted'] }} in the previous period</p></article>
                <article><h3>Open work assignments today</h3><strong>{{ $operations['open'] }}</strong><p>{{ $operations['late'] }} past a recorded due date</p></article>
                <article><h3>Sales quotations awaiting approval</h3><strong>{{ $operations['quotes'] }}</strong><p>@if($operations['oldestQuote']) Oldest known submission {{ \Illuminate\Support\Carbon::parse($operations['oldestQuote'])->format('d M Y') }} @elseif($operations['quotes']) No submission date on file @else Queue clear @endif</p></article>
                <article><h3>Requisitions awaiting decision</h3><strong>{{ $operations['requisitions'] }}</strong><p>@if($operations['oldestRequisition']) Oldest known submission {{ \Illuminate\Support\Carbon::parse($operations['oldestRequisition'])->format('d M Y') }} @elseif($operations['requisitions']) No submission date on file @else Queue clear @endif</p></article>
            </div>
        </section>

        <section class="panel space-y-3" aria-labelledby="report-departments">
            <div>
                <h2 class="section-title" id="report-departments">{{ $department ? 'Department breakdown' : 'Department comparison' }}</h2>
                <p class="report-muted">Period activity by the department on the invoice or expense. Overdue balances are current across all invoice periods.</p>
            </div>
            @if($byDepartment->isNotEmpty())
                <p class="report-muted report-table-hint">Scroll the table to see all amounts.</p>
                <div class="report-scroll" tabindex="0" role="region" aria-label="Department comparison">
                    <table class="data-table report-wide-table">
                        <thead><tr><th scope="col">Department</th>@foreach($definitions as $definition)<th scope="col" class="text-right">{{ $definition['label'] }}</th>@endforeach<th scope="col" class="text-right">Overdue today</th></tr></thead>
                        <tbody>@foreach($byDepartment as $row)
                            <tr><th scope="row">{{ $row['name'] }}</th>@foreach([...array_keys($definitions), 'overdue'] as $key)<td class="text-right tabular-nums">{{ $money($row[$key] ?? 0) }}</td>@endforeach</tr>
                        @endforeach</tbody>
                    </table>
                </div>
            @else
                <p class="empty">No department activity or overdue balances match this selection.</p>
            @endif
        </section>
    </div>
@endsection
