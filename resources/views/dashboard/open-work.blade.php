<section class="panel chart-panel" aria-labelledby="dashboard-workload">
    <div class="panel-heading">
        <h2 class="section-title" id="dashboard-workload">Open work by due date</h2>
        <span>{{ $companyWorkload ? 'All departments' : 'Your visible work' }}</span>
    </div>
    @if($backlog['total'])
        @include('reports.partials.horizontal-chart', [
            'chartLabel' => 'Open work by due date',
            'chartRows' => $workRows,
            'chartSeries' => ['count' => ['label' => 'Open work', 'class' => 'dashboard-series-primary']],
        ])
        <div class="mt-4 flex flex-wrap gap-x-4 gap-y-2 text-sm">
            <a class="link" href="{{ route('tasks.index', ['work_queue' => 'blocked']) }}">{{ $workload['Blocked tasks'] }} blocked Week Plan {{ Str::plural('entry', $workload['Blocked tasks']) }}</a>
            <a class="link" href="{{ route('tasks.index', ['work_queue' => 'overdue']) }}">{{ $backlog['overdueTasks'] }} overdue Week Plan {{ Str::plural('entry', $backlog['overdueTasks']) }}</a>
        </div>
    @else
        <p class="empty mt-4">No open Week Plan entries or work assignments in this scope.</p>
    @endif
</section>
