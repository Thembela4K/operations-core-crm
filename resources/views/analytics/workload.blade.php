@extends('layouts.app')

@section('content')
    <div class="analytics-page">
        <header class="analytics-head">
            <div>
                <h1 class="page-title">Department workload</h1>
                <p class="page-subtitle">Which teams need help, and what is holding work up.</p>
            </div>
            @include('analytics.partials.filters')
        </header>

        <div class="analytics-kpis">
            @include('analytics.partials.kpi', ['label' => 'Open tasks', 'value' => number_format($data['openTasks']), 'note' => $data['range'], 'tone' => 'blue'])
            @include('analytics.partials.kpi', ['label' => 'Open assignments', 'value' => number_format($data['openAssignments']), 'note' => 'Separate record type', 'tone' => 'cyan'])
            @include('analytics.partials.kpi', ['label' => 'Overdue', 'value' => number_format($data['overdue']), 'note' => 'Past a recorded due date', 'tone' => 'orange'])
            @include('analytics.partials.kpi', ['label' => 'Awaiting review', 'value' => number_format($data['awaitingReview']->count()), 'note' => 'Submitted for checking', 'tone' => 'green'])
        </div>

        <div class="analytics-grid">
            <section class="panel analytics-panel analytics-panel--hero">
                <div class="panel-heading">
                    <h2 class="section-title">New work vs completed by week</h2>
                    <span>{{ $data['range'] }}</span>
                </div>
                @php
                    $peak = collect($data['weeks'])->max(fn ($week) => max($week['created'], $week['completed'])) ?? 0;
                    $target = max(1, $peak / 4);
                    $magnitude = 10 ** floor(log10($target));
                    $step = 10 * $magnitude;
                    foreach ([1, 2, 2.5, 5, 10] as $factor) {
                        if ($factor * $magnitude >= $target) {
                            $step = (int) ceil($factor * $magnitude);
                            break;
                        }
                    }
                    $axisMax = 4 * $step;
                @endphp
                <div class="workload-trend">
                    <div class="analytics-chart__legend" aria-hidden="true">
                        <span class="analytics-legend"><i class="analytics-key analytics-key--blue"></i>New tasks</span>
                        <span class="analytics-legend"><i class="analytics-key analytics-key--green"></i>Completed tasks</span>
                    </div>
                    @if ($peak > 0)
                        <div class="workload-trend__chart" aria-hidden="true">
                            <div class="workload-trend__scale">
                                @foreach ([4, 3, 2, 1, 0] as $division)
                                    <span style="--position: {{ $division * 25 }}%">{{ number_format($division * $step) }}</span>
                                @endforeach
                            </div>
                            <div class="workload-trend__scroll">
                                <div class="workload-trend__weeks">
                                    @foreach ($data['weeks'] as $week)
                                        <div class="workload-trend__week">
                                            <div class="workload-trend__bars">
                                                @foreach (['created' => 'blue', 'completed' => 'green'] as $key => $tone)
                                                    @php($value = $week[$key])
                                                    <div class="workload-trend__series" style="--height: {{ $value / $axisMax * 100 }}%">
                                                        @if ($value > 0)
                                                            <span class="workload-trend__bar analytics-bar-fill--{{ $tone }}"></span>
                                                        @endif
                                                        <span class="workload-trend__value">{{ number_format($value) }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                            <div class="workload-trend__date">
                                                {{ $week['label'] }}
                                                @if ($week['partial']) <small>Partial week</small> @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                        <p class="workload-trend__empty">No new or completed tasks in this period.</p>
                    @endif
                    <table class="data-table workload-trend__table">
                        <caption class="visually-hidden">Weekly new and completed tasks</caption>
                        <thead><tr><th scope="col">Week</th><th scope="col" class="text-right">New</th><th scope="col" class="text-right">Completed</th></tr></thead>
                        <tbody>
                            @foreach ($data['weeks'] as $week)
                                <tr>
                                    <th scope="row">
                                        {{ $week['label'] }}
                                        @if ($week['partial']) <small>Partial week</small> @endif
                                    </th>
                                    <td class="text-right">{{ number_format($week['created']) }}</td>
                                    <td class="text-right">{{ number_format($week['completed']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <aside class="panel analytics-panel">
                <div class="panel-heading">
                    <h2 class="section-title">Oldest overdue</h2>
                    <a class="link text-sm" href="{{ route('tasks.index', ['work_queue' => 'overdue']) }}">Open queue</a>
                </div>
                <ul class="analytics-list">
                    @forelse($data['oldestOverdue'] as $task)
                        <li>
                            <span class="min-w-0">
                                <a class="link block truncate" href="{{ route('tasks.show', $task) }}">{{ $task->title }}</a>
                                <small>{{ $task->due_date?->format('d M Y') }} · {{ $task->status }}</small>
                            </span>
                        </li>
                    @empty
                        <li class="analytics-empty">Nothing overdue.</li>
                    @endforelse
                </ul>

                <h3 class="analytics-subhead">Blocked</h3>
                <ul class="analytics-list">
                    @forelse($data['blockers'] as $task)
                        <li><a class="link truncate" href="{{ route('tasks.show', $task) }}">{{ $task->title }}</a></li>
                    @empty
                        <li class="analytics-empty">No blocked tasks.</li>
                    @endforelse
                </ul>

                <h3 class="analytics-subhead">Awaiting invoicing</h3>
                <ul class="analytics-list">
                    @forelse($data['awaitingInvoice'] as $jobCard)
                        <li><a class="link truncate" href="{{ route('job-cards.show', $jobCard) }}">{{ $jobCard->job_card_number }}</a></li>
                    @empty
                        <li class="analytics-empty">No completed jobs awaiting an invoice.</li>
                    @endforelse
                </ul>
            </aside>
        </div>

        <section class="panel analytics-panel">
            <div class="panel-heading">
                <h2 class="section-title">Open work by department and stage</h2>
                <span>Tasks and assignments counted separately</span>
            </div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Department</th><th class="text-right">Headcount</th>
                        <th class="text-right">To do</th><th class="text-right">In progress</th>
                        <th class="text-right">Blocked</th><th class="text-right">Awaiting review</th><th class="text-right">Open</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($data['byDepartment'] as $row)
                        <tr>
                            <td>{{ $row['department'] }}</td>
                            <td class="text-right">{{ $row['headcount'] }}</td>
                            <td class="text-right">{{ $row['stages']['To Do'] }}</td>
                            <td class="text-right">{{ $row['stages']['In Progress'] }}</td>
                            <td class="text-right {{ $row['stages']['Blocked'] > 0 ? 'text-rose-700' : '' }}">{{ $row['stages']['Blocked'] }}</td>
                            <td class="text-right">{{ $row['stages']['Awaiting review'] }}</td>
                            <td class="text-right font-semibold">{{ $row['open'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><p class="empty">No open work in this scope.</p></td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="analytics-note">
                Overdue: {{ $data['ageing']['1–7 days'] }} within 7 days, {{ $data['ageing']['8–30 days'] }} 8–30 days, {{ $data['ageing']['31+ days'] }} over 30 days. Headcount is context, not a ranking.
            </p>
        </section>
    </div>
@endsection
