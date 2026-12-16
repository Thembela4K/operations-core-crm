@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $project->title }}</h1>
            <p class="page-subtitle">{{ $project->user->name }} &middot; {{ $project->status }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($canEdit && ! auth()->user()->isReadOnly())
                <a class="btn-secondary" href="{{ route('projects.edit', $project) }}">Edit</a>
            @endif
            <a class="btn-secondary" href="{{ route('projects.index') }}">Back to Projects</a>
        </div>
    </div>

    <section class="panel mt-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="section-title">Report</h2>
            <span class="status-pill">{{ $project->status }}</span>
        </div>

        <div class="mt-4">
            <div class="progress-row">
                <div class="progress-meta"><span>Progress</span><strong>{{ $project->progress_percent }}%</strong></div>
                <div class="progress-track"><i style="width: {{ $project->progress_percent }}%; background: #087aa5"></i></div>
            </div>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div><span class="label">Employee</span><p class="text-sm text-neutral-900">{{ $project->user->name }}</p></div>
            <div><span class="label">Department</span><p class="text-sm text-neutral-900">{{ $project->department?->name ?: 'No department' }}</p></div>
            <div><span class="label">Completed</span><p class="text-sm text-neutral-900">{{ $project->completed_at?->toFormattedDateString() ?: '-' }}</p></div>
            <div><span class="label">Added by</span><p class="text-sm text-neutral-900">{{ $project->creator?->name ?: '-' }}</p></div>
        </div>

        @if($project->comment)
            <div class="mt-4">
                <span class="label">Comment</span>
                <p class="whitespace-pre-line text-sm text-neutral-900">{{ $project->comment }}</p>
            </div>
        @endif

        @if($project->description)
            <div class="mt-4">
                <span class="label">Description</span>
                <p class="whitespace-pre-line text-sm text-neutral-900">{{ $project->description }}</p>
            </div>
        @endif
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Plan</h2>
        <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div><span class="label">Date</span><p class="text-sm text-neutral-900">{{ $project->planned_date?->toFormattedDateString() ?: '-' }}</p></div>
            <div><span class="label">By Whom</span><p class="text-sm text-neutral-900">{{ $project->by_whom ?: '-' }}</p></div>
            <div><span class="label">Time Frame</span><p class="text-sm text-neutral-900">{{ $project->time_frame ?: '-' }}</p></div>
            <div><span class="label">Target Date</span><p class="text-sm text-neutral-900">{{ $project->target_date?->toFormattedDateString() ?: '-' }}</p></div>
            <div><span class="label">Started On</span><p class="text-sm text-neutral-900">{{ $project->started_on?->toFormattedDateString() ?: '-' }}</p></div>
        </div>
    </section>

    @if($canEdit && ! auth()->user()->isReadOnly())
        <section class="panel mt-6">
            <form method="POST" action="{{ route('projects.destroy', $project) }}"
                  onsubmit="return confirm('Delete this project?');">
                @csrf
                @method('DELETE')
                <button class="btn-secondary" type="submit">Delete Project</button>
            </form>
        </section>
    @endif

    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Department quotations</h2>
            <span>{{ $project->scopes->count() }} part{{ $project->scopes->count() === 1 ? '' : 's' }}</span>
        </div>
        <p class="page-subtitle">Split the project into parts — each department quotes its own.</p>

        @php
            $quotedTotal = $project->scopes->sum(fn ($scope) => (float) ($scope->quotation->total ?? 0));
            $quotedCount = $project->scopes->where('status', \App\Models\ProjectScope::STATUS_QUOTED)->count();
        @endphp
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="metric-card">
                <span>Combined quoted</span>
                <strong>E{{ number_format($quotedTotal, 2) }}</strong>
                <p class="metric-foot">Across {{ $quotedCount }} of {{ $project->scopes->count() }} parts</p>
            </div>
            <div class="metric-card">
                <span>Awaiting quotation</span>
                <strong>{{ $project->scopes->count() - $quotedCount }}</strong>
                <p class="metric-foot">Departments still to respond</p>
            </div>
            <div class="metric-card">
                <span>Parts assigned</span>
                <strong>{{ $project->scopes->count() }}</strong>
                <p class="metric-foot">Departments on this project</p>
            </div>
        </dl>

        <table class="data-table mt-4">
            <thead><tr><th>Part</th><th>Department</th><th>Due</th><th>Status</th><th>Quotation</th><th class="text-right">Quoted</th><th></th></tr></thead>
            <tbody>
                @forelse($project->scopes as $scope)
                    <tr>
                        <td>{{ $scope->title }}</td>
                        <td>{{ $scope->department?->name ?? '—' }}</td>
                        <td>{{ $scope->due_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $scope->status === 'Quoted' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $scope->status }}</span>
                        </td>
                        <td>
                            @if(! $scope->quotation && \App\Services\DepartmentAccess::canViewSalesDocuments(auth()->user()) && auth()->user()->canDraftFinance())
                                <a class="link" href="{{ route('sales-quotations.create', ['scope' => $scope->id]) }}">Create quotation</a>
                            @elseif($scope->quotation && \App\Services\DepartmentAccess::canViewSalesDocuments(auth()->user()) && $scope->quotation->canBeViewedBy(auth()->user()))
                                <a class="link" href="{{ route('sales-quotations.show', $scope->quotation) }}">{{ $scope->quotation->quotation_number }}</a>
                            @else
                                -
                            @endif
                        </td>
                        <td class="text-right tabular-nums">{{ $scope->quotation ? 'E'.number_format((float) $scope->quotation->total, 2) : '—' }}</td>
                        <td class="text-right">
                            @if(auth()->user()->isBusinessAdmin() || auth()->user()->hasRole(\App\Models\User::ROLE_DIRECTOR))
                                <form method="POST" action="{{ route('project-scopes.destroy', $scope) }}" onsubmit="return confirm('Remove this scope?')">
                                    @csrf @method('DELETE')
                                    <button class="link text-rose-700" type="submit">Remove</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7"><p class="empty">No department parts yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>

        @if(auth()->user()->isBusinessAdmin() || auth()->user()->hasRole(\App\Models\User::ROLE_DIRECTOR))
            <form class="mt-5 grid gap-3 md:grid-cols-4" method="POST" action="{{ route('projects.scopes.store', $project) }}">
                @csrf
                <label><span class="label">Part of the project</span><input class="input" name="title" placeholder="e.g. Network cabling" required></label>
                <label><span class="label">Department</span>
                    <select class="input" name="department_id" required>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label><span class="label">Quotation due</span><input class="input" type="date" name="due_date"></label>
                <div class="flex items-end"><button class="btn-secondary w-full" type="submit">Assign department</button></div>
                <label class="md:col-span-4"><span class="label">Instructions</span><input class="input" name="instructions" placeholder="What they must quote for"></label>
            </form>
        @endif
    </section>

    @if($canAdminister)
        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Assigned to</h2>
                <span>{{ $project->assignee?->name ?? 'Unassigned' }}</span>
            </div>
            <form method="POST" action="{{ route('projects.assign', $project) }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <label class="min-w-64 flex-1">
                    <span class="label">Assignee</span>
                    <select class="input" name="assigned_to">
                        <option value="">Unassigned</option>
                        @foreach($staff as $person)
                            <option value="{{ $person->id }}" @selected((int) $project->assigned_to === $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="btn-primary" type="submit">Assign</button>
            </form>
        </section>

        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Attachments</h2>
                <span>{{ $project->documents->count() }}</span>
            </div>
            <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                <input type="hidden" name="module" value="project">
                <input type="hidden" name="record_id" value="{{ $project->id }}">
                <label class="min-w-64 flex-1"><span class="label">File</span><input class="input" type="file" name="document" required></label>
                <label class="min-w-56"><span class="label">Title (optional)</span><input class="input" name="title" maxlength="255"></label>
                <button class="btn-primary" type="submit">Attach</button>
            </form>

            @if($project->documents->isNotEmpty())
                <ul class="mt-4 space-y-2 text-sm">
                    @foreach($project->documents as $document)
                        <li class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                            <a class="link" href="{{ route('documents.download', $document) }}">{{ $document->title ?: $document->original_name }}</a>
                            <span class="text-xs text-neutral-500">
                                {{ $document->uploader?->name }} · {{ $document->created_at?->format('d M Y') }} · {{ number_format($document->size / 1024) }} KB
                            </span>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="empty mt-3">No attachments yet.</p>
            @endif
        </section>
    @endif
    @php
        $segments = $project->incomeSegments;
        $contractValue = (float) $project->contract_value;
        $received = (float) $segments->sum('paid_amount');
        $outstanding = max(0, $contractValue - $received);
        $receivedPct = $contractValue > 0 ? round($received / $contractValue * 100, 1) : 0;
    @endphp
    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Project income</h2>
            <span>Agreed E{{ number_format($contractValue, 2) }}</span>
        </div>

        <div class="mt-4 grid gap-4 sm:grid-cols-3">
            <div class="metric-card">
                <span>Received</span>
                <strong>E{{ number_format($received, 2) }}</strong>
                <p class="metric-foot">{{ $receivedPct }}% of the agreed value</p>
            </div>
            <div class="metric-card">
                <span>Yet to be paid</span>
                <strong>E{{ number_format($outstanding, 2) }}</strong>
                <p class="metric-foot">Outstanding on this project</p>
            </div>
            <div class="metric-card">
                <span>Payment segments</span>
                <strong>{{ $segments->count() }}</strong>
                <p class="metric-foot">Agreed splits</p>
            </div>
        </div>

        <div class="mt-4 h-2 w-full overflow-hidden rounded-full bg-neutral-100">
            <div class="h-full rounded-full bg-[#087aa5]" style="width: {{ min(100, $receivedPct) }}%"></div>
        </div>

        @if($segments->isNotEmpty())
            <div class="mt-4 overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr><th>Segment</th><th class="text-right">Share</th><th class="text-right">Amount</th><th>Due</th><th class="text-right">Paid</th><th class="text-right">Balance</th>@if($canAdminister && ! auth()->user()->isReadOnly())<th class="text-right">Record payment</th>@endif</tr>
                    </thead>
                    <tbody>
                        @foreach($segments as $segment)
                            <tr>
                                <td><strong>{{ $segment->label }}</strong>@if($segment->notes)<span class="block text-xs text-neutral-500">{{ $segment->notes }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ number_format((float) $segment->percentage, 2) }}%</td>
                                <td class="text-right tabular-nums">E{{ number_format((float) $segment->amount, 2) }}</td>
                                <td>{{ $segment->due_date?->format('d M Y') ?? '—' }}</td>
                                <td class="text-right tabular-nums">E{{ number_format((float) $segment->paid_amount, 2) }}@if($segment->paid_on)<span class="block text-xs text-neutral-500">{{ $segment->paid_on->format('d M Y') }}</span>@endif</td>
                                <td class="text-right tabular-nums {{ $segment->isPaid() ? 'text-emerald-700' : '' }}">E{{ number_format($segment->balance(), 2) }}</td>
                                @if($canAdminister && ! auth()->user()->isReadOnly())
                                    <td class="text-right">
                                        <div class="flex flex-wrap items-start justify-end gap-2">
                                            <form class="flex flex-wrap items-end justify-end gap-2" method="POST" action="{{ route('projects.income.payment', [$project, $segment]) }}">
                                                @csrf
                                                <input class="input w-28" type="number" step="0.01" min="0" max="{{ (float) $segment->amount }}" name="paid_amount" value="{{ (float) $segment->paid_amount }}" aria-label="Amount paid">
                                                <input class="input w-36" type="date" name="paid_on" value="{{ $segment->paid_on?->toDateString() ?? now()->toDateString() }}" aria-label="Paid on">
                                                <button class="btn-secondary" type="submit">Save</button>
                                            </form>
                                            <form method="POST" action="{{ route('projects.income.destroy', [$project, $segment]) }}" onsubmit="return confirm('Remove this income segment?')">
                                                @csrf @method('DELETE')
                                                <button class="link text-rose-700" type="submit">Remove</button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="empty mt-4">No income segments agreed yet.</p>
        @endif

        @if($canAdminister && ! auth()->user()->isReadOnly())
            <form class="mt-5 grid gap-3 md:grid-cols-5" method="POST" action="{{ route('projects.income.store', $project) }}">
                @csrf
                <label class="md:col-span-2"><span class="label">Segment</span><input class="input" name="label" required maxlength="160" placeholder="e.g. Deposit, Phase 1, Final"></label>
                <label><span class="label">Share (%)</span><input class="input" type="number" step="0.01" min="0" max="100" name="percentage" required></label>
                <label><span class="label">Amount (optional)</span><input class="input" type="number" step="0.01" min="0" name="amount" placeholder="Auto from %"></label>
                <label><span class="label">Due date</span><input class="input" type="date" name="due_date"></label>
                <div class="md:col-span-5 flex justify-end"><button class="btn-primary" type="submit">Add Income Segment</button></div>
            </form>
        @endif
    </section>

@endsection
