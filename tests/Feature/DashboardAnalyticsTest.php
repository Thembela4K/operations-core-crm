<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Client;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\Expense;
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
        $reception = $this->user(User::ROLE_RECEPTION);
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

        $response = $this->actingAs($reception)->get(route('dashboard'))->assertOk()
            ->assertSee('Invoiced sales')->assertSee('Revenue')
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

    public function test_director_line_uses_recorded_dates_equivalent_windows_and_excluded_statuses(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(16, 0));
        $director = $this->user(User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'LINE-DEMO', 'name' => 'Example client']);
        $old = $this->invoice($client, 'LINE-OLD', '2025-10-01', '2025-11-01', Invoice::STATUS_PARTIALLY_PAID, 1000);
        $draft = $this->invoice($client, 'LINE-DRAFT', '2026-11-30', '2026-12-01', Invoice::STATUS_DRAFT, 100);
        $cancelled = $this->invoice($client, 'LINE-CANCELLED', '2026-11-30', '2026-12-01', Invoice::STATUS_CANCELLED, 100);
        $this->invoice($client, 'LINE-BILLED', '2026-06-01', '2026-06-30', Invoice::STATUS_ISSUED, 1200);
        foreach ([
            [$old, '2025-11-30', 999], [$old, '2026-05-31', 50], [$old, '2026-06-01', 200],
            [$old, '2026-11-30', 100], [$old, '2026-12-01', 150], [$old, '2026-12-08', 777],
            [$draft, '2026-11-30', 400], [$cancelled, '2026-11-30', 500],
        ] as $index => [$invoice, $date, $amount]) {
            Payment::query()->create(['invoice_id' => $invoice->id, 'payment_number' => 'LINE-P-'.$index,
                'payment_date' => $date, 'amount' => $amount, 'method' => 'Cash']);
        }
        foreach ([
            ['2026-05-31', 'Paid', 100], ['2026-06-01', 'Recorded', 400], ['2026-11-30', 'Paid', 100],
            ['2026-11-30', 'Pending', 950], ['2026-11-30', 'Cancelled', 940], ['2026-12-01', 'Recorded', 20],
        ] as $index => [$date, $status, $amount]) {
            Expense::query()->create(['expense_number' => 'LINE-E-'.$index, 'category' => 'Office', 'payee' => 'Example supplier',
                'expense_date' => $date, 'status' => $status, 'amount' => $amount, 'total_amount' => $amount]);
        }

        $response = $this->actingAs($director)->get(route('dashboard'))->assertOk()
            ->assertSee('1 Jun – 30 Nov 2026')->assertSee('1 Dec 2025 – 31 May 2026')
            ->assertSee('Recorded expenses by type')->assertSee('Exact values and how they are counted');
        $trend = $response->viewData('directorTrend');
        $this->assertSame(['receipts' => 300.0, 'expenses' => 500.0, 'billed' => 1200.0, 'difference' => -200.0], $trend['current']);
        $this->assertSame(-50.0, $trend['prior']['difference']);
        $this->assertSame(200.0, $trend['points'][0]['receipts']);
        $this->assertSame(100.0, $trend['points'][5]['expenses']);

        $month = $this->get(route('dashboard', ['finance_range' => '30d']))->assertOk()->viewData('directorTrend');
        $this->assertSame('8 Nov – 7 Dec 2026', $month['currentRange']);
        $this->assertSame('9 Oct – 7 Nov 2026', $month['priorRange']);
        $this->assertSame(250.0, $month['current']['receipts']);
        $this->assertSame(0.0, $month['prior']['difference']);
        $quarter = $this->get(route('dashboard', ['finance_range' => '90d']))->assertOk()->viewData('directorTrend');
        $this->assertSame('9 Sep – 7 Dec 2026', $quarter['currentRange']);
        $this->assertSame('11 Jun – 8 Sep 2026', $quarter['priorRange']);
        $this->assertSame(6, count($quarter['points']));
        $year = $this->get(route('dashboard', ['finance_range' => '12m']))->assertOk()
            ->viewData('directorTrend');
        $this->assertSame('1 Dec 2025 – 30 Nov 2026', $year['currentRange']);
        $this->assertSame('1 Dec 2024 – 30 Nov 2025', $year['priorRange']);
        $this->assertCount(12, $year['points']);
        $this->assertSame(350.0, $year['current']['receipts']);
        $this->assertSame(999.0, $year['prior']['receipts']);
        $this->assertTrue($year['hasPriorRecords']);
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
        $late = $this->task($officer, 'OWN-LATE', CrmTask::STATUS_TO_DO, '2026-11-30');
        Assignment::query()->create([
            'title' => 'Own review', 'department_id' => $team->id, 'assigned_user_id' => $officer->id,
            'assignee_name' => 'Test user', 'assignee_email' => 'test@example.test',
            'workflow_status' => 'Finished Submitted', 'kind' => Assignment::KIND_WORK,
        ]);
        $response = $this->actingAs($officer)->get(route('dashboard'))->assertOk()
            ->assertSee('Completed work')->assertDontSee('Invoiced sales')->assertDontSee('Cash collected')
            ->assertDontSee('Daily values and what counts')->assertSee('Daily dashboard values')
            ->assertDontSee('Other team')->assertDontSee('PRIVATE-LATE')
            ->assertSee(route('tasks.show', $blocked), false);
        $this->assertSame(1.0, $response->viewData('trend')['series']['primary']['current']);
        $this->assertSame(1, $response->viewData('deadlineCounts')['Due today']);
        $this->assertSame(1, $response->viewData('deadlineCounts')['Overdue']);
        $this->assertSame(1, $response->viewData('workload')['Blocked tasks']);
        $this->assertSame(1, $response->viewData('workload')['Submitted for review']);
        $this->assertSame(['8+ days overdue' => 1, '1–7 days overdue' => 0, 'Due today or later' => 1, 'No due date' => 1],
            $response->viewData('backlog')['bands']);
        $this->get(route('tasks.index', ['work_queue' => 'overdue']))->assertOk()
            ->assertSee(route('tasks.show', $late), false)->assertDontSee('PRIVATE-LATE')->assertDontSee('BLOCKED');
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
            ->assertSee('Requisitions awaiting approval')->assertDontSee('Funds to release')
            ->assertSee('No recorded expenses in this period.')
            ->assertDontSee('Recorded expenses exceeded collections');
        $this->actingAs($this->user(User::ROLE_MANAGING_DIRECTOR))->get(route('dashboard'))->assertOk()
            ->assertSee('Funds to release')->assertSee('Recorded expenses')
            ->assertDontSee('Requisitions awaiting approval')->assertDontSee('New invoice');
        foreach ([User::ROLE_RECEPTION, User::ROLE_BUSINESS_ADMIN, User::ROLE_DEPARTMENT_USER] as $role) {
            $this->actingAs($this->user($role))->get(route('dashboard', ['finance_range' => '12m']))->assertOk()
                ->assertDontSee('finance_range')->assertDontSee('Recorded expenses</h2>')
                ->assertDontSee('Funds to release')->assertViewHas('directorTrend', null);
        }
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

    public function test_a_specific_month_and_a_custom_range_both_render(): void
    {
        $director = $this->user(User::ROLE_DIRECTOR);

        $month = $this->actingAs($director)
            ->get(route('dashboard', ['finance_month' => '2026-07']))
            ->assertOk()
            ->viewData('directorTrend');

        $this->assertSame('1 Jul – 31 Jul 2026', $month['currentRange']);
        $this->assertCount(6, $month['points']);

        $custom = $this->actingAs($director)
            ->get(route('dashboard', ['finance_from' => '2026-10-15', 'finance_to' => '2026-11-20']))
            ->assertOk()
            ->viewData('directorTrend');

        $this->assertSame('15 Oct – 20 Nov 2026', $custom['currentRange']);
    }

}
