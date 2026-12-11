<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Policy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The policy library: written by Human Resources and Management, read and
 * acknowledged by everyone.
 */
class PolicyLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_and_management_write_policies(): void
    {
        foreach ([User::ROLE_HR, User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR] as $role) {
            $author = $this->user($role, str_replace('_', '.', $role).'.policy@example.com', $role);

            $this->actingAs($author)->post(route('policies.store'), [
                'title' => 'Leave policy for '.$role,
                'category' => 'Human Resources',
                'body' => 'Staff apply through the portal.',
                'status' => Policy::STATUS_PUBLISHED,
            ])->assertRedirect();

            $this->assertDatabaseHas('policies', ['title' => 'Leave policy for '.$role, 'status' => 'Published']);
        }
    }

    public function test_everyone_reads_and_acknowledges_but_not_everyone_writes(): void
    {
        $hr = $this->user('HR', 'hr.policy@example.com', User::ROLE_HR);
        $staff = $this->user('Officer', 'officer.policy@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($hr)->post(route('policies.store'), [
            'title' => 'Code of conduct',
            'category' => 'General',
            'body' => 'Be professional.',
            'status' => Policy::STATUS_PUBLISHED,
        ])->assertRedirect();

        $policy = Policy::query()->firstOrFail();

        // Staff may read it and acknowledge it.
        $this->actingAs($staff)->get(route('policies.index'))->assertOk()->assertSee('Code of conduct');
        $this->actingAs($staff)->post(route('policies.acknowledge', $policy))->assertRedirect();
        $this->assertSame(1, $policy->acknowledgements()->count());

        // But not write.
        $this->actingAs($staff)->post(route('policies.store'), [
            'title' => 'Sneaky', 'category' => 'General', 'body' => 'x', 'status' => 'Draft',
        ])->assertForbidden();
    }

    public function test_drafts_stay_hidden_from_staff(): void
    {
        $hr = $this->user('HR', 'hr.draft@example.com', User::ROLE_HR);
        $staff = $this->user('Officer', 'officer.draft@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($hr)->post(route('policies.store'), [
            'title' => 'Unfinished policy', 'category' => 'Finance', 'body' => 'WIP', 'status' => Policy::STATUS_DRAFT,
        ])->assertRedirect();

        $policy = Policy::query()->firstOrFail();

        $this->actingAs($staff)->get(route('policies.index'))->assertOk()->assertDontSee('Unfinished policy');
        $this->actingAs($staff)->get(route('policies.show', $policy))->assertNotFound();
        $this->actingAs($hr)->get(route('policies.show', $policy))->assertOk();
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administration', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
