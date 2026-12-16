@extends('layouts.app')

@section('content')
    @php
        $countdownDueDate = $assignmentForUser?->due_date ?? $tenderProposal->latestAssignment?->due_date ?? $tenderProposal->closing_date;
        $countdownLabel = ($assignmentForUser?->due_date || $tenderProposal->latestAssignment?->due_date) ? 'Assignment Due Date' : 'Tender Due Date';
        $countdownTarget = $countdownDueDate?->copy()->endOfDay()->toIso8601String();
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $tenderProposal->tender_reference }} - {{ $tenderProposal->title }}</h1>
            <p class="page-subtitle">{{ $tenderProposal->status }} | due {{ $tenderProposal->closing_date->toDateString() }}</p>
        </div>
        <div class="flex gap-2">
            @if(auth()->user()->canManage())
                <a class="btn-secondary" href="{{ route('tender-proposals.edit', $tenderProposal) }}">Edit</a>
                @if(auth()->user()->canCoordinateTenders())
                <form method="POST" action="{{ route('tender-proposals.destroy', $tenderProposal) }}" onsubmit="return confirm('Delete this tender proposal?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn-danger" type="submit">Delete</button>
                </form>
                @endif
            @endif
        </div>
    </div>

    @if($countdownTarget)
        <section class="deadline-banner mt-6" data-countdown-target="{{ $countdownTarget }}">
            <div>
                <span class="deadline-kicker">{{ $countdownLabel }}</span>
                <strong>{{ $countdownDueDate->toFormattedDateString() }}</strong>
                <small>{{ $tenderProposal->status }} | {{ $tenderProposal->documents->count() }} documents</small>
            </div>
            <div class="deadline-countdown" aria-live="polite">
                <span data-countdown-value>Calculating...</span>
                <div class="deadline-countdown-grid">
                    <em><strong data-countdown-days>--</strong>Days</em>
                    <em><strong data-countdown-hours>--</strong>Hours</em>
                    <em><strong data-countdown-minutes>--</strong>Minutes</em>
                    <em><strong data-countdown-seconds>--</strong>Seconds</em>
                </div>
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="panel xl:col-span-2">
            <h2 class="section-title">Tender Brief</h2>
            <dl class="mt-4 grid gap-4 md:grid-cols-3">
                <div><dt class="label">Tender Due Date</dt><dd>{{ $tenderProposal->closing_date->toDateString() }}</dd></div>
                <div><dt class="label">Status</dt><dd>{{ $tenderProposal->status }}</dd></div>
                <div><dt class="label">Priority / Risk</dt><dd>{{ $tenderProposal->priority }} / {{ $tenderProposal->risk }}</dd></div>
                <div><dt class="label">Budget</dt><dd>{{ number_format((float) $tenderProposal->budget, 2) }}</dd></div>
                <div><dt class="label">Owner</dt><dd>{{ $tenderProposal->owner ?: 'Not set' }}</dd></div>
                <div><dt class="label">Documents</dt><dd>{{ $tenderProposal->documents->count() }}</dd></div>
                <div class="md:col-span-3">
                    <dt class="label">Progress</dt>
                    <dd>
                        <div class="progress-row">
                            <div class="progress-meta"><span>{{ $tenderProposal->progress_percent }}% complete</span></div>
                            <div class="progress-track"><i style="width: {{ $tenderProposal->progress_percent }}%; background: #087aa5"></i></div>
                        </div>
                    </dd>
                </div>
                <div class="md:col-span-3"><dt class="label">Brief Description</dt><dd class="whitespace-pre-line">{{ $tenderProposal->brief ?: 'No brief recorded.' }}</dd></div>
            </dl>

            <form class="mt-6 grid gap-3 rounded-md border border-zinc-200 bg-zinc-50 p-4 md:grid-cols-[150px_1fr_auto]" method="POST" action="{{ route('tender-proposals.progress', $tenderProposal) }}">
                @csrf
                <label>
                    <span class="label">Update Progress (%)</span>
                    <input class="input" type="number" name="progress_percent" min="0" max="100" value="{{ $tenderProposal->progress_percent }}">
                </label>
                @if(auth()->user()->canManage())
                    <label>
                        <span class="label">Status</span>
                        <select class="input" name="status">
                            @foreach(\App\Models\TenderProposal::STATUSES as $status)
                                <option value="{{ $status }}" @selected($tenderProposal->status === $status)>{{ $status }}</option>
                            @endforeach
                        </select>
                    </label>
                @else
                    <div></div>
                @endif
                <div class="flex items-end">
                    <button class="btn-secondary" type="submit">Save</button>
                </div>
            </form>
        </section>

        <section class="panel">
            <h2 class="section-title">Optional Dates</h2>
            <div class="mt-4 space-y-3">
                @forelse($tenderProposal->importantDates as $date)
                    <div class="rounded-md border border-zinc-200 p-3 text-sm">
                        <div class="font-medium">{{ $date->label }}</div>
                        <div class="text-zinc-500">{{ $date->due_date->toDateString() }}</div>
                        @if($date->notes)<div class="mt-1 text-zinc-600">{{ $date->notes }}</div>@endif
                    </div>
                @empty
                    <p class="empty">No optional dates.</p>
                @endforelse
            </div>
        </section>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-3">
        <section class="panel">
            <h2 class="section-title">Documents</h2>
            @if(auth()->user()->canManage())
                <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="module" value="tender_proposal">
                    <input type="hidden" name="record_id" value="{{ $tenderProposal->id }}">
                    <input type="hidden" name="category" value="{{ \App\Models\Document::CATEGORY_ORIGINAL_TENDER }}">
                    <input class="input" type="file" name="document" required>
                    <button class="btn-secondary w-full" type="submit">Upload Tender Document</button>
                </form>
            @endif
            <div class="mt-4">
                @include('documents.preview-card', ['documents' => $tenderProposal->documents])
            </div>
        </section>

        <section class="panel">
            <h2 class="section-title">Assignments</h2>
            <div class="mt-4 space-y-3">
                @forelse($tenderProposal->assignments as $assignment)
                    <div class="rounded-md border border-zinc-200 p-3 text-sm">
                        <div class="font-medium">{{ $assignment->department->name }} | {{ $assignment->assignee_name }}</div>
                        <div class="text-zinc-500">{{ $assignment->workflow_status }} | due {{ $assignment->due_date?->toDateString() ?? 'not set' }}</div>
                        @if($assignment->instructions)<div class="mt-1 text-zinc-600">{{ $assignment->instructions }}</div>@endif
                    </div>
                @empty
                    <p class="empty">No assignments yet.</p>
                @endforelse
            </div>
        </section>



        <section class="panel">
            <h2 class="section-title">Move Tender</h2>
            @if(auth()->user()->isBusinessAdmin() || auth()->user()->isDirector())
                <form method="POST" action="{{ route('tender-proposals.status', $tenderProposal) }}" class="mt-4 space-y-2">
                    @csrf
                    <select class="input" name="status">
                        @foreach(\App\Models\TenderProposal::STATUSES as $status)
                            <option value="{{ $status }}" @selected($tenderProposal->status === $status)>{{ $status }}</option>
                        @endforeach
                    </select>
                    <button class="btn-secondary w-full" type="submit">Update Status</button>
                </form>
                <p class="mt-2 text-xs text-neutral-500">Move it freely at any point; the attached documents travel with it.</p>
            @else
                <p class="mt-3 text-sm text-neutral-500">Only the Business Development Manager or a director may move a tender.</p>
            @endif
        </section>

        <section class="panel">
            <h2 class="section-title">Assign to a Department</h2>
            @if(auth()->user()->isBusinessAdmin() || auth()->user()->isDirector())
                <form method="POST" action="{{ route('tender-proposals.assign', $tenderProposal) }}" class="mt-4 space-y-2">
                    @csrf
                    <select class="input" name="department_id" required>
                        @foreach(\App\Models\Department::query()->orderBy('name')->get() as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                    <select class="input" name="assigned_user_id">
                        <option value="">Department queue (no single person)</option>
                        @foreach(\App\Models\User::query()->where('is_active', true)->orderBy('name')->get() as $person)
                            <option value="{{ $person->id }}">{{ $person->name }}</option>
                        @endforeach
                    </select>
                    <input class="input" type="date" name="due_date">
                    <textarea class="input min-h-16" name="instructions" placeholder="What they must produce"></textarea>
                    <button class="btn-secondary w-full" type="submit">Assign Tender</button>
                </form>
            @else
                <p class="mt-3 text-sm text-neutral-500">Only the Business Development Manager or a director may assign tenders.</p>
            @endif
        </section>

        <section class="panel">
            <h2 class="section-title">Share With</h2>
            @if(auth()->user()->isBusinessAdmin() || auth()->user()->isDirector())
                <form method="POST" action="{{ route('tender-proposals.share', $tenderProposal) }}" class="mt-4 space-y-2">
                    @csrf
                    <div class="max-h-40 overflow-y-auto rounded border border-neutral-200 p-2">
                        @foreach(\App\Models\User::query()->where('is_active', true)->orderBy('name')->get() as $person)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="user_ids[]" value="{{ $person->id }}"> {{ $person->name }}
                            </label>
                        @endforeach
                    </div>
                    <button class="btn-secondary w-full" type="submit">Share Selected</button>
                </form>
            @endif
            <ul class="mt-3 space-y-1 text-sm">
                @forelse($tenderProposal->shares as $share)
                    <li>{{ $share->user?->name }} <span class="text-xs text-neutral-500">| {{ $share->shared_at?->format('d M Y') }}</span></li>
                @empty
                    <li class="text-neutral-500">Not shared with anyone yet.</li>
                @endforelse
            </ul>
        </section>


        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Payments</h2>
                @if(auth()->user()->canAccessModule('finance_docs') && auth()->user()->canCreateInvoices())<a class="link text-sm" href="{{ route('invoices.create', ['source' => 'tender', 'source_id' => $tenderProposal->id]) }}">Bill a segment</a>@endif
            </div>
            @php
                $billed = (float) $tenderProposal->invoices->sum('total');
                $paid = (float) $tenderProposal->invoices->sum('amount_paid');
                $budget = (float) ($tenderProposal->budget ?? 0);
            @endphp
            <dl class="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div><dt class="label">Contract value</dt><dd class="font-semibold">E{{ number_format($budget, 2) }}</dd></div>
                <div><dt class="label">Invoiced</dt><dd class="font-semibold">E{{ number_format($billed, 2) }}</dd></div>
                <div><dt class="label">Paid</dt><dd class="font-semibold text-emerald-700">E{{ number_format($paid, 2) }}</dd></div>
                <div><dt class="label">Outstanding</dt><dd class="font-semibold {{ $billed - $paid > 0 ? 'text-rose-700' : '' }}">E{{ number_format(max(0, $billed - $paid), 2) }}</dd></div>
            </dl>
            <p class="mt-2 text-xs text-neutral-500">
                {{ $budget > 0 ? number_format(min(100, $billed / $budget * 100), 1) : 0 }}% of the contract billed.
            </p>
            <ul class="mt-3 space-y-1 text-sm">
                @forelse($tenderProposal->invoices as $invoice)
                    <li class="flex justify-between gap-2">
                        @if($invoice->canBeViewedBy(auth()->user()))<a class="link" href="{{ route('invoices.show', $invoice) }}">{{ $invoice->invoice_number }}</a>@endif
                        <span class="text-xs text-neutral-500">{{ $invoice->segment_label ?? '—' }}</span>
                        <strong class="tabular-nums">E{{ number_format((float) $invoice->total, 2) }}</strong>
                    </li>
                @empty
                    <li class="text-neutral-500">Nothing billed against this tender yet.</li>
                @endforelse
            </ul>
        </section>

        <section class="panel">
            <h2 class="section-title">Submit Response</h2>
            @if($assignmentForUser)
                <form method="POST" action="{{ route('submissions.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3">
                    @csrf
                    <input type="hidden" name="module" value="tender_proposal">
                    <input type="hidden" name="record_id" value="{{ $tenderProposal->id }}">
                    <input type="hidden" name="assignment_id" value="{{ $assignmentForUser->id }}">
                    <select class="input" name="status" required>
                        @foreach(\App\Models\Submission::STATUSES as $status)
                            <option value="{{ $status }}">{{ $status }}</option>
                        @endforeach
                    </select>
                    <textarea class="input min-h-24" name="notes" placeholder="Submission notes"></textarea>
                    <label><span class="label">Technical Proposal</span><input class="input" type="file" name="technical_document"></label>
                    <label><span class="label">Financial Proposal</span><input class="input" type="file" name="financial_document"></label>
                    <label><span class="label">Supporting Documents</span><input class="input" type="file" name="supporting_documents[]" multiple></label>
                    <button class="btn-primary w-full" type="submit">Submit Response</button>
                </form>
            @else
                <p class="empty">Only the assigned department can submit a response.</p>
            @endif
        </section>
    </div>

    <section class="panel mt-6">
        <h2 class="section-title">Submissions</h2>
        <div class="mt-4 space-y-3">
            @forelse($tenderProposal->submissions->sortByDesc('submitted_at') as $submission)
                <div class="rounded-md border border-zinc-200 p-3 text-sm">
                    <div class="font-medium">{{ $submission->department->name }} | {{ $submission->status }}</div>
                    <div class="text-zinc-500">Submitted by {{ $submission->submitter?->name ?? 'Unknown' }} | {{ $submission->submitted_at?->toDayDateTimeString() }}</div>
                    @if($submission->notes)<div class="mt-2 whitespace-pre-line text-zinc-700">{{ $submission->notes }}</div>@endif
                    <div class="mt-3 space-y-1">
                        @foreach($submission->documents as $document)
                            <a class="block link" href="{{ route('documents.download', $document) }}">{{ \App\Models\Document::CATEGORIES[$document->category] ?? 'Document' }} - {{ $document->original_name }}</a>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="empty">No submissions yet.</p>
            @endforelse
        </div>
    </section>
@endsection
