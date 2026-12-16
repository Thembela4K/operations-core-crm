@extends('layouts.app')

@section('content')
    @php
        $user = auth()->user();
        $format = $finance ? fn ($amount) => 'E'.number_format($amount, 2) : fn ($count) => number_format($count);
        $workRows = collect($backlog['bands'])->map(fn ($count, $label) => [
            'label' => $label, 'values' => ['count' => $count],
            'class' => str_contains($label, 'overdue') ? 'dashboard-series-danger' : null,
        ]);
        $colors = ['primary' => 'dashboard-series-primary', 'secondary' => 'dashboard-series-secondary'];
        $largestDepartment = $departmentWorkload->first();
    @endphp

    <div class="dashboard-overview space-y-5 {{ $finance ? '' : 'dashboard-overview--personal' }}">
        @if($finance)
            <header class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h1 class="page-title">{{ $dashboardTitle }}</h1>
                    <p class="page-subtitle">{{ $today->format('l, j F Y') }}</p>
                    <a class="link mt-1 inline-block text-sm xl:hidden" href="#dashboard-actions">Jump to today’s priorities</a>
                </div>
                @include('dashboard.quick-actions')
            </header>
        @else
            <h1 class="sr-only">{{ $dashboardTitle }}</h1>
        @endif

        <div class="dashboard-analysis grid gap-5 xl:grid-cols-[minmax(0,5fr)_minmax(0,3fr)]">
            @if($directorTrend)
                @include('dashboard.director-finance')
            @else
            @unless($finance)
                <div class="dashboard-trend-stack">
            @endunless
            <section class="panel chart-panel dashboard-trend" aria-labelledby="dashboard-trend">
                <div class="panel-heading">
                    <h2 class="section-title" id="dashboard-trend">{{ $finance ? 'Billing and collections' : 'Completed work' }}</h2>
                    <span title="{{ $recentRange }} vs {{ $previousRange }}">{{ $recentRange }}</span>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3">
                    @foreach($trend['series'] as $key => $series)
                        @php($change = round($series['current'] - $series['previous'], 2))
                        <div class="min-w-0 border-t border-neutral-200 pt-3">
                            <dt class="flex items-center gap-2 text-sm font-semibold">
                                <i class="{{ $colors[$key] }} size-2.5 shrink-0 rounded-full" aria-hidden="true"></i>{{ $series['label'] }}
                            </dt>
                            <dd class="mt-1 break-words text-2xl font-semibold tabular-nums">{{ $format($series['current']) }}</dd>
                            <dd class="text-xs text-neutral-600">
                                @if($change > 0)
                                    Up {{ $format($change) }} from {{ $format($series['previous']) }}
                                @elseif($change < 0)
                                    Down {{ $format(abs($change)) }} from {{ $format($series['previous']) }}
                                @else
                                    {{ $series['current'] ? 'Same as previous period' : 'No activity in either period' }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>

                @if($trend['peak'] > 0)
                    <div class="report-chart dashboard-daily-chart mt-5" aria-hidden="true">
                        <div class="report-chart-axis text-right text-xs tabular-nums text-neutral-600">
                            @foreach([1, .5, 0] as $tick)
                                @php($tickValue = $trend['axis'] * $tick)
                                <span>{{ number_format($tickValue, fmod($tickValue, 1) === 0.0 ? 0 : 2) }}</span>
                            @endforeach
                        </div>
                        <div class="report-chart-plot">
                            @foreach($trend['points'] as $day)
                                <div class="min-w-0 flex-1 text-center">
                                    <div class="report-bars">
                                        @foreach($colors as $key => $color)
                                            <span class="{{ $color }}" style="height: {{ $day[$key] / $trend['axis'] * 100 }}%"></span>
                                        @endforeach
                                    </div>
                                    <span class="mt-2 block text-xs leading-tight text-neutral-600">{{ $day['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <p class="empty mt-4">{{ $finance ? 'No issued invoices or recorded collections in the latest seven complete days.' : 'No Week Plan entries or work assignments were completed in the latest seven complete days.' }}</p>
                @endif

                @if($trend['peak'] > 0)
                    <table class="sr-only">
                        <caption>Daily dashboard values</caption>
                        <thead>
                            <tr>
                                <th scope="col">Day</th>
                                @foreach($trend['series'] as $series)
                                    <th scope="col">{{ $series['label'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($trend['points'] as $day)
                                <tr>
                                    <th scope="row">{{ $day['label'] }}</th>
                                    @foreach($trend['series'] as $key => $series)
                                        <td>{{ $format($day[$key]) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
                @if($finance && auth()->user()->canAccessModule('reports') && auth()->user()->canViewReports())
                    <a class="link mt-4 inline-block text-sm" href="{{ route('reports.index') }}">Open Company Reports</a>
                @endif
            </section>
            @unless($finance)
                    @include('dashboard.upcoming-calendar')
                </div>
            @endunless
            @endif

            <div class="dashboard-priority-stack">
                <section class="panel chart-panel dashboard-priority" aria-labelledby="dashboard-actions">
                    <div class="panel-heading">
                        <h2 class="section-title scroll-mt-64" id="dashboard-actions">What needs attention</h2>
                        @if($finance)
                            <span>Today</span>
                        @else
                            @php($localClock = now('Africa/Mbabane'))
                            <time class="dashboard-clock" data-dashboard-clock datetime="{{ $localClock->toIso8601String() }}" title="Eswatini time (CAT)">
                                <span class="dashboard-clock__date" data-dashboard-date>{{ $localClock->format('D, j M') }}</span>
                                <span class="dashboard-clock__time" data-dashboard-time>{{ $localClock->format('H:i') }}</span>
                            </time>
                        @endif
                    </div>
                    <dl class="mt-4 grid grid-cols-3 gap-2 rounded-md border border-neutral-200 bg-neutral-50 p-3">
                        @foreach($deadlineCounts as $label => $count)
                            <div>
                                <dt class="text-xs text-neutral-600">{{ $label }}</dt>
                                <dd class="mt-1 text-xl font-semibold tabular-nums">{{ $count }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if(($receivables['count'] ?? 0) > 0)
                        <p class="mt-3 text-sm"><strong>{{ $format($receivables['amount']) }}</strong> outstanding across {{ $receivables['count'] }} overdue {{ Str::plural('invoice', $receivables['count']) }}</p>
                    @endif
                    @if($actions)
                        <ul class="mt-3 divide-y divide-neutral-100">
                            @foreach($actions as $action)
                                <li>
                                    <a class="dashboard-action flex flex-wrap items-start justify-between gap-x-3 gap-y-1 rounded px-2 py-2.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-2" href="{{ $action['url'] }}">
                                        <span class="min-w-0">
                                            <strong class="block wrap-anywhere font-semibold">{{ $action['title'] }}</strong>
                                            <small class="block wrap-anywhere text-xs text-neutral-600">{{ $action['note'] }}</small>
                                        </span>
                                        <span class="dashboard-action-state dashboard-state-{{ $action['tone'] }}">{{ $action['status'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="empty mt-4">Nothing urgent in your visible work and action queues.</p>
                    @endif
                    @if($finance)
                        <a class="link mt-3 inline-block text-sm" href="{{ route('tasks.index') }}">Open Week Plan</a>
                    @else
                        @include('dashboard.quick-actions')
                    @endif
                </section>
                @unless($finance)
                    @include('dashboard.open-work')
                @endunless
            </div>
        </div>

        @if($finance || $largestDepartment)
            <div class="grid gap-5 {{ $companyWorkload && $departmentWorkload->isNotEmpty() ? ($finance ? 'xl:grid-cols-3' : 'xl:grid-cols-2') : ($finance ? 'xl:grid-cols-2' : '') }}">
                @if($finance)
                    @include('dashboard.open-work')
                @endif

                @if($largestDepartment)
                    <section class="panel chart-panel" aria-labelledby="dashboard-departments">
                        <div class="panel-heading">
                            <h2 class="section-title" id="dashboard-departments">Department workload</h2>
                            <span>Open tasks and work assignments</span>
                        </div>
                        @include('reports.partials.horizontal-chart', [
                            'chartLabel' => 'Open work by department',
                            'chartRows' => $departmentWorkload,
                            'chartSeries' => ['count' => ['label' => 'Open work', 'class' => 'dashboard-series-secondary']],
                        ])
                        @if($largestDepartment['departmentId'])
                            <a class="link mt-4 inline-block text-sm" href="{{ route('tasks.index', ['department_id' => $largestDepartment['departmentId']]) }}">Open Week Plan for {{ $largestDepartment['label'] }}</a>
                        @endif
                    </section>
                @endif

                @if($finance)
                    <section class="panel chart-panel" aria-labelledby="dashboard-throughput">
                        <div class="panel-heading">
                            <h2 class="section-title" id="dashboard-throughput">Completed work</h2>
                            <span>{{ $recentRange }}</span>
                        </div>
                        @include('reports.partials.horizontal-chart', [
                            'chartLabel' => 'Completed work in both periods',
                            'chartRows' => collect($workTrend['series'])->map(fn ($series) => [
                                'label' => $series['label'],
                                'values' => ['current' => $series['current'], 'previous' => $series['previous']],
                            ]),
                            'chartSeries' => [
                                'current' => ['label' => 'Selected period', 'class' => 'dashboard-series-primary'],
                                'previous' => ['label' => 'Previous period', 'class' => 'dashboard-series-secondary'],
                            ],
                        ])
                    </section>
                @endif
            </div>

        @endif

        @if($finance)
            @include('dashboard.upcoming-calendar')
        @endif
        @if(count($departmentDonut['segments']) > 0)
            <section class="panel chart-panel" aria-labelledby="dashboard-dept-donut">
                <div class="panel-heading">
                    <h2 class="section-title" id="dashboard-dept-donut">Work distribution by department</h2>
                    <span>Share of open work</span>
                </div>
                <div class="mt-5 flex flex-wrap items-center gap-6">
                    <div class="relative grid h-40 w-40 shrink-0 place-items-center rounded-full" style="{{ $departmentDonut['style'] }}">
                        <div class="grid h-24 w-24 place-items-center rounded-full bg-white text-center">
                            <div>
                                <strong class="block text-xl">{{ number_format($backlog['total']) }}</strong>
                                <small class="text-xs text-neutral-500">open</small>
                            </div>
                        </div>
                    </div>
                    <ul class="min-w-0 flex-1 space-y-1.5 text-sm">
                        @foreach($departmentDonut['segments'] as $segment)
                            <li class="flex items-center justify-between gap-3">
                                <span class="flex min-w-0 items-center gap-2">
                                    <i class="inline-block h-2.5 w-2.5 rounded-full" style="background: {{ $segment['color'] }}"></i>
                                    <span class="truncate">{{ $segment['label'] }}</span>
                                </span>
                                <strong class="shrink-0 tabular-nums">{{ number_format($segment['count']) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <section class="panel chart-panel" aria-labelledby="dashboard-deadlines">
            <div class="panel-heading">
                <h2 class="section-title" id="dashboard-deadlines">Task deadlines</h2>
                <a class="link text-sm" href="{{ route('tasks.index') }}">Week Plan</a>
            </div>
            <ul class="mt-3 space-y-2 text-sm">
                @forelse($taskDeadlines as $task)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                        <a class="link min-w-0 truncate" href="{{ $task['url'] }}">{{ $task['title'] }}</a>
                        <span class="shrink-0 text-xs font-semibold {{ $task['days'] < 0 ? 'text-rose-700' : ($task['days'] <= 2 ? 'text-amber-700' : 'text-neutral-500') }}">
                            {{ $task['due']->format('d M') }}
                            @if($task['days'] < 0)
                                · {{ abs($task['days']) }}d late
                            @elseif($task['days'] === 0)
                                · today
                            @else
                                · in {{ $task['days'] }}d
                            @endif
                        </span>
                    </li>
                @empty
                    <li class="text-neutral-500">No dated tasks open.</li>
                @endforelse
            </ul>
        </section>

        @if($user->isBusinessAdmin())
            <section class="panel chart-panel" aria-labelledby="dashboard-performance">
                <div class="panel-heading">
                    <h2 class="section-title" id="dashboard-performance">Company performance</h2>
                    <span>Proportions, not amounts</span>
                </div>
                <div class="mt-4 space-y-4">
                    @foreach([
                        ['label' => 'Collected of invoiced', 'value' => $performanceSnapshot['collection_rate'], 'tone' => '#0f766e'],
                        ['label' => 'Expenses against invoiced', 'value' => $performanceSnapshot['expense_ratio'], 'tone' => '#be123c'],
                        ['label' => 'Still outstanding', 'value' => $performanceSnapshot['outstanding_share'], 'tone' => '#d97706'],
                    ] as $metric)
                        <div>
                            <div class="flex items-center justify-between text-sm">
                                <span>{{ $metric['label'] }}</span>
                                <strong class="tabular-nums">{{ number_format($metric['value'], 1) }}%</strong>
                            </div>
                            <div class="mt-1 h-2.5 overflow-hidden rounded-full bg-neutral-200">
                                <div class="h-full rounded-full" style="width: {{ min(100, max(0, $metric['value'])) }}%; background: {{ $metric['tone'] }}"></div>
                            </div>
                        </div>
                    @endforeach
                    <p class="text-sm text-neutral-600">
                        Billing this month
                        <strong class="{{ $performanceSnapshot['growth'] < 0 ? 'text-rose-700' : 'text-emerald-700' }}">
                            {{ $performanceSnapshot['growth'] > 0 ? 'up' : ($performanceSnapshot['growth'] < 0 ? 'down' : 'level') }}
                            {{ number_format(abs($performanceSnapshot['growth']), 1) }}%
                        </strong>
                        against last month.
                    </p>
                </div>
            </section>
        @endif

        @if($projectScopes->isNotEmpty())
            <section class="panel chart-panel" aria-labelledby="dashboard-scopes">
                <div class="panel-heading">
                    <h2 class="section-title" id="dashboard-scopes">Project parts to quote</h2>
                    <span>{{ $projectScopes->count() }} open</span>
                </div>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach($projectScopes as $scope)
                        <li class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                            <span class="min-w-0">
                                <strong class="block truncate">{{ $scope->title }}</strong>
                                <small class="text-xs text-neutral-500">{{ $scope->project?->title }}@if($scope->due_date) · due {{ $scope->due_date->format('d M') }}@endif</small>
                            </span>
                            @if(\App\Services\DepartmentAccess::canViewSalesDocuments(auth()->user()) && auth()->user()->canDraftFinance())
                                <a class="link shrink-0" href="{{ route('sales-quotations.create', ['scope' => $scope->id]) }}">Quote it</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

    </div>
@endsection
