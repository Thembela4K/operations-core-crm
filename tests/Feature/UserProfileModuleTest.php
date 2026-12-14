<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * User Profile: a read-only module every member of staff can open for their own
 * record. Editing stays with Human Resources.
 */
class UserProfileModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_read_their_own_profile(): void
    {
        $officer = $this->user('Officer', 'officer.read@example.com', User::ROLE_DEPARTMENT_USER);
        UserProfile::query()->create([
            'user_id' => $officer->id,
            'phone' => '(+268) 7600 1111',
            'personal_email' => 'officer.personal@example.com',
            'city' => 'Manzini',
            'bank_name' => 'Nedbank',
        ]);

        $this->actingAs($officer)->get(route('user-profile.index'))
            ->assertOk()
            ->assertSee('User Profile')
            ->assertSee('(+268) 7600 1111')
            ->assertSee('Manzini')
            ->assertSee('Nedbank')
            ->assertDontSee('Save Information')
            ->assertDontSee('name="phone"', false);

        // The editable page stays out of reach.
        $this->actingAs($officer)->get(route('profile.information'))->assertForbidden();
        $this->actingAs($officer)->put(route('profile.information.update'), ['phone' => '1'])->assertForbidden();
    }

    public function test_a_user_only_ever_sees_their_own_profile(): void
    {
        $officer = $this->user('Officer', 'officer.own@example.com', User::ROLE_DEPARTMENT_USER);
        $other = $this->user('Other', 'other.own@example.com', User::ROLE_DEPARTMENT_USER);

        UserProfile::query()->create(['user_id' => $other->id, 'phone' => '(+268) 7777 7777']);

        $this->actingAs($officer)->get(route('user-profile.index'))
            ->assertOk()
            ->assertDontSee('(+268) 7777 7777')
            ->assertDontSee($other->name);
    }

    public function test_hr_still_edits_the_record(): void
    {
        $hr = $this->user('HR', 'hr.edit@example.com', User::ROLE_HR);
        $this->actingAs($hr)->get(route('profile.information'))->assertOk()->assertSee('Save Information');
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'mis'], ['name' => 'MIS', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
