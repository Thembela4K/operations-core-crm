<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectScope;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The business admin splits a project into department scopes, and each
 * department quotes its own part.
 */
class ProjectScopeController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeAdmin($request);

        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'title' => ['required', 'string', 'max:180'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $project->scopes()->create($data + [
            'status' => ProjectScope::STATUS_PENDING ?? 'Pending',
            'created_by' => $request->user()->id,
        ]);

        return back()->with('success', 'Department scope added.');
    }

    public function destroy(Request $request, ProjectScope $scope): RedirectResponse
    {
        $this->authorizeAdmin($request);
        $scope->delete();

        return back()->with('success', 'Scope removed.');
    }

    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();

        if (! $user->isBusinessAdmin() && ! $user->hasRole(User::ROLE_DIRECTOR)) {
            abort(403);
        }
    }
}
