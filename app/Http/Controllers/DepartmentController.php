<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    public function index(): View
    {
        return view('admin.departments.index', [
            'departments' => Department::query()
                ->withCount(['users', 'assignments', 'staffMembers'])
                ->orderBy('name')
                ->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        abort_if($request->user()->isReadOnly(), 403);
        return view('admin.departments.create', ['department' => new Department(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $department = Department::query()->create($this->validated($request));
        $this->syncStaffMembers($request, $department);

        return redirect()->route('departments.index')->with('success', 'Department created.');
    }

    public function show(Request $request, Department $department): RedirectResponse
    {
        if ($request->user()->isReadOnly()) {
            return redirect()->route('departments.index');
        }

        return redirect()->route('departments.edit', $department);
    }

    public function edit(Request $request, Department $department): View
    {
        abort_if($request->user()->isReadOnly(), 403);
        return view('admin.departments.edit', ['department' => $department->load('staffMembers')]);
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $department->update($this->validated($request, $department));
        $this->syncStaffMembers($request, $department);

        return redirect()->route('departments.index')->with('success', 'Department updated.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        if ($department->users()->exists() || $department->assignments()->exists()) {
            return back()->with('warning', 'Departments with users or assignments should be disabled instead of deleted.');
        }

        $department->delete();

        return redirect()->route('departments.index')->with('success', 'Department deleted.');
    }

    private function validated(Request $request, ?Department $department = null): array
    {
        $slug = Str::slug($request->string('name')->toString());
        $request->merge(['slug' => $slug]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('departments', 'name')->ignore($department)],
            'slug' => [Rule::unique('departments', 'slug')->ignore($department)],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'staff_members' => ['nullable', 'array'],
            'staff_members.*.name' => ['nullable', 'string', 'max:255'],
            'staff_members.*.email' => ['nullable', 'email', 'max:255'],
            'staff_members.*.is_active' => ['nullable', 'boolean'],
        ]);

        return [
            'name' => $data['name'],
            'slug' => $data['slug'],
            'email' => $data['email'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function syncStaffMembers(Request $request, Department $department): void
    {
        $department->staffMembers()->delete();

        foreach ($request->input('staff_members', []) as $row) {
            if (blank($row['name'] ?? null)) {
                continue;
            }

            $department->staffMembers()->create([
                'name' => trim((string) $row['name']),
                'email' => filled($row['email'] ?? null) ? trim((string) $row['email']) : null,
                'is_active' => (bool) ($row['is_active'] ?? false),
            ]);
        }
    }
}
