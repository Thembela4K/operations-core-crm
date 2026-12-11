<?php

namespace App\Http\Controllers;

use App\Models\Policy;
use App\Models\PolicyAcknowledgement;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The policy library. Everyone reads and acknowledges; Human Resources and
 * Management write.
 */
class PolicyController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $canManage = $user->canManagePolicies();

        $policies = Policy::query()
            ->with(['author', 'acknowledgements'])
            ->when(! $canManage, fn ($query) => $query->published())
            ->when($request->filled('category'), fn ($query) => $query->where('category', $request->string('category')->toString()))
            ->orderByDesc('published_at')
            ->orderBy('title')
            ->get();

        return view('policies.index', [
            'policies' => $policies,
            'canManage' => $canManage,
            'categories' => Policy::CATEGORIES,
        ]);
    }

    public function show(Request $request, Policy $policy): View
    {
        $user = $request->user();
        abort_unless($policy->isPublished() || $user->canManagePolicies(), 404);

        $policy->load(['author', 'acknowledgements.user']);

        return view('policies.show', [
            'policy' => $policy,
            'canManage' => $user->canManagePolicies(),
            'acknowledged' => $policy->acknowledgedBy($user),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->canManagePolicies(), 403);

        return view('policies.form', ['policy' => new Policy, 'categories' => Policy::CATEGORIES]);
    }

    public function store(Request $request, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->canManagePolicies(), 403);

        $data = $this->validated($request);
        $policy = Policy::query()->create($data + [
            'created_by' => $request->user()->id,
            'published_at' => $data['status'] === Policy::STATUS_PUBLISHED ? now() : null,
        ]);

        $audit->record('policy_created', $policy, "Policy created: {$policy->title}.");

        return redirect()->route('policies.show', $policy)->with('success', 'Policy saved.');
    }

    public function edit(Request $request, Policy $policy): View
    {
        abort_unless($request->user()->canManagePolicies(), 403);

        return view('policies.form', ['policy' => $policy, 'categories' => Policy::CATEGORIES]);
    }

    public function update(Request $request, Policy $policy, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->canManagePolicies(), 403);

        $data = $this->validated($request);
        $policy->update($data + [
            'updated_by' => $request->user()->id,
            'published_at' => $data['status'] === Policy::STATUS_PUBLISHED ? ($policy->published_at ?? now()) : null,
        ]);

        $audit->record('policy_updated', $policy, "Policy updated: {$policy->title}.");

        return redirect()->route('policies.show', $policy)->with('success', 'Policy updated.');
    }

    public function acknowledge(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($policy->isPublished(), 404);

        PolicyAcknowledgement::query()->firstOrCreate(
            ['policy_id' => $policy->id, 'user_id' => $request->user()->id],
            ['acknowledged_at' => now()],
        );

        return back()->with('success', 'Thank you — your acknowledgement is recorded.');
    }

    public function destroy(Request $request, Policy $policy, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->canManagePolicies(), 403);

        $audit->record('policy_deleted', $policy, "Policy deleted: {$policy->title}.");
        $policy->delete();

        return redirect()->route('policies.index')->with('success', 'Policy removed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'reference' => ['nullable', 'string', 'max:60'],
            'category' => ['required', 'in:'.implode(',', Policy::CATEGORIES)],
            'body' => ['required', 'string', 'max:20000'],
            'status' => ['required', 'in:'.implode(',', Policy::STATUSES)],
        ]);
    }
}
