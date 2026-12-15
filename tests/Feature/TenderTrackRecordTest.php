<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Track record: every submitted tender is marked won or lost, and the page
 * reports the totals and the win rate.
 */
class TenderTrackRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_won_and_lost_tenders_are_tracked(): void
    {
        $bd = $this->user('Business Development', 'bd.track@example.com', User::ROLE_BUSINESS_ADMIN);

        $submitted = TenderProposal::query()->create([
            'tender_reference' => 'TND-2026-001', 'title' => 'Water network upgrade', 'status' => 'Finished Submitted',
            'budget' => 250000, 'owner' => 'Business Development', 'priority' => 'Normal', 'risk' => 'Low', 'progress_percent' => 0, 'received_date' => '2026-11-01', 'closing_date' => '2026-11-30', 'created_by' => $bd->id,
        ]);
        TenderProposal::query()->create([
            'tender_reference' => 'TND-2026-002', 'title' => 'Server room build', 'status' => 'Finished Submitted',
            'budget' => 120000, 'owner' => 'Business Development', 'priority' => 'Normal', 'risk' => 'Low', 'progress_percent' => 0, 'received_date' => '2026-11-01', 'closing_date' => '2026-11-30', 'created_by' => $bd->id,
        ]);
        // A draft never appears in the record.
        TenderProposal::query()->create([
            'tender_reference' => 'TND-2026-003', 'title' => 'Still a draft', 'status' => 'Draft', 'owner' => 'Business Development', 'priority' => 'Normal', 'risk' => 'Low', 'progress_percent' => 0, 'received_date' => '2026-11-01', 'closing_date' => '2026-11-30', 'created_by' => $bd->id,
        ]);

        $this->actingAs($bd)->get(route('tender-proposals.track-record'))
            ->assertOk()
            ->assertSee('Water network upgrade')
            ->assertSee('Server room build')
            ->assertDontSee('Still a draft');

        $this->actingAs($bd)->post(route('tender-proposals.outcome', $submitted), [
            'outcome' => 'Won', 'outcome_date' => '2026-12-10',
        ])->assertRedirect();

        $this->assertSame('Won', $submitted->fresh()->outcome);
        $this->assertSame('2026-12-10', $submitted->fresh()->outcome_date->toDateString());

        $second = TenderProposal::query()->where('tender_reference', 'TND-2026-002')->firstOrFail();
        $this->actingAs($bd)->post(route('tender-proposals.outcome', $second), [
            'outcome' => 'Lost', 'outcome_date' => '2026-12-11',
        ])->assertRedirect();

        $this->actingAs($bd)->get(route('tender-proposals.track-record'))
            ->assertOk()
            ->assertSee('Won')
            ->assertSee('Lost')
            ->assertSee('Win rate')
            ->assertSee('50%');

        $this->actingAs($bd)->get(route('tender-proposals.track-record', ['outcome' => 'Won']))
            ->assertOk()
            ->assertSee('Water network upgrade')
            ->assertDontSee('Server room build');
    }

    public function test_only_coordinators_record_the_outcome(): void
    {
        $bd = $this->user('Business Development', 'bd.track2@example.com', User::ROLE_BUSINESS_ADMIN);
        $staff = $this->user('Officer', 'officer.track@example.com', User::ROLE_DEPARTMENT_USER);

        $tender = TenderProposal::query()->create([
            'tender_reference' => 'TND-2026-010', 'title' => 'Road survey', 'status' => 'Finished Submitted', 'owner' => 'Business Development', 'priority' => 'Normal', 'risk' => 'Low', 'progress_percent' => 0, 'received_date' => '2026-11-01', 'closing_date' => '2026-11-30', 'created_by' => $bd->id,
        ]);

        $this->actingAs($staff)->post(route('tender-proposals.outcome', $tender), ['outcome' => 'Lost'])->assertForbidden();
        $this->assertNull($tender->fresh()->outcome);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'bd'], ['name' => 'Business Development', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
