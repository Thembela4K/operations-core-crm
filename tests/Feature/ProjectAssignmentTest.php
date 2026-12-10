<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The Managing Director, directors and the Business Development Manager may
 * assign projects and attach papers to them.
 */
class ProjectAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_three_management_roles_assign_and_attach(): void
    {
        Storage::fake('local');
        $department = Department::query()->create(['slug' => 'admin', 'name' => 'Administration', 'is_active' => true]);

        foreach ([User::ROLE_MANAGING_DIRECTOR, User::ROLE_DIRECTOR, User::ROLE_BUSINESS_ADMIN] as $role) {
            $manager = $this->user($role.' person', strtolower(str_replace('_', '.', $role)).'.assign@example.com', $role, $department);
            $staff = $this->user('Officer '.$role, 'officer.'.strtolower($role).'@example.com', User::ROLE_DEPARTMENT_USER, $department);

            $project = Project::query()->create([
                'user_id' => $manager->id, 'created_by' => $manager->id,
                'department_id' => $department->id,
                'title' => 'Project for '.$role, 'status' => 'Planning',
            ]);

            $this->actingAs($manager)->post(route('projects.assign', $project), ['assigned_to' => $staff->id])
                ->assertRedirect();
            $this->assertSame($staff->id, $project->fresh()->assigned_to);

            $this->actingAs($manager)->post(route('documents.store'), [
                'module' => 'project',
                'record_id' => $project->id,
                'title' => 'Scope of work',
                'document' => UploadedFile::fake()->create('scope.pdf', 40, 'application/pdf'),
            ])->assertRedirect();

            $this->assertSame(1, $project->documents()->count());
        }
    }

    public function test_a_department_user_cannot_assign_a_project(): void
    {
        $department = Department::query()->create(['slug' => 'mis', 'name' => 'MIS', 'is_active' => true]);
        $officer = $this->user('Officer', 'officer.noassign@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $project = Project::query()->create([
            'user_id' => $officer->id, 'created_by' => $officer->id,
            'department_id' => $department->id, 'title' => 'Own project', 'status' => 'Planning',
        ]);

        $this->actingAs($officer)->post(route('projects.assign', $project), ['assigned_to' => $officer->id])
            ->assertForbidden();
        $this->assertNull($project->fresh()->assigned_to);
    }

    private function user(string $name, string $email, string $role, Department $department): User
    {
        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
