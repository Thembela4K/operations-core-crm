@extends('layouts.app')

@section('content')
    @php
        $operationTotal = max(1, $tenderCount + $quotationCount + $requisitionCount);
        $openOperations = $openTenders + $openQuotations + $openRequisitions;
        $deadlineColors = ['Overdue' => 'bg-rose-700', 'Today' => 'bg-amber-600', 'Next 5 Days' => 'bg-[#087aa5]'];
        $deadlineMax = max(1, $deadlineBands->max() ?? 0);
        $assignmentTotal = max(1, $assignmentStatusCounts->sum());
        $salesTotal = max(1, $salesQuotationStatusCounts->sum());
        $invoiceStatusTotal = max(1, $invoiceStatusCounts->sum());
    @endphp




    @if($todayMeetings->isNotEmpty() || $upcomingHolidays->isNotEmpty())
        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Upcoming Meetings and Public Holidays</h2>
                <span>{{ $todayMeetings->count() }} meeting{{ $todayMeetings->count() === 1 ? '' : 's' }}</span>
            </div>

            @if($todayMeetings->isNotEmpty())
                <ul class="mt-3 space-y-2">
                    @foreach($todayMeetings as $meeting)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-neutral-200 px-3 py-2 text-sm">
                            <span>
                                <strong>{{ $meeting->starts_at?->format('D d M, H:i') }}</strong>
                                @if($meeting->ends_at) &ndash; {{ $meeting->ends_at->format('H:i') }} @endif
                                {{ $meeting->title }}
                                <span class="text-neutral-500">| {{ $meeting->type }}</span>
                                @if($meeting->location)
                                    <span class="text-neutral-500">| {{ $meeting->location }}</span>
                                @elseif($meeting->meeting_link)
                                    <span class="text-neutral-500">| Online</span>
                                @endif
                            </span>
                            <a class="link" href="{{ route('meetings.show', $meeting) }}">Open</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if($upcomingHolidays->isNotEmpty())
                <div class="mt-4 border-t border-neutral-200 pt-3">
                    <p class="text-xs uppercase tracking-wide text-neutral-500">Public holidays</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach($upcomingHolidays as $holiday)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    <strong>{{ $holiday->holiday_date?->format('D d M Y') }}</strong>
                                    {{ $holiday->name }}
                                </span>
                                <span class="text-xs text-neutral-500">
                                    {{ $holiday->holiday_date?->isToday() ? 'Today' : 'in '.max(1, (int) now()->startOfDay()->diffInDays($holiday->holiday_date->copy()->startOfDay())).' days' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="panel chart-panel">
            <div class="panel-heading">
                <h2 class="section-title">Deadline Pressure</h2>
                <span>{{ $deadlineBands->sum() }} urgent</span>
            </div>
            <div class="deadline-chart">
                @foreach($deadlineBands as $label => $count)
                    @php($height = max(8, ($count / $deadlineMax) * 100))
                    <div class="deadline-column stat-tooltip" data-tooltip="{{ $label }}: {{ $count }} deadline items" tabindex="0">
                        <div class="deadline-bar">
                            <i class="{{ $deadlineColors[$label] }}" style="height: {{ $height }}%"></i>
                        </div>
                        <strong>{{ $count }}</strong>
                        <span>{{ $label }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="panel chart-panel">
            <div class="panel-heading">
                <h2 class="section-title">Department Workload</h2>
                <span>Active assignments</span>
            </div>
            <div class="bar-stack mt-5">
                @forelse($departmentWorkload as $row)
                    <div class="bar-row stat-tooltip" data-tooltip="{{ $row['department'] }}: {{ $row['count'] }} active assignments" tabindex="0">
                        <div class="bar-row-meta">
                            <span>{{ $row['department'] }}</span>
                            <strong>{{ $row['count'] }}</strong>
                        </div>
                        <div class="bar-track">
                            <i style="width: {{ max(4, ($row['count'] / $maxDepartmentWorkload) * 100) }}%; background: #087aa5"></i>
                        </div>
                    </div>
                @empty
                    <p class="empty">No assignments yet.</p>
                @endforelse
            </div>
        </section>

        <section class="panel chart-panel">
            <div class="panel-heading">
                <h2 class="section-title">Assignment Workflow</h2>
                <span>{{ $assignmentStatusCounts->sum() }} assignments</span>
            </div>
            <div class="workflow-grid">
                @forelse($assignmentStatusCounts as $status => $count)
                    <div class="stat-tooltip" data-tooltip="{{ $status ?: 'Unspecified' }}: {{ $count }} assignments, {{ round(($count / $assignmentTotal) * 100) }}%" tabindex="0">
                        <span>{{ $status ?: 'Unspecified' }}</span>
                        <strong>{{ $count }}</strong>
                        <div class="metric-line metric-line-teal"><i style="width: {{ max(4, ($count / $assignmentTotal) * 100) }}%"></i></div>
                    </div>
                @empty
                    <p class="empty">No assignment activity yet.</p>
                @endforelse
            </div>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="panel compact-list" id="unread-assignments">
            <div class="panel-heading">
                <h2 class="section-title">Unread Assignments</h2>
                <span>{{ $unreadAssignments }}</span>
            </div>
            <div class="mt-4 divide-y divide-neutral-100">
                @forelse($unreadAssignmentList as $assignment)
                    @php($record = $assignment->assignable)
                    @php($route = match (true) {
                        $record instanceof \App\Models\TenderProposal => route('tender-proposals.show', $record),
                        $record instanceof \App\Models\Quotation => route('quotations.show', $record),
                        default => route('meetings.index'),
                    })
                    <a class="list-row" href="{{ $route }}">
                        <span>
                            <strong>{{ $record->tender_reference ?? $record->quotation_code ?? $assignment->label() }}</strong>
                            <small>{{ $record->title ?? $record->opportunity ?? $assignment->assignee_name }}</small>
                        </span>
                        <em>{{ $assignment->department?->name ?? 'No department' }}</em>
                    </a>
                @empty
                    <p class="empty">No unread assignments.</p>
                @endforelse
            </div>
        </section>

        <section class="panel compact-list">
            <div class="panel-heading">
                <h2 class="section-title">Upcoming Deadlines</h2>
                <span>{{ $upcomingItems->count() }}</span>
            </div>
            <div class="mt-4 divide-y divide-neutral-100">
                @forelse($upcomingItems as $item)
                    <a class="list-row" href="{{ $item['portal_url'] ?? '#' }}">
                        <span>
                            <strong>{{ $item['reference'] }}</strong>
                            <small>{{ $item['type'] ?? 'Deadline' }} &middot; {{ $item['title'] }}</small>
                        </span>
                        <em>
                            @if($item['days_left'] < 0)
                                {{ abs($item['days_left']) }}d overdue
                            @elseif($item['days_left'] === 0)
                                Today
                            @else
                                {{ $item['days_left'] }} {{ $item['days_left'] === 1 ? 'day' : 'days' }}
                            @endif
                        </em>
                    </a>
                @empty
                    <p class="empty">No urgent deadlines.</p>
                @endforelse
            </div>
        </section>
    </div>
@endsection
