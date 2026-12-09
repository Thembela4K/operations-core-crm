<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Project;
use App\Models\ProjectScope;
use App\Models\SalesQuotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProjectScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_business_admin_splits_a_project_between_departments(): void
    {
        $admin = $this->user('Admin', 'admin.scope@example.com', User::ROLE_BUSINESS_ADMIN);
        $it = Department::query()->create(['name' => 'IT Department', 'slug' => 'it-department', 'is_active' => true, 'is_it_department' => true]);
        $gis = Department::query()->create(['name' => 'GIS Department', 'slug' => 'gis-department', 'is_active' => true]);

        $project = Project::query()->create([
            'title' => 'Municipal rollout', 'name' => 'Municipal rollout', 'user_id' => $admin->id,
            'status' => 'Active', 'progress_percent' => 0, 'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('projects.scopes.store', $project), [
            'department_id' => $it->id, 'title' => 'Cabling and racks', 'due_date' => '2026-12-20',
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('projects.scopes.store', $project), [
            'department_id' => $gis->id, 'title' => 'Mapping and survey',
        ])->assertRedirect();

        $this->assertSame(2, $project->scopes()->count());
        $this->assertSame('Cabling and racks', $project->scopes()->where('department_id', $it->id)->first()->title);
    }

    public function test_a_department_quotation_closes_its_scope(): void
    {
        $admin = $this->user('Admin', 'admin.scope2@example.com', User::ROLE_BUSINESS_ADMIN);
        $department = Department::query()->create(['name' => 'MIS Department', 'slug' => 'mis-dept', 'is_active' => true]);

        $project = Project::query()->create([
            'title' => 'Portal build', 'name' => 'Portal build', 'user_id' => $admin->id,
            'status' => 'Active', 'progress_percent' => 0, 'created_by' => $admin->id,
        ]);

        $scope = ProjectScope::query()->create([
            'project_id' => $project->id, 'department_id' => $department->id,
            'title' => 'Discovery phase', 'status' => 'Pending', 'created_by' => $admin->id,
        ]);

        $client = \App\Models\Client::query()->create(['client_code' => 'CL-77', 'name' => 'Council', 'is_active' => true]);

        $this->actingAs($admin)->post(route('sales-quotations.store'), [
            'client_id' => $client->id,
            'department_id' => $department->id,
            'title' => 'Discovery phase',
            'status' => SalesQuotation::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'scope_id' => $scope->id,
            'items' => [['description' => 'Workshop', 'quantity' => 1, 'unit_price' => 5000, 'taxable' => 1]],
        ])->assertRedirect();

        $scope->refresh();
        $this->assertSame('Quoted', $scope->status);
        $this->assertNotNull($scope->sales_quotation_id);
    }


    public function test_a_department_user_sees_their_open_parts_and_the_admin_sees_the_total(): void
    {
        $admin = $this->user('Admin', 'admin.dash@example.com', User::ROLE_BUSINESS_ADMIN);
        $department = Department::query()->create(['name' => 'MIS Department', 'slug' => 'mis-dash', 'is_active' => true]);
        $officer = User::query()->create([
            'name' => 'Officer', 'email' => 'officer.dash@example.com', 'password' => 'password',
            'role' => User::ROLE_DEPARTMENT_USER, 'level' => User::LEVEL_OFFICER,
            'department_id' => $department->id, 'is_active' => true,
        ]);

        $project = Project::query()->create([
            'title' => 'City portal', 'name' => 'City portal', 'user_id' => $admin->id,
            'status' => 'Active', 'progress_percent' => 0, 'created_by' => $admin->id,
        ]);

        $scope = ProjectScope::query()->create([
            'project_id' => $project->id, 'department_id' => $department->id,
            'title' => 'Content migration', 'status' => 'Pending', 'created_by' => $admin->id,
        ]);

        // The department user is prompted on their own dashboard.
        $this->actingAs($officer)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Project parts to quote')
            ->assertSee('Content migration');

        // The admin's project page consolidates the parts.
        $this->actingAs($admin)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Combined quoted')
            ->assertSee('Awaiting quotation');

        $this->assertNull($scope->fresh()->sales_quotation_id);
    }
    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'admin-reception'], ['name' => 'Admin (Reception)', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
