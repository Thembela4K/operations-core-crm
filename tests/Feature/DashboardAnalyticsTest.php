<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Client;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Requisition;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_compares_complete_days_and_uses_payment_dates(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(15, 0));
        $director = $this->user(User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'DEMO-DASH', 'name' => 'Fictional account']);
        $legacy = $this->invoice($client, 'OLDER-INVOICE', '2026-11-01', '2026-11-30', Invoice::STATUS_PARTIALLY_PAID, 1000);
        $this->invoice($client, 'RANGE-START', '2026-12-01', '2026-12-08', Invoice::STATUS_ISSUED, 200);
        $this->invoice($client, 'PREVIOUS', '2026-11-24', '2026-12-09', Invoice::STATUS_PAID, 75);
        $this->invoice($client, 'TODAY', '2026-12-08', '2026-12-31', Invoice::STATUS_ISSUED, 300);
        $draft = $this->invoice($client, 'DRAFT', '2026-12-02', '2026-12-02', Invoice::STATUS_DRAFT, 700);
        $this->invoice($client, 'CANCELLED', '2026-12-07', '2026-12-07', Invoice::STATUS_CANCELLED, 800);
        foreach ([
            [$legacy, '2026-12-07', 50], [$legacy, '2026-11-30', 30],
            [$legacy, '2026-12-08', 100], [$draft, '2026-12-07', 1000],
        ] as $index => [$invoice, $date, $amount]) {
            Payment::query()->create(['invoice_id' => $invoice->id, 'payment_number' => 'DASH-P-'.$index,
                'payment_date' => $date, 'amount' => $amount, 'method' => 'Cash']);
        }

        $response = $this->actingAs($director)->get(route('dashboard'))->assertOk()
            ->assertSee('Invoiced sales')->assertSee('Cash collected')
            ->assertSee('1 Dec – 7 Dec 2026')->assertSee('24 Nov – 30 Nov 2026')
            ->assertSee(route('invoices.show', $legacy), false);
        $trend = $response->viewData('trend');
        $this->assertSame(200.0, $trend['series']['primary']['current']);
        $this->assertSame(75.0, $trend['series']['primary']['previous']);
        $this->assertSame(50.0, $trend['series']['secondary']['current']);
        $this->assertSame(30.0, $trend['series']['secondary']['previous']);
        $this->assertSame(50.0, $trend['points'][6]['secondary']);
        $this->assertSame(['amount' => 1000.0, 'count' => 1], $response->viewData('receivables'));
    }

    public function test_work_dashboard_excludes_unrelated_records_and_displays_real_deadline_links(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(15, 0));
        $team = Department::query()->create(['name' => 'Viewer team', 'slug' => 'viewer-team']);
        $other = Department::query()->create(['name' => 'Other team', 'slug' => 'other-team']);
        $officer = $this->user(User::ROLE_DEPARTMENT_USER, $team);
        $otherOfficer = $this->user(User::ROLE_DEPARTMENT_USER, $other);
        $blocked = $this->task($officer, 'BLOCKED', CrmTask::STATUS_BLOCKED, '2026-12-08');
        $this->task($officer, 'DONE', CrmTask::STATUS_DONE, '2026-12-07', '2026-12-07');
        $this->task($otherOfficer, 'PRIVATE', CrmTask::STATUS_DONE, '2026-12-05', '2026-12-05');
        $this->task($otherOfficer, 'PRIVATE-LATE', CrmTask::STATUS_BLOCKED, '2026-12-05');
        Assignment::query()->create([
            'title' => 'Own review', 'department_id' => $team->id, 'assigned_user_id' => $officer->id,
            'assignee_name' => 'Test user', 'assignee_email' => 'test@example.test',
            'workflow_status' => 'Finished Submitted', 'kind' => Assignment::KIND_WORK,
        ]);
        $response = $this->actingAs($officer)->get(route('dashboard'))->assertOk()
            ->assertSee('Completed work')->assertDontSee('Invoiced sales')->assertDontSee('Cash collected')
            ->assertDontSee('Other team')->assertDontSee('PRIVATE-LATE')
            ->assertSee(route('tasks.show', $blocked), false);
        $this->assertSame(1.0, $response->viewData('trend')['series']['primary']['current']);
        $this->assertSame(1, $response->viewData('deadlineCounts')['Due today']);
        $this->assertSame(0, $response->viewData('deadlineCounts')['Overdue']);
        $this->assertSame(1, $response->viewData('workload')['Blocked tasks']);
        $this->assertSame(1, $response->viewData('workload')['Submitted for review']);
    }

    public function test_dashboard_routes_roles_to_their_own_actions(): void
    {
        $director = $this->user(User::ROLE_DIRECTOR);
        Requisition::query()->create([
            'requisition_number' => 'DASH-WAIT', 'title' => 'Example requisition',
            'status' => Requisition::STATUS_SUBMITTED, 'requested_by' => $director->id,
        ]);
        Requisition::query()->create([
            'requisition_number' => 'DASH-APPROVED', 'title' => 'Example approved requisition',
            'status' => Requisition::STATUS_APPROVED, 'requested_by' => $director->id,
        ]);

        $this->actingAs($director)->get(route('dashboard'))->assertOk()
            ->assertSee('Requisitions awaiting approval')->assertDontSee('Funds to release');
        $this->actingAs($this->user(User::ROLE_MANAGING_DIRECTOR))->get(route('dashboard'))->assertOk()
            ->assertSee('Funds to release')->assertDontSee('Requisitions awaiting approval')->assertDontSee('New invoice');
        $this->actingAs($this->user(User::ROLE_BUSINESS_ADMIN))->get(route('dashboard'))->assertOk()
            ->assertSee('Completed work')->assertDontSee('Invoiced sales')->assertDontSee('Funds to release');
        $this->actingAs($this->user(User::ROLE_RECEPTION))->get(route('dashboard'))->assertOk()
            ->assertSee('Billing and collections')->assertSee(route('invoices.create'), false)->assertDontSee('Funds to release');
    }

    private function user(string $role, ?Department $department = null): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'department_id' => $department?->id]);
    }

    private function invoice(Client $client, string $reference, string $issue, string $due, string $status, int $amount): Invoice
    {
        return Invoice::query()->create(['client_id' => $client->id, 'invoice_number' => $reference, 'status' => $status,
            'issue_date' => $issue, 'due_date' => $due, 'total' => $amount, 'balance_due' => $amount]);
    }

    private function task(User $user, string $reference, string $status, string $due, ?string $completed = null): CrmTask
    {
        return CrmTask::query()->create(['task_number' => $reference, 'title' => $reference, 'priority' => 'Medium',
            'assigned_to' => $user->id, 'created_by' => $user->id, 'department_id' => $user->department_id,
            'status' => $status, 'due_date' => $due, 'completed_at' => $completed]);
    }
}
