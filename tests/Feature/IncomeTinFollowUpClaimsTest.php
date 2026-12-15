<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Client;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\LedgerEntry;
use App\Models\Project;
use App\Models\ProjectIncomeSegment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncomeTinFollowUpClaimsTest extends TestCase
{
    use RefreshDatabase;

    public function test_project_income_segments_track_paid_and_outstanding(): void
    {
        $bd = $this->user('Business Development', 'bd.fin@example.com', User::ROLE_BUSINESS_ADMIN);
        $project = Project::query()->create([
            'user_id' => $bd->id, 'created_by' => $bd->id, 'title' => 'Fibre rollout', 'status' => 'In Progress',
            'progress_percent' => 40, 'contract_value' => 100000,
        ]);

        // 30% deposit -> amount comes from the agreed share automatically.
        $this->actingAs($bd)->post(route('projects.income.store', $project), [
            'label' => 'Deposit', 'percentage' => 30, 'due_date' => '2026-08-01',
        ])->assertRedirect();
        $this->assertDatabaseHas('project_income_segments', ['project_id' => $project->id, 'amount' => 30000]);

        // Second segment entered with an explicit amount.
        $this->actingAs($bd)->post(route('projects.income.store', $project), [
            'label' => 'Final', 'percentage' => 70, 'amount' => 70000,
        ])->assertRedirect();

        $segment = ProjectIncomeSegment::query()->where('label', 'Deposit')->firstOrFail();
        $this->actingAs($bd)->post(route('projects.income.payment', [$project, $segment]), [
            'paid_amount' => 12000, 'paid_on' => '2026-08-05',
        ])->assertRedirect();

        $this->assertSame(12000.0, (float) $segment->fresh()->paid_amount);

        $this->actingAs($bd)->get(route('projects.show', $project))
            ->assertOk()
            ->assertSee('Project income')
            ->assertSee('Received')
            ->assertSee('Yet to be paid')
            ->assertSee('E88,000.00');
    }

    public function test_clients_and_ledger_parties_carry_a_tin_number(): void
    {
        $director = $this->user('Director', 'director.tin@example.com', User::ROLE_DIRECTOR);

        $client = Client::query()->create(['name' => 'Ministry of Labour', 'client_code' => 'CLT-TIN', 'is_active' => true]);
        $this->actingAs($director)->put(route('clients.update', $client), [
            'name' => 'Ministry of Labour', 'tin_number' => 'TIN-123456',
        ])->assertRedirect();
        $this->assertSame('TIN-123456', $client->fresh()->tin_number);

        $this->actingAs($director)->post(route('ledger.entries.store'), [
            'type' => 'creditor', 'name' => 'Jenny Internet', 'tin_number' => 'TIN-998877',
            'amount' => 3000, 'entry_date' => '2026-08-01',
        ])->assertRedirect();

        $this->assertDatabaseHas('ledger_entries', ['name' => 'Jenny Internet', 'tin_number' => 'TIN-998877']);
        $this->assertNotNull(LedgerEntry::query()->where('name', 'Jenny Internet')->first());
    }

    public function test_tasks_carry_a_follow_up_date_and_submission_status(): void
    {
        $officer = $this->user('Officer', 'officer.task@example.com', User::ROLE_DEPARTMENT_USER);

        $task = CrmTask::query()->create([
            'title' => 'Submit survey report', 'task_number' => 'TSK-TEST-1', 'status' => 'To Do', 'priority' => 'Normal',
            'assigned_to' => $officer->id, 'created_by' => $officer->id,
            'follow_up_date' => '2026-12-20', 'follow_up_note' => 'Chase the GIS team', 'submission_status' => 'Submitted',
        ]);

        $this->actingAs($officer)->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('Follow-up')
            ->assertSee('Chase the GIS team')
            ->assertSee('Submitted')
            ->assertSee('Dec 20, 2026');
    }

    public function test_staff_claim_is_submitted_approved_and_paid(): void
    {
        $officer = $this->user('Officer', 'officer.claim@example.com', User::ROLE_DEPARTMENT_USER);
        $office = $this->user('Office Administrator', 'office.claim@example.com', User::ROLE_OFFICE_ADMIN);

        $this->actingAs($officer)->post(route('claims.store'), [
            'title' => 'Fuel to Manzini', 'category' => 'Fuel', 'amount' => 450, 'description' => 'Site visit 12 Dec',
        ])->assertRedirect(route('claims.index'));

        $claim = Claim::query()->firstOrFail();
        $this->assertSame(Claim::STATUS_SUBMITTED, $claim->status);

        // The claimant sees it; so does Business Administration.
        $this->actingAs($officer)->get(route('claims.index'))->assertOk()->assertSee('Fuel to Manzini');
        $this->actingAs($office)->get(route('claims.show', $claim))->assertOk();

        $this->actingAs($office)->post(route('claims.approve', $claim))->assertRedirect();
        $this->assertSame(Claim::STATUS_APPROVED, $claim->fresh()->status);

        $this->actingAs($office)->post(route('claims.paid', $claim))->assertRedirect();
        $this->assertSame(Claim::STATUS_PAID, $claim->fresh()->status);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'ops'], ['name' => 'Operations', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}

