<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Meeting;
use App\Models\PublicHoliday;
use App\Models\StaffContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffActionVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_read_only_management_can_read_staff_pages_without_unusable_write_buttons(): void
    {
        $md = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $staff = User::factory()->create(['role' => User::ROLE_DEPARTMENT_USER, 'is_active' => true]);
        $meeting = Meeting::query()->create([
            'title' => 'Management discussion', 'created_by' => $md->id, 'starts_at' => now()->addDay(), 'type' => 'Physical',
        ]);
        $contract = StaffContract::query()->create([
            'user_id' => $staff->id, 'category' => 'Full Time Employee', 'started_on' => today()->subMonth(),
            'ends_on' => today()->addDays(14), 'created_by' => $md->id,
        ]);

        $this->actingAs($md)->get(route('meetings.index'))->assertOk()
            ->assertSee($meeting->title)->assertDontSee(route('meetings.create'), false);
        $this->get(route('meetings.show', $meeting))->assertOk()
            ->assertDontSee(route('meetings.edit', $meeting), false)
            ->assertDontSee('action="'.route('meetings.destroy', $meeting).'"', false);
        $this->get(route('staff-contracts.index'))->assertOk()
            ->assertSee('Renewals due')->assertDontSee(route('staff-contracts.renew.form', $contract), false)
            ->assertDontSee('action="'.route('staff-contracts.renew', $contract).'"', false)
            ->assertDontSee('Record a contract');
        $this->get(route('leave.index'))->assertOk()->assertDontSee(route('leave.create'), false);
        $this->get(route('users.index'))->assertOk()
            ->assertDontSee(route('users.edit', $md), false)
            ->assertDontSee(route('users.resend-invitation', $staff), false)
            ->assertSee(route('user-information.show', $staff), false);
        foreach ([route('profile.information'), route('user-information.show', $md)] as $profile) {
            $this->get($profile)->assertOk()
                ->assertDontSee('action="'.route('profile.information.update').'"', false)
                ->assertDontSee('Save Information');
        }
        $department = Department::query()->create(['name' => 'Test Department', 'slug' => 'test-department']);
        $this->get(route('departments.index'))->assertOk()->assertSee($department->name)
            ->assertDontSee(route('departments.create'), false)
            ->assertDontSee(route('departments.edit', $department), false);
        $this->get(route('departments.show', $department))->assertRedirect(route('departments.index'));
        $this->get(route('payslips.index'))->assertOk()->assertDontSee('Request a payslip');
    }

    public function test_holiday_buttons_follow_the_distinct_add_and_remove_permissions(): void
    {
        $business = User::factory()->create(['role' => User::ROLE_BUSINESS_ADMIN, 'is_active' => true]);
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $holiday = PublicHoliday::query()->create([
            'name' => 'Calendar test holiday', 'holiday_date' => now()->startOfYear()->addDays(8), 'is_active' => true,
        ]);

        $this->actingAs($business)->get(route('leave.index'))->assertOk()
            ->assertSee('action="'.route('leave.holidays.store').'"', false)
            ->assertSee($holiday->name)
            ->assertDontSee('action="'.route('leave.holidays.destroy', $holiday).'"', false);
        $this->actingAs($director)->get(route('leave.index'))->assertOk()
            ->assertSee('action="'.route('leave.holidays.destroy', $holiday).'"', false);
    }
}
