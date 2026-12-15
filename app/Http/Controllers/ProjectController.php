<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = Project::query()
            ->visibleTo($user)
            ->with(['user', 'department'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when(
                $request->filled('user_id') && $user->canViewAllProjects(),
                fn ($q) => $q->where('user_id', $request->integer('user_id'))
            )
            ->when(
                $request->filled('department_id') && $user->canViewAllProjects(),
                fn ($q) => $q->where('department_id', $request->integer('department_id'))
            )
            ->when($request->filled('q'), function ($q) use ($request): void {
                $term = '%'.$request->string('q').'%';
                $q->where(fn ($inner) => $inner
                    ->where('title', 'like', $term)
                    ->orWhere('comment', 'like', $term));
            });

        $metrics = (clone $query)->get();

        $projects = $query
            ->orderBy('user_id')
            ->latest('created_at')
            ->paginate(15)
            ->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'grouped' => $projects->getCollection()->groupBy('user_id'),
            'metrics' => [
                'total' => $metrics->count(),
                'open' => $metrics->filter(fn (Project $project): bool => ! $project->isClosed())->count(),
                'completed' => $metrics->where('status', Project::STATUS_COMPLETED)->count(),
                'average' => $metrics->isNotEmpty() ? round($metrics->avg('progress_percent')) : 0,
            ],
            'statuses' => Project::STATUSES,
            'users' => $user->canViewAllProjects()
                ? User::query()->where('is_active', true)->orderBy('name')->get()
                : collect(),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
            'canViewAll' => $user->canViewAllProjects(),
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();

        return view('projects.form', [
            'project' => new Project([
                'status' => Project::STATUS_NOT_STARTED,
                'progress_percent' => 0,
                'planned_date' => now()->toDateString(),
                'by_whom' => $user->name,
                'time_frame' => '1 Day',
            ]),
            'statuses' => Project::STATUSES,
            'users' => $user->canAdministerProjects()
                ? User::query()->where('is_active', true)->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        $data = $this->validated($request);
        $owner = $this->resolveOwner($request, $data);

        $attributes = $this->attributes($data, $owner);
        $attributes['created_by'] = $request->user()->id;
        $attributes['completed_at'] = $this->completedStamp($attributes['status'], null);

        $project = Project::query()->create($attributes);
        $audit->record('project_created', $project, "Project created for {$owner->name}: {$project->title}.");

        return redirect()
            ->route('projects.show', $project)
            ->with('success', 'Project added.');
    }

    public function show(Request $request, Project $project): View
    {
        $this->authorizeView($request, $project);

        $project->load(['user', 'department', 'creator', 'assignee', 'scopes.department', 'scopes.quotation', 'documents.uploader', 'incomeSegments']);

        return view('projects.show', [
            'departments' => \App\Models\Department::query()->where('is_active', true)->orderBy('name')->get(),
            'project' => $project,
            'canEdit' => $this->canEdit($request->user(), $project),
            'canAdminister' => $request->user()->canAdministerProjects(),
            'staff' => $request->user()->canAdministerProjects()
                ? User::query()->where('is_active', true)->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function edit(Request $request, Project $project): View
    {
        $this->authorizeEdit($request, $project);

        return view('projects.form', [
            'project' => $project,
            'statuses' => Project::STATUSES,
            'users' => $request->user()->canAdministerProjects()
                ? User::query()->where('is_active', true)->orderBy('name')->get()
                : collect(),
        ]);
    }

    public function update(Request $request, Project $project, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeEdit($request, $project);

        $data = $this->validated($request);
        $owner = $this->resolveOwner($request, $data);

        $attributes = $this->attributes($data, $owner);
        $attributes['completed_at'] = $this->completedStamp($attributes['status'], $project->completed_at);

        $project->update($attributes);

        $audit->record('project_updated', $project, "Project updated: {$project->title}.");

        return redirect()
            ->route('projects.show', $project)
            ->with('success', 'Project updated.');
    }

    public function destroy(Request $request, Project $project, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeEdit($request, $project);

        $audit->record('project_deleted', $project, "Project deleted: {$project->title}.");
        $project->delete();

        return redirect()
            ->route('projects.index')
            ->with('success', 'Project deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    /** Add an agreed income split to a project. */
    public function storeIncomeSegment(Request $request, Project $project, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeView($request, $project);
        abort_unless($request->user()->canAdministerProjects(), 403);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:160'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        // An amount may be given directly; otherwise it is the agreed share of
        // the contract value.
        $amount = isset($data['amount']) && $data['amount'] !== null
            ? round((float) $data['amount'], 2)
            : round((float) $project->contract_value * (float) $data['percentage'] / 100, 2);

        $project->incomeSegments()->create($data + ['amount' => $amount, 'paid_amount' => 0]);
        $audit->record('project_income_segment_added', $project, "Income segment '{$data['label']}' added to project: {$project->title}.");

        return back()->with('success', 'Income segment added.');
    }

    /** Record money received against an income segment. */
    public function recordSegmentPayment(Request $request, Project $project, \App\Models\ProjectIncomeSegment $segment, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeView($request, $project);
        abort_unless($request->user()->canAdministerProjects(), 403);
        abort_unless($segment->project_id === $project->id, 404);

        $data = $request->validate([
            'paid_amount' => ['required', 'numeric', 'min:0', 'max:'.(float) $segment->amount],
            'paid_on' => ['nullable', 'date'],
        ]);

        $segment->update([
            'paid_amount' => round((float) $data['paid_amount'], 2),
            'paid_on' => $data['paid_on'] ?? now()->toDateString(),
        ]);
        $audit->record('project_income_received', $project, "E".number_format((float) $data['paid_amount'], 2)." received for '{$segment->label}' on {$project->title}.");

        return back()->with('success', 'Payment recorded.');
    }

    public function destroyIncomeSegment(Request $request, Project $project, \App\Models\ProjectIncomeSegment $segment, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeView($request, $project);
        abort_unless($request->user()->canAdministerProjects(), 403);
        abort_unless($segment->project_id === $project->id, 404);

        $segment->delete();
        $audit->record('project_income_segment_removed', $project, "Income segment removed from project: {$project->title}.");

        return back()->with('success', 'Income segment removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::in(Project::STATUSES)],
            'contract_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999999.99'],
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'planned_date' => ['nullable', 'date'],
            'by_whom' => ['nullable', 'string', 'max:255'],
            'time_frame' => ['nullable', 'string', 'max:60'],
            'started_on' => ['nullable', 'date'],
            'target_date' => ['nullable', 'date', 'after_or_equal:started_on'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveOwner(Request $request, array $data): User
    {
        $actor = $request->user();

        if (! empty($data['user_id']) && (int) $data['user_id'] !== $actor->id) {
            if (! $actor->canAdministerProjects()) {
                abort(403);
            }

            return User::query()->findOrFail((int) $data['user_id']);
        }

        return $actor;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data, User $owner): array
    {
        $status = (string) $data['status'];
        $progress = (int) $data['progress_percent'];

        // Completing a project means 100%.
        if ($status === Project::STATUS_COMPLETED) {
            $progress = 100;
        }

        return [
            'user_id' => $owner->id,
            'department_id' => $owner->department_id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => $status,
            'progress_percent' => $progress,
            'comment' => $data['comment'] ?? null,
            'planned_date' => $data['planned_date'] ?? null,
            'by_whom' => $data['by_whom'] ?? null,
            'time_frame' => $data['time_frame'] ?? null,
            'started_on' => $data['started_on'] ?? null,
            'target_date' => $data['target_date'] ?? null,
        ];
    }

    /**
     * Keeps the original completion time when a closed project is re-saved,
     * and clears it when the project is reopened.
     */
    private function completedStamp(string $status, mixed $existing): mixed
    {
        if (! in_array($status, Project::CLOSED_STATUSES, true)) {
            return null;
        }

        return $existing ?? now();
    }

    private function authorizeView(Request $request, Project $project): void
    {
        $user = $request->user();

        $sameDepartment = $user->department_id !== null
            && $project->department_id === $user->department_id;

        abort_unless(
            $user->seesAllDepartments()
            || $project->user_id === $user->id
            || ($user->canViewDepartmentRecords() && $sameDepartment),
            403,
        );
    }

    private function authorizeEdit(Request $request, Project $project): void
    {
        abort_unless($this->canEdit($request->user(), $project), 403);
    }


    /**
     * Assign the project to a member of staff. Management roles only.
     */
    public function assign(Request $request, Project $project, AuditLogService $audit): RedirectResponse
    {
        $this->authorizeView($request, $project);
        abort_unless($request->user()->canAdministerProjects(), 403);

        $data = $request->validate(['assigned_to' => ['nullable', 'exists:users,id']]);

        $project->update(['assigned_to' => $data['assigned_to'] ?: null]);
        $audit->record('project_assigned', $project, 'Project assigned to '.($project->fresh()->assignee?->name ?? 'nobody').'.');

        return back()->with('success', 'Project assigned.');
    }

    private function canEdit(User $user, Project $project): bool
    {
        return $project->user_id === $user->id || $user->canAdministerProjects();
    }
}
