<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class CompanyReportsTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_to_date_compares_elapsed_days_and_filters_financial_activity(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(15, 0));
        $department = Department::query()->create(['slug' => 'demo-field', 'name' => 'Demo Field']);
        $other = Department::query()->create(['slug' => 'demo-other', 'name' => 'Demo Other']);
        $client = Client::query()->create(['client_code' => 'DEMO-REPORT', 'name' => 'Example client']);
        $old = $this->invoice($client, $department, 'OLDER', '2026-10-01', '2026-10-08', 300);
        $current = $this->invoice($client, $department, 'CURRENT', '2026-12-08', '2026-12-08', 200);
        $this->invoice($client, $department, 'NOV-8', '2026-11-08', '2026-11-08', 100);
        $this->invoice($client, $department, 'NOV-9', '2026-11-09', '2026-11-09', 80);
        $this->invoice($client, $department, 'FUTURE', '2026-12-09', '2026-12-01', 700);
        $this->invoice($client, $other, 'OTHER', '2026-12-02', '2026-12-02', 800);
        $draft = $this->invoice($client, $department, 'DRAFT', '2026-12-03', '2026-12-03', 900, Invoice::STATUS_DRAFT);
        $this->invoice($client, $department, 'CANCELLED', '2026-12-01', '2026-12-01', 999, Invoice::STATUS_CANCELLED);
        $this->recordPayment($old, 'PAY-OLD', '2026-12-07', 50);
        $this->recordPayment($current, 'PAY-NOW', '2026-12-08', 10);
        $this->recordPayment($draft, 'PAY-DRAFT', '2026-12-07', 500);
        $this->recordPayment($old, 'PAY-PREV', '2026-11-08', 20);
        $this->recordPayment($old, 'PAY-GAP', '2026-11-09', 25);
        foreach (['Paid' => 12, 'Recorded' => 21, 'Pending' => 55, 'Cancelled' => 99] as $status => $value) {
            Expense::query()->create([
                'expense_number' => 'DEMO-'.$status, 'department_id' => $department->id,
                'category' => 'Office', 'payee' => 'Example provider', 'expense_date' => '2026-12-05', 'status' => $status,
                'amount' => $value, 'total_amount' => $value,
            ]);
        }

        $response = $this->actingAs($this->user(User::ROLE_DIRECTOR))
            ->get(route('reports.index', ['department' => $department->id]))
            ->assertOk()->assertSee('01 Dec 2026 – 08 Dec 2026')
            ->assertSee('01 Nov 2026 – 08 Nov 2026')->assertSee('E50.00 came from invoices issued before this period.')
            ->assertSee('No previous-period activity');
        $metrics = $response->viewData('metrics');
        $this->assertSame(200.0, $metrics['billed']['actual']);
        $this->assertSame(100.0, $metrics['billed']['prior']);
        $this->assertSame(60.0, $metrics['collected']['actual']);
        $this->assertSame(20.0, $metrics['collected']['prior']);
        $this->assertSame(33.0, $metrics['expenses']['actual']);
        $this->assertNull($metrics['expenses']['percent']);
        $this->assertSame(60.0, $response->viewData('trend')->sum('collected'));
        $this->assertSame(['Demo Field'], $response->viewData('byDepartment')->pluck('name')->all());

        $currentBalances = $response->viewData('receivables');
        $this->assertSame(4, $currentBalances['count']);
        $this->assertSame(480.0, $currentBalances['overdueTotal']);
        $this->assertSame(200.0, (float) $currentBalances['bands']['Not overdue']['amount']);
        $this->assertSame(300.0, (float) $currentBalances['bands']['61+ days']['amount']);
    }

    public function test_quarter_dates_and_missing_baseline_are_explicit(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8));
        $director = $this->user(User::ROLE_DIRECTOR);
        $this->actingAs($director)->get(route('reports.index', ['period' => 'quarter']))
            ->assertOk()->assertSee('01 Oct 2026 – 08 Dec 2026')->assertSee('01 Jul 2026 – 07 Sep 2026')
            ->assertSee('No activity in either period');
        $this->get(route('reports.index', ['period' => 'last-quarter']))
            ->assertOk()->assertSee('01 Jul 2026 – 30 Sep 2026')->assertSee('01 Apr 2026 – 30 Jun 2026')
            ->assertDontSee('Period to date')
            ->assertViewHas('trend', fn (Collection $trend) => $trend->count() === 3);
    }

    public function test_existing_report_roles_keep_access_and_protected_link_uses_management_permissions(): void
    {
        foreach ([User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR] as $role) {
            $this->actingAs($this->user($role))->get(route('reports.index'))
                ->assertOk()->assertSee(route('reports.management'), false);
        }
        foreach ([User::ROLE_RECEPTION, User::ROLE_BUSINESS_ADMIN] as $role) {
            $this->actingAs($this->user($role))->get(route('reports.index'))
                ->assertOk()->assertDontSee(route('reports.management'), false)->assertDontSee('Payroll obligations');
        }
        $this->actingAs($this->user(User::ROLE_DEPARTMENT_USER))->get(route('reports.index'))->assertForbidden();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function invoice(Client $client, Department $department, string $reference, string $issue, string $due, int $amount, string $status = Invoice::STATUS_ISSUED): Invoice
    {
        return Invoice::query()->create([
            'client_id' => $client->id, 'department_id' => $department->id, 'invoice_number' => $reference,
            'status' => $status, 'issue_date' => $issue, 'due_date' => $due, 'total' => $amount, 'balance_due' => $amount,
        ]);
    }

    private function recordPayment(Invoice $invoice, string $reference, string $date, int $amount): void
    {
        Payment::query()->create([
            'invoice_id' => $invoice->id, 'payment_number' => $reference, 'payment_date' => $date,
            'amount' => $amount, 'method' => 'Cash',
        ]);
    }
}
