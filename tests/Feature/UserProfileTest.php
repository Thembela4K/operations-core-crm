<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * User Information: employees maintain their own details; the business admin
 * and directors can see and maintain everyone's.
 */
class UserProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_employee_no_longer_maintains_their_own_information(): void
    {
        $user = $this->user('Employee', 'employee@example.com', User::ROLE_DEPARTMENT_USER);
        $hr = $this->user('HR', 'hr.profile@example.com', User::ROLE_HR);

        // People records belong to Human Resources now.
        $this->actingAs($user)->get(route('profile.information'))->assertForbidden();

        // HR opens and saves the record.
        $this->actingAs($hr)->get(route('profile.information'))->assertOk();

        $this->actingAs($hr)->put(route('profile.information.update'), [
            'phone' => '(+268) 7600 0000',
            'personal_email' => 'employee.personal@example.com',
            'city' => 'Mbabane',
            'region' => 'Hhohho',
            'bank_name' => 'Standard Bank',
            'bank_account_number' => '123456789',
            'bank_account_type' => 'Savings',
        ])->assertRedirect();

        $profile = $hr->fresh()->profile;

        $this->assertSame('(+268) 7600 0000', $profile->phone);
        $this->assertSame('Mbabane', $profile->city);
        $this->assertSame('Standard Bank', $profile->bank_name);
    }

    public function test_an_employee_cannot_open_another_employees_information(): void
    {
        $employee = $this->user('Employee', 'employee@example.com', User::ROLE_DEPARTMENT_USER);
        $other = $this->user('Other', 'other@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($employee)
            ->get(route('user-information.show', $other))
            ->assertForbidden();
    }

    public function test_a_business_admin_can_read_but_not_edit_an_employees_information(): void
    {
        $admin = $this->user('Admin', 'admin.profile@example.com', User::ROLE_BUSINESS_ADMIN);
        $employee = $this->user('Employee', 'employee2@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($admin)->get(route('user-information.index'))
            ->assertOk()
            ->assertSee('Employee');

        $this->actingAs($admin)->get(route('user-information.show', $employee))
            ->assertOk()
            ->assertSee('Employee')
            ->assertSee('Contact Details')
            ->assertDontSee('Save Information');

        // There is no endpoint for editing someone else's record.
        $this->actingAs($admin)->put('/user-information/'.$employee->id, [
            'phone' => '(+268) 1111 2222',
        ])->assertStatus(405);

        $this->assertNull($employee->fresh()->profile?->phone);
    }

    public function test_a_director_can_read_but_not_edit_an_employees_information(): void
    {
        $director = $this->user('Director', 'director.profile@example.com', User::ROLE_DIRECTOR);
        $employee = $this->user('Employee', 'employee3@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($director)->get(route('user-information.index'))->assertOk();
        $this->actingAs($director)->get(route('user-information.show', $employee))
            ->assertOk()
            ->assertDontSee('Save Information');

        $this->actingAs($director)->put('/user-information/'.$employee->id, [
            'bank_name' => 'Nedbank',
        ])->assertStatus(405);

        $this->assertNull($employee->fresh()->profile?->bank_name);
    }

    public function test_a_regular_employee_cannot_open_the_staff_information_list(): void
    {
        $employee = $this->user('Employee', 'employee4@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($employee)->get(route('user-information.index'))->assertForbidden();
    }

    public function test_personal_email_must_be_valid(): void
    {
        $user = $this->user('HR', 'hr5@example.com', User::ROLE_HR);

        $this->actingAs($user)
            ->put(route('profile.information.update'), ['personal_email' => 'not-an-email'])
            ->assertSessionHasErrors('personal_email');
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => 'mis-department'],
            ['name' => 'MIS Department', 'is_active' => true],
        );

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
