<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\LeaveApplication;
use App\Models\PayrollRun;
use App\Models\User;
use App\Models\YearPlan;
use App\Services\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkflowSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_can_approve_leave_already_reserved_by_that_request(): void
    {
        $employee = $this->user(User::ROLE_DEPARTMENT_USER);
        $director = $this->user(User::ROLE_DIRECTOR);

        $this->actingAs($employee)->post(route('leave.store'), [
            'leave_type' => LeaveApplication::TYPE_ANNUAL,
            'from_date' => '2026-03-02',
            'to_date' => '2026-03-11',
        ])->assertSessionHasNoErrors();

        $leave = LeaveApplication::query()->firstOrFail();
        $this->assertEquals(8, $leave->working_days);
        $this->assertSame(7.0, app(LeaveService::class)->balanceFor($employee, 2026)['available']);

        $this->actingAs($director)->post(route('leave.approve', $leave))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(LeaveApplication::STATUS_APPROVED, $leave->fresh()->status);
        $this->assertSame(7.0, app(LeaveService::class)->balanceFor($employee, 2026)['available']);
    }

    public function test_year_plan_is_management_only_but_everyone_may_contribute(): void
    {
        $staff = $this->user(User::ROLE_DEPARTMENT_USER);
        $manager = $this->user(User::ROLE_DIRECTOR);
        $data = ['year' => 2026, 'category' => YearPlan::CATEGORIES[0], 'title' => 'Planning test', 'status' => 'Planned'];

        $this->actingAs($manager)->post(route('year-plans.store'), $data)->assertSessionHasNoErrors();
        $plan = YearPlan::query()->firstOrFail();

        // Everyone may add an item; only Management may read the plan back.
        $this->actingAs($staff)->post(route('year-plans.store'), [
            'year' => 2026, 'category' => YearPlan::CATEGORIES[0], 'title' => 'Staff contribution', 'status' => 'Planned',
        ])->assertSessionHasNoErrors();
        $this->actingAs($staff)->get(route('year-plans.index', ['year' => 2026]))
            ->assertOk()
            ->assertSee('Staff contribution')
            ->assertDontSee('Planning test');

        $this->actingAs($manager)->get(route('year-plans.index', ['year' => 2026]))
            ->assertOk()->assertSee('Planning test')->assertSee('Staff contribution');
        $this->assertModelExists($plan);
    }

    public function test_finalised_payroll_remains_immutable(): void
    {
        $director = $this->user(User::ROLE_DIRECTOR);
        $employee = $this->user(User::ROLE_DEPARTMENT_USER);
        $payload = ['period_month' => '2026-12', 'employees' => [$employee->id => ['gross' => 8000]]];
        $this->actingAs($director)->post(route('payroll.store'), $payload)->assertSessionHasNoErrors();
        $run = PayrollRun::query()->firstOrFail();
        $this->post(route('payroll.finalise', $run))->assertSessionHas('success');
        $this->post(route('payroll.finalise', $run))->assertSessionHas('warning');
        $payload['employees'][$employee->id]['gross'] = 9000;
        $this->put(route('payroll.update', $run), $payload)->assertForbidden();
        $this->assertSame('8000.00', $run->fresh()->gross_total);
    }

    private function user(string $role): User
    {
        $dep = Department::query()->firstOrCreate(['slug' => 'test-operations'], ['name' => 'Operations', 'is_active' => true]);

        return User::query()->create([
            'name' => $role, 'email' => $role.'@example.test', 'password' => 'password', 'role' => $role,
            'department_id' => $dep->id, 'is_active' => true,
        ]);
    }
}
