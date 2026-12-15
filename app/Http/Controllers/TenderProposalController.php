<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Department;
use App\Models\Assignment;
use App\Models\TenderProposal;
use App\Models\TenderShare;
use App\Models\User;
use App\Services\Assistant\DocumentTextExtractor;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenderProposalController extends Controller
{
    public const DATE_TYPES = [
        'Site Visit',
        'Clarification Window',
    ];

    public function index(Request $request): View
    {
        $tenderProposals = TenderProposal::query()
            ->visibleTo($request->user())
            ->with(['latestAssignment.department'])
            ->withCount(['documents', 'submissions'])
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('tender_reference', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('brief', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('department_id') && $request->user()->canViewPortfolio(), fn ($query) => $query->whereHas('assignments', fn ($assignment) => $assignment->where('department_id', $request->integer('department_id'))))
            ->when($request->filled('workflow_status'), fn ($query) => $query->whereHas('assignments', fn ($assignment) => $assignment->where('workflow_status', $request->string('workflow_status'))))
            ->when($request->filled('assignment_state'), function ($query) use ($request): void {
                if ($request->string('assignment_state')->toString() === 'assigned') {
                    $query->has('assignments');
                } elseif ($request->string('assignment_state')->toString() === 'unassigned') {
                    $query->doesntHave('assignments');
                }
            })
            ->when($request->filled('deadline_window'), function ($query) use ($request): void {
                match ($request->string('deadline_window')->toString()) {
                    'overdue' => $query->whereDate('closing_date', '<', now()->toDateString()),
                    'today' => $query->whereDate('closing_date', now()->toDateString()),
                    'next_5' => $query->whereBetween('closing_date', [now()->toDateString(), now()->addDays(5)->toDateString()]),
                    'future' => $query->whereDate('closing_date', '>', now()->addDays(5)->toDateString()),
                    default => null,
                };
            })
            ->when($request->filled('date_from'), fn ($query) => $query->whereDate('closing_date', '>=', $request->date('date_from')->toDateString()))
            ->when($request->filled('date_to'), fn ($query) => $query->whereDate('closing_date', '<=', $request->date('date_to')->toDateString()))
            ->latest('closing_date')
            ->paginate(12)
            ->withQueryString();

        return view('tender_proposals.index', [
            'tenderProposals' => $tenderProposals,
            'statuses' => TenderProposal::STATUSES,
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
            'workflowStatuses' => Assignment::WORKFLOW_STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        // Tender coordination belongs to Business Development and Management.
        abort_unless($request->user()->canCoordinateTenders(), 403);

        return view('tender_proposals.create', [
            'tenderProposal' => new TenderProposal([
                'tender_reference' => $this->nextTenderReference(),
                'status' => 'Draft',
                'received_date' => now()->toDateString(),
                'closing_date' => now()->addMonth()->toDateString(),
            ]),
            'statuses' => TenderProposal::STATUSES,
            'dateTypes' => self::DATE_TYPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->canCoordinateTenders(), 403);

        $data = $this->validateTenderProposal($request);

        // Blank inputs arrive as null; fill them from the defaults rather than
        // writing nulls into columns such as owner.
        foreach ($this->defaultTenderProposalValues($request) as $key => $value) {
            if (blank($data[$key] ?? null)) {
                $data[$key] = $value;
            }
        }

        $assignment = $this->validateAssignment($request);
        $data['created_by'] = $request->user()->id;

        $tenderProposal = TenderProposal::query()->create($data);
        $this->syncImportantDates($request, $tenderProposal);
        $this->storeTenderDocument($request, $tenderProposal);

        if (filled($assignment['department_id'] ?? null)) {
            $this->assignTender($request, $tenderProposal, $assignment);
        }

        return redirect()->route('tender-proposals.show', $tenderProposal)
            ->with('success', filled($assignment['department_id'] ?? null)
                ? 'Tender created and assigned.'
                : 'Tender proposal created.');
    }

    public function show(Request $request, TenderProposal $tenderProposal): View
    {
        $this->authorizeTenderProposalAccess($request, $tenderProposal);
        $assignmentForUser = $this->assignmentForUser($request, $tenderProposal);
        $this->markAssignmentViewed($assignmentForUser);

        return view('tender_proposals.show', [
            'tenderProposal' => $tenderProposal->load([
                'latestAssignment.department',
                'assignments.department',
                'assignments.submissions',
                'importantDates',
                'documents.uploader',
                'emailLogs',
                'submissions.department',
                'submissions.submitter',
                'submissions.documents.uploader',
            ]),
            'assignmentForUser' => $assignmentForUser,
        ]);
    }

    public function edit(Request $request, TenderProposal $tenderProposal): View
    {
        $this->authorizeTenderProposalEditAccess($request, $tenderProposal);

        return view('tender_proposals.edit', [
            'tenderProposal' => $tenderProposal->load('importantDates'),
            'statuses' => TenderProposal::STATUSES,
            'dateTypes' => self::DATE_TYPES,
        ]);
    }

    public function update(Request $request, TenderProposal $tenderProposal): RedirectResponse
    {
        $this->authorizeTenderProposalEditAccess($request, $tenderProposal);

        if (! $request->user()->canManage()) {
            abort(403);
        }

        $data = $this->validateTenderProposal($request, $tenderProposal);

        $tenderProposal->update($data);
        $this->syncImportantDates($request, $tenderProposal);
        $this->storeTenderDocument($request, $tenderProposal);

        return redirect()->route('tender-proposals.show', $tenderProposal)
            ->with('success', 'Tender proposal updated.');
    }

    /**
     * Lets the people actually doing the work keep progress current.
     * Any user who can view the tender may update progress; only management
     * (super admin / reception) may change the status.
     */
    public function updateProgress(Request $request, TenderProposal $tenderProposal, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeTenderProposalAccess($request, $tenderProposal);

        $data = $request->validate([
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', Rule::in(TenderProposal::STATUSES)],
        ]);

        $updates = ['progress_percent' => (int) $data['progress_percent']];

        if (filled($data['status'] ?? null)) {
            if (! $request->user()->canManage()) {
                abort(403);
            }

            $updates['status'] = $data['status'];
        }

        $tenderProposal->update($updates);

        $audit->record(
            'tender_progress_updated',
            $tenderProposal,
            "Tender progress set to {$updates['progress_percent']}% for {$tenderProposal->title}.",
        );

        return back()->with('success', 'Tender progress updated.');
    }

    public function destroy(Request $request, TenderProposal $tenderProposal): RedirectResponse
    {
        if (! $request->user()->canManage()) {
            abort(403);
        }

        $tenderProposal->delete();

        return redirect()->route('tender-proposals.index')->with('success', 'Tender proposal deleted.');
    }

    private function validateTenderProposal(Request $request, ?TenderProposal $tenderProposal = null): array
    {
        $request->validate([
            'important_dates' => ['nullable', 'array'],
            'important_dates.*.label' => ['nullable', Rule::in(self::DATE_TYPES)],
            'important_dates.*.due_date' => ['nullable', 'date'],
            'important_dates.*.notes' => ['nullable', 'string'],
            'tender_document' => [$tenderProposal ? 'nullable' : 'required', 'file', 'max:20480'],
        ]);

        return $request->validate([
            'tender_reference' => ['required', 'string', 'max:40', Rule::unique('tender_proposals', 'tender_reference')->ignore($tenderProposal)],
            'title' => ['required', 'string', 'max:255'],
            'procurement_type' => ['nullable', Rule::in(TenderProposal::PROCUREMENT_TYPES)],
            'notice_source' => ['nullable', Rule::in(TenderProposal::NOTICE_SOURCES)],
            'closing_date' => ['required', 'date'],
            'brief' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(TenderProposal::STATUSES)],
            'priority' => ['nullable', Rule::in(TenderProposal::PRIORITIES)],
            'risk' => ['nullable', Rule::in(TenderProposal::RISKS)],
            'rating' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'owner' => ['nullable', 'string', 'max:255'],
            'owner_email' => ['nullable', 'email', 'max:255'],
            'received_date' => ['nullable', 'date'],
        ]);
    }

    private function syncImportantDates(Request $request, TenderProposal $tenderProposal): void
    {
        $tenderProposal->importantDates()->delete();
        $rowsByLabel = collect($request->input('important_dates', []))
            ->filter(fn (array $row): bool => filled($row['label'] ?? null))
            ->keyBy('label');

        foreach (self::DATE_TYPES as $dateType) {
            $row = $rowsByLabel->get($dateType);

            if (! $row || blank($row['due_date'] ?? null)) {
                continue;
            }

            $tenderProposal->importantDates()->create([
                'label' => $dateType,
                'due_date' => $row['due_date'],
                'notes' => filled($row['notes'] ?? null) ? trim((string) $row['notes']) : null,
            ]);
        }
    }

    private function storeTenderDocument(Request $request, TenderProposal $tenderProposal): void
    {
        if (! $request->hasFile('tender_document')) {
            return;
        }

        $file = $request->file('tender_document');
        $path = $file->store("documents/tender_proposal/{$tenderProposal->id}");

        $document = $tenderProposal->documents()->create([
            'category' => Document::CATEGORY_ORIGINAL_TENDER,
            'original_name' => $file->getClientOriginalName(),
            'stored_name' => basename($path),
            'path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ]);

        app(DocumentTextExtractor::class)->index($document);
    }

    private function defaultTenderProposalValues(Request $request): array
    {
        return [
            'owner' => $request->user()->name,
            'owner_email' => $request->user()->email,
            'status' => 'Draft',
            'priority' => 'Medium',
            'rating' => 0,
            'risk' => 'Medium',
            'progress_percent' => 0,
            'budget' => 0,
            'received_date' => now()->toDateString(),
        ];
    }

    private function authorizeTenderProposalAccess(Request $request, TenderProposal $tenderProposal): void
    {
        if ($request->user()->canViewPortfolio()) {
            return;
        }

        $assigned = $tenderProposal->assignments()->where('department_id', $request->user()->department_id)->exists();
        $shared = $tenderProposal->shares()->where('user_id', $request->user()->id)->exists();

        if (! $assigned && ! $shared) {
            abort(403);
        }
    }

    private function authorizeTenderProposalEditAccess(Request $request, TenderProposal $tenderProposal): void
    {
        if ($request->user()->canManage()) {
            return;
        }

        abort(403);
    }

    private function assignmentForUser(Request $request, TenderProposal $tenderProposal)
    {
        if ($request->user()->canViewPortfolio()) {
            return null;
        }

        return $tenderProposal->assignments()
            ->where('department_id', $request->user()->department_id)
            ->latest()
            ->first();
    }

    private function markAssignmentViewed($assignment): void
    {
        if (! $assignment) {
            return;
        }

        $assignment->update([
            'read_at' => $assignment->read_at ?? now(),
            'viewed_at' => now(),
            'workflow_status' => $assignment->workflow_status === 'Assigned' ? 'In Progress' : $assignment->workflow_status,
        ]);
    }

    private function nextTenderReference(): string
    {
        $lastCode = TenderProposal::query()
            ->where('tender_reference', 'like', 'TDR-%')
            ->orderByDesc('id')
            ->value('tender_reference');

        $number = $lastCode ? ((int) substr($lastCode, 4)) + 1 : 1;

        return sprintf('TDR-%03d', $number);
    }

    /**
     * The business admin assigns a tender to a department (and optionally a person).
     */
    public function assign(Request $request, TenderProposal $tenderProposal, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'assigned_user_id' => ['nullable', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->assignTender($request, $tenderProposal, $data);

        $audit->record('tender_assigned', $tenderProposal, 'Tender assigned.');

        return back()->with('success', 'Tender assigned.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assignTender(Request $request, TenderProposal $tenderProposal, array $data): void
    {
        $department = Department::query()->findOrFail($data['department_id']);
        $user = isset($data['assigned_user_id']) ? User::query()->find($data['assigned_user_id']) : null;

        $tenderProposal->assignments()->create([
            'assignable_type' => TenderProposal::class,
            'assignable_id' => $tenderProposal->id,
            'department_id' => $department->id,
            'assigned_user_id' => $user?->id,
            'assignee_name' => $user?->name ?? $department->name,
            'assignee_email' => $user?->email ?? ($department->email ?? ''),
            'status' => 'Assigned',
            'workflow_status' => 'Assigned',
            'assigned_at' => now(),
            'due_date' => $data['due_date'] ?? null,
            'instructions' => $data['instructions'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        if ($tenderProposal->status === 'Draft') {
            $tenderProposal->update(['status' => 'Assigned']);
        }
    }

    /**
     * The business admin decides who the finished documents are shared with.
     */
    public function share(Request $request, TenderProposal $tenderProposal, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        foreach ($data['user_ids'] as $userId) {
            TenderShare::query()->firstOrCreate(
                ['tender_proposal_id' => $tenderProposal->id, 'user_id' => $userId],
                ['shared_by' => $request->user()->id, 'shared_at' => now()],
            );
        }

        $audit->record('tender_shared', $tenderProposal, 'Tender shared with '.count($data['user_ids']).' employee(s).');

        return back()->with('success', 'Tender shared.');
    }

    private function authorizeAdmin(Request $request): void
    {
        if (! $request->user()->isBusinessAdmin() && ! $request->user()->isDirector()) {
            abort(403);
        }
    }


    /**
     * The business admin moves the tender along freely — no approve/fail gate.
     */
    public function moveStatus(Request $request, TenderProposal $tenderProposal, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', TenderProposal::STATUSES)],
        ]);

        $tenderProposal->update(['status' => $data['status']]);

        $audit->record('tender_status', $tenderProposal, "Tender moved to {$data['status']}.");

        return back()->with('success', 'Tender status updated.');
    }


    /**
     * @return array<string, mixed>
     */
    private function validateAssignment(Request $request): array
    {
        return $request->validate([
            'department_id' => ['nullable', 'exists:departments,id'],
            'assigned_user_id' => ['nullable', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'instructions' => ['nullable', 'string', 'max:2000'],
        ]);
    }


    /**
     * Track record: every submitted tender with its outcome (won, lost or
     * still awaiting a decision), and the totals behind them.
     */
    public function trackRecord(Request $request): View
    {
        abort_unless($request->user()->canCoordinateTenders() || $request->user()->canViewPortfolio(), 403);

        $outcome = $request->string('outcome')->toString();

        $tenders = \App\Models\TenderProposal::query()
            ->submitted()
            ->when($outcome === 'Won' || $outcome === 'Lost', fn ($query) => $query->where('outcome', $outcome))
            ->when($outcome === 'Pending', fn ($query) => $query->whereNull('outcome'))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('tender_reference', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%");
                });
            })
            ->orderByDesc('outcome_date')
            ->orderByDesc('closing_date')
            ->get();

        $all = \App\Models\TenderProposal::query()->submitted()->get();
        $won = $all->where('outcome', 'Won');
        $lost = $all->where('outcome', 'Lost');
        $decided = $won->count() + $lost->count();

        return view('tender_proposals.track-record', [
            'tenders' => $tenders,
            'outcome' => $outcome,
            'totals' => [
                'submitted' => $all->count(),
                'won' => $won->count(),
                'lost' => $lost->count(),
                'pending' => $all->whereNull('outcome')->count(),
                'win_rate' => $decided > 0 ? round($won->count() / $decided * 100) : null,
                'won_value' => (float) $won->sum('budget'),
            ],
        ]);
    }

    /** Record the outcome of a submitted tender. */
    public function recordOutcome(Request $request, TenderProposal $tenderProposal): RedirectResponse
    {
        abort_unless($request->user()->canCoordinateTenders(), 403);

        $data = $request->validate([
            'outcome' => ['required', 'in:'.implode(',', \App\Models\TenderProposal::OUTCOMES)],
            'outcome_date' => ['nullable', 'date'],
        ]);

        $tenderProposal->update([
            'outcome' => $data['outcome'],
            'outcome_date' => $data['outcome_date'] ?? now()->toDateString(),
        ]);

        return back()->with('success', 'Tender marked as '.$data['outcome'].'.');
    }

}