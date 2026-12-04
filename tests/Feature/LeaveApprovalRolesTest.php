<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveApplication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Leave is approved by a director. The business admin administers the holiday
 * calendar but does not approve leave.
 */
class LeaveApprovalRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_business_admin_cannot_approve_leave(): void
    {
        $department = $this->department();
        $admin = $this->user('Admin', 'admin.leave@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $employee = $this->user('Employee', 'employee.leave@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $leave = $this->pendingLeave($employee, $department);

        $this->actingAs($admin)->post(route('leave.approve', $leave))->assertForbidden();
        $this->assertSame('Pending', $leave->fresh()->status);

        $this->assertFalse($admin->canApproveLeave());
        $this->assertTrue($admin->canManageHolidays());
    }

    public function test_a_director_still_approves_leave(): void
    {
        $department = $this->department();
        $director = $this->user('Director', 'director.leave@example.com', User::ROLE_DIRECTOR, $department);
        $employee = $this->user('Employee', 'employee.leave2@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $leave = $this->pendingLeave($employee, $department);

        $this->actingAs($director)->post(route('leave.approve', $leave))->assertRedirect();
        $this->assertSame('Approved', $leave->fresh()->status);
    }

    private function pendingLeave(User $employee, Department $department): LeaveApplication
    {
        return LeaveApplication::query()->create([
            'user_id' => $employee->id,
            'department_id' => $department->id,
            'leave_type' => 'Annual',
            'from_date' => now()->addDays(5)->toDateString(),
            'to_date' => now()->addDays(7)->toDateString(),
            'working_days' => 3,
            'leave_year' => now()->year,
            'applied_on' => now()->toDateString(),
            'reason' => 'Family matters',
            'status' => 'Pending',
        ]);
    }

    private function department(): Department
    {
        return Department::query()->create(['name' => 'MIS Department', 'slug' => 'mis-department', 'is_active' => true]);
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
