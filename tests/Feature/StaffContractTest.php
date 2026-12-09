<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\StaffContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_business_admin_records_a_contract(): void
    {
        $admin = $this->user('Admin', 'admin.contract@example.com', User::ROLE_BUSINESS_ADMIN);
        $staff = $this->user('Officer', 'officer.contract@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($admin)->post(route('staff-contracts.store'), [
            'user_id' => $staff->id,
            'started_on' => '2026-01-10',
            'ends_on' => '2026-12-31',
            'job_description' => 'Network support and cabling.',
        ])->assertRedirect();

        $this->assertDatabaseHas('staff_contracts', ['user_id' => $staff->id, 'started_on' => '2026-01-10 00:00:00']);
    }

    public function test_directors_read_and_write_contracts(): void
    {
        $director = $this->user('Director', 'director.contract@example.com', User::ROLE_DIRECTOR);
        $staff = $this->user('Officer', 'officer2.contract@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($director)->get(route('staff-contracts.index'))->assertOk()->assertSee('Staff Contracts');

        $this->actingAs($director)->post(route('staff-contracts.store'), [
            'user_id' => $staff->id,
            'started_on' => '2026-02-01',
            'job_description' => 'GIS mapping.',
        ])->assertRedirect();

        $this->actingAs($director)->get(route('staff-contracts.index'))
            ->assertOk()
            ->assertSee('contract-timeline__fill', false)
            ->assertSee('60-day window');

        $contract = StaffContract::query()->firstOrFail();
        $this->assertTrue($contract->isOpenEnded());
        $this->assertSame('Open ended', $contract->statusLabel());
    }

    public function test_other_roles_cannot_open_or_change_contracts(): void
    {
        $reception = $this->user('Front Desk', 'desk.contract@example.com', User::ROLE_RECEPTION);
        $staff = $this->user('Officer', 'officer3.contract@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($reception)->get(route('staff-contracts.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('staff-contracts.index'))->assertForbidden();
    }

    public function test_expiry_status_is_computed_from_the_end_date(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9));

        $admin = $this->user('Admin', 'admin.expiry@example.com', User::ROLE_BUSINESS_ADMIN);
        $staff = $this->user('Officer', 'officer4.contract@example.com', User::ROLE_DEPARTMENT_USER);

        foreach ([['2026-11-30', 'Expired'], ['2027-01-15', 'Expiring soon'], ['2027-09-30', 'Active']] as [$end, $expected]) {
            $contract = StaffContract::query()->create([
                'user_id' => $staff->id, 'started_on' => '2026-01-01', 'ends_on' => $end, 'created_by' => $admin->id,
            ]);

            $this->assertSame($expected, $contract->statusLabel());
        }
    }


    public function test_the_timeline_moves_with_the_calendar_and_flags_the_renewal_window(): void
    {
        $admin = $this->user('Admin', 'admin.timeline@example.com', User::ROLE_BUSINESS_ADMIN);
        $staff = $this->user('Officer', 'officer.timeline@example.com', User::ROLE_DEPARTMENT_USER);

        $contract = StaffContract::query()->create([
            'user_id' => $staff->id, 'started_on' => '2026-01-01', 'ends_on' => '2026-04-01', 'created_by' => $admin->id,
        ]);

        // 76 days left: outside the 60-day renewal window.
        $this->travelTo(now()->setDate(2026, 1, 15));
        $early = $contract->fresh()->progressPercent();
        $this->assertFalse($contract->fresh()->isWithinRenewalWindow());

        // 45 days left: inside the window, and further along the timeline.
        $this->travelTo(now()->setDate(2026, 2, 15));
        $halfway = $contract->fresh()->progressPercent();
        $this->assertGreaterThan($early, $halfway);
        $this->assertGreaterThan(30, $halfway);
        $this->assertLessThan(60, $halfway);
        $this->assertTrue($contract->fresh()->isWithinRenewalWindow());

        $this->travelTo(now()->setDate(2026, 3, 15));
        $this->assertGreaterThan($halfway, $contract->fresh()->progressPercent());

        // 17 days left: inside the 60-day renewal window.
        $this->assertTrue($contract->fresh()->isWithinRenewalWindow());

        $this->travelTo(now()->setDate(2026, 4, 10));
        $this->assertTrue($contract->fresh()->hasExpired());
        $this->assertSame('expired', $contract->fresh()->timelineTone());
        $this->assertSame(100.0, $contract->fresh()->progressPercent());
    }
    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'mis-department'], ['name' => 'MIS Department', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
