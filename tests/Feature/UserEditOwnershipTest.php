<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nobody edits another person's account: not the admin, not a director.
 * Administrators may still add and remove accounts.
 */
class UserEditOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_director_cannot_edit_another_account(): void
    {
        $department = $this->department();
        $director = $this->user('Director', 'director.own@example.com', User::ROLE_DIRECTOR, $department);
        $target = $this->user('Front Desk', 'desk.own@example.com', User::ROLE_RECEPTION, $department);

        $this->actingAs($director)->get(route('users.edit', $target))->assertForbidden();
        $this->actingAs($director)->put(route('users.update', $target), ['name' => 'Hacked'])->assertForbidden();

        $this->assertNotSame('Hacked', $target->fresh()->name);
    }

    public function test_even_the_business_admin_cannot_edit_another_account(): void
    {
        $department = $this->department();
        $admin = $this->user('Admin', 'admin.own@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $target = $this->user('Officer', 'officer.own@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $this->actingAs($admin)->get(route('users.edit', $target))->assertForbidden();
        $this->actingAs($admin)->put(route('users.update', $target), ['name' => 'Changed'])->assertForbidden();

        $this->assertNotSame('Changed', $target->fresh()->name);
    }

    public function test_people_can_no_longer_edit_their_own_account(): void
    {
        $department = $this->department();
        $officer = $this->user('Officer', 'self.own@example.com', User::ROLE_DEPARTMENT_USER, $department);

        // Account details are Human Resources' work.
        $this->actingAs($officer)->get(route('users.edit', $officer))->assertForbidden();
    }

    public function test_human_resources_can_still_add_and_delete_accounts(): void
    {
        $department = $this->department();
        $admin = $this->user('HR', 'admin.add@example.com', User::ROLE_HR, $department);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'New Starter',
            'email' => 'new.starter.own@example.com',
            'role' => User::ROLE_DEPARTMENT_USER,
            'level' => User::LEVEL_OFFICER,
            'department_id' => $department->id,
            'password' => 'password12345',
        ])->assertRedirect();

        $created = User::query()->where('email', 'new.starter.own@example.com')->firstOrFail();

        $this->actingAs($admin)->delete(route('users.destroy', $created))->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $created->id]);
    }

    private function department(): Department
    {
        return Department::query()->create([
            'name' => 'MIS Department',
            'slug' => 'mis-department',
            'is_active' => true,
        ]);
    }

    private function user(string $name, string $email, string $role, Department $department): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
