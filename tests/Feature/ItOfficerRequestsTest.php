<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\HardwareItem;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\TenderProposal;
use App\Models\TenderShare;
use App\Models\User;
use App\Models\YearPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ItOfficerRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_year_plan_items_are_recorded_by_category(): void
    {
        $admin = $this->user('Admin', 'admin.yp@example.com', User::ROLE_BUSINESS_ADMIN);

        $this->actingAs($admin)->post(route('year-plans.store'), [
            'year' => 2026,
            'category' => 'Subscription',
            'title' => 'Microsoft 365 renewal',
            'status' => 'Planned',
            'target_date' => '2026-12-15',
        ])->assertRedirect();

        $this->assertDatabaseHas('year_plans', ['title' => 'Microsoft 365 renewal', 'category' => 'Subscription']);
    }

    public function test_the_it_officer_records_hardware_per_department(): void
    {
        $it = Department::query()->create([
            'name' => 'IT Department',
            'slug' => 'it-department',
            'is_active' => true,
            'is_it_department' => true,
        ]);
        $officer = $this->user('IT Officer', 'it.hw@example.com', User::ROLE_DEPARTMENT_USER, $it);

        $this->actingAs($officer)->post(route('hardware.store'), [
            'asset_tag' => 'DM-PC-001',
            'type' => 'Computer',
            'brand' => 'Dell',
            'department_id' => $it->id,
            'condition' => 'Working',
            'status' => 'In use',
        ])->assertRedirect();

        $item = HardwareItem::query()->firstOrFail();
        $this->assertSame('DM-PC-001', $item->asset_tag);
        $this->assertNotNull($item->last_checked_at);

        // A department user outside IT may not open the register.
        $other = $this->user('MIS Officer', 'mis.hw@example.com', User::ROLE_DEPARTMENT_USER, $this->department('MIS Department'));
        $this->actingAs($other)->get(route('hardware.index'))->assertForbidden();
    }

    public function test_a_requisition_can_carry_a_supplier_and_a_project(): void
    {
        $admin = $this->user('Admin', 'admin.req@example.com', User::ROLE_BUSINESS_ADMIN);
        $project = Project::query()->create([
            'name' => 'CRM rollout',
            'title' => 'CRM rollout',
            'user_id' => $admin->id,
            'status' => 'Active',
            'progress_percent' => 0,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('requisitions.store'), [
            'addressed_to' => 'Directors',
            'title' => 'Laptops for CRM rollout',
            'category' => 'Hardware',
            'priority' => 'High',
            'project_id' => $project->id,
            'supplier_name' => 'Yadah Technologies',
            'supplier_contact' => 'info@yadahtech.example',
            'supplier_bank_details' => 'Standard Bank, 9110003207628',
            'action' => 'submit',
            'items' => [
                ['description' => 'Laptop', 'payment_type' => 'Bank', 'quantity' => 2, 'estimated_unit_cost' => 12000],
            ],
        ])->assertRedirect();

        $requisition = \App\Models\Requisition::query()->firstOrFail();
        $this->assertSame($project->id, $requisition->project_id);
        $this->assertSame('Yadah Technologies', $requisition->supplier_name);
    }

    public function test_a_business_admin_assigns_and_shares_a_tender(): void
    {
        $admin = $this->user('Admin', 'admin.tender@example.com', User::ROLE_BUSINESS_ADMIN);
        $colleague = $this->user('Colleague', 'colleague.tender@example.com', User::ROLE_DEPARTMENT_USER);

        $tender = TenderProposal::query()->create([
            'tender_reference' => 'TDR-TEST',
            'title' => 'SDS tender',
            'owner' => 'Admin',
            'received_date' => '2026-12-01',
            'closing_date' => '2026-12-20',
            'budget' => 100000,
            'status' => 'Draft',
            'priority' => 'High',
            'rating' => 0,
            'risk' => 'Low',
            'progress_percent' => 0,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)->post(route('tender-proposals.assign', $tender), [
            'department_id' => $colleague->department_id,
            'assigned_user_id' => $colleague->id,
            'due_date' => '2026-12-20',
        ])->assertRedirect();

        $this->assertDatabaseHas('assignments', ['assignable_id' => $tender->id, 'assigned_user_id' => $colleague->id]);

        $this->actingAs($admin)->post(route('tender-proposals.share', $tender), [
            'user_ids' => [$colleague->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('tender_shares', ['tender_proposal_id' => $tender->id, 'user_id' => $colleague->id]);
        $this->assertNotNull(TenderShare::query()->first()->shared_at);
    }

    private function department(string $name): Department
    {
        return Department::query()->firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name, 'is_active' => true],
        );
    }

    private function user(string $name, string $email, string $role, ?Department $department = null): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => ($department ?? $this->department('Admin (Reception)'))->id,
            'is_active' => true,
        ]);
    }
}
