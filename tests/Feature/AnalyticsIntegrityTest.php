<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\PayrollObligation;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The three points raised in review: payroll fields and settlement, role
 * restrictions on the finance section, and chart intervals that respect the end
 * of the selected range.
 */
class AnalyticsIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_payroll_obligations_use_the_right_fields_and_respect_settlement(): void
    {
        $director = $this->user('Director', 'director.int@example.com', User::ROLE_DIRECTOR);

        $run = PayrollRun::query()->create([
            'reference' => 'PAY-INT-1', 'period_month' => '2026-11-01',
            'status' => PayrollRun::STATUS_FINALISED, 'prepared_by' => $director->id,
            'gross_total' => 50000, 'enpf_total' => 1500, 'employer_enpf_total' => 1500,
            'paye_total' => 7000, 'deductions_total' => 0, 'net_total' => 41500,
        ]);

        PayrollObligation::query()->create(['payroll_run_id' => $run->id, 'kind' => 'paye', 'due_on' => '2026-12-07']);
        PayrollObligation::query()->create(['payroll_run_id' => $run->id, 'kind' => 'enpf', 'due_on' => '2026-12-07', 'settled_on' => '2026-12-05']);

        $data = app(AnalyticsService::class)->finance($director, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

        $this->assertSame(7000.0, $data['payroll']['paye']);
        $this->assertSame(3000.0, $data['payroll']['enpf']);
        $this->assertFalse($data['payroll']['paye_settled']);
        $this->assertTrue($data['payroll']['enpf_settled']);
        $this->assertSame(7000.0, $data['payroll']['paye_open']);
        $this->assertSame(0.0, $data['payroll']['enpf_open']);
    }

    public function test_a_business_admin_does_not_receive_payroll_or_creditor_figures(): void
    {
        $admin = $this->user('Admin', 'admin.int@example.com', User::ROLE_BUSINESS_ADMIN);

        $run = PayrollRun::query()->create([
            'reference' => 'PAY-INT-2', 'period_month' => '2026-11-01',
            'status' => PayrollRun::STATUS_FINALISED, 'prepared_by' => $admin->id,
            'gross_total' => 1000, 'enpf_total' => 50, 'employer_enpf_total' => 50,
            'paye_total' => 100, 'deductions_total' => 0, 'net_total' => 850,
        ]);
        PayrollObligation::query()->create(['payroll_run_id' => $run->id, 'kind' => 'paye', 'due_on' => '2026-12-07']);
        LedgerEntry::query()->create(['type' => 'creditor', 'name' => 'Supplier', 'amount' => 500, 'balance' => 500, 'status' => 'Outstanding', 'entry_date' => '2026-12-01']);

        $data = app(AnalyticsService::class)->finance($admin, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));

        $this->assertNull($data['payroll']);
        $this->assertCount(0, $data['creditors']);

        $this->actingAs($admin)->get(route('analytics.finance'))->assertOk();
    }

    public function test_chart_intervals_stop_at_the_end_of_the_selected_range(): void
    {
        $director = $this->user('Director', 'director.int2@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'CL-I1', 'name' => 'Client', 'is_active' => true]);
        $invoice = Invoice::query()->create([
            'client_id' => $client->id, 'invoice_number' => 'INV-I1', 'status' => Invoice::STATUS_PARTIALLY_PAID,
            'issue_date' => '2026-11-01', 'due_date' => '2026-12-01',
            'subtotal' => 1000, 'vat_total' => 0, 'total' => 1000, 'amount_paid' => 200, 'balance_due' => 800,
        ]);
        Payment::query()->create(['invoice_id' => $invoice->id, 'payment_number' => 'PAY-I1', 'payment_date' => '2026-11-20', 'amount' => 200, 'recorded_by' => $director->id]);

        $data = app(AnalyticsService::class)->finance($director, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-18'));

        // The 18th is inside; the 20th payment must not leak into an overrun bucket.
        $this->assertSame(0.0, collect($data['points'])->sum('collected'));
        $this->assertStringEndsWith('18 Nov 2026', collect($data['points'])->last()['label']);
    }


    public function test_the_finance_chart_carries_debtors_creditors_and_expenses(): void
    {
        $director = $this->user('Director', 'director.chart@example.com', User::ROLE_DIRECTOR);
        LedgerEntry::query()->create(['type' => 'debtor', 'name' => 'Client A', 'amount' => 900, 'balance' => 900, 'status' => 'Outstanding', 'entry_date' => '2026-11-05']);
        LedgerEntry::query()->create(['type' => 'creditor', 'name' => 'Supplier B', 'amount' => 400, 'balance' => 400, 'status' => 'Outstanding', 'entry_date' => '2026-11-06']);
        Expense::query()->create([
            'expense_number' => 'EXP-INT-1',
            'category' => 'Operational', 'description' => 'Rent', 'payee' => 'Landlord', 'expense_date' => '2026-11-07',
            'amount' => 250, 'total_amount' => 250, 'status' => 'Recorded', 'created_by' => $director->id,
        ]);

        $data = app(\App\Services\AnalyticsService::class)->finance($director, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(900.0, round(collect($data['monthly'])->sum('debtors'), 2));
        $this->assertSame(400.0, round(collect($data['monthly'])->sum('creditors'), 2));
        $this->assertSame(250.0, round(collect($data['monthly'])->sum('spent'), 2));

        // One month in range: the ledger is a month-end snapshot, not a line.
        $this->assertFalse($data['chartMonthly']);
        $this->assertSame(900.0, $data['ledgerSnapshot']['debtors']);

        // Without ledger access the two register series are simply absent.
        $admin = $this->user('Admin', 'admin.chart@example.com', User::ROLE_BUSINESS_ADMIN);
        $scoped = app(\App\Services\AnalyticsService::class)->finance($admin, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertNull($scoped['monthly'][0]['debtors']);
        $this->assertNull($scoped['monthly'][0]['creditors']);
    }

    public function test_ledger_points_are_month_end_positions_not_monthly_flows(): void
    {
        $director = $this->user('Director', 'director.carry@example.com', User::ROLE_DIRECTOR);

        // Two creditors, one still owed from August, one raised in September.
        LedgerEntry::query()->create(['type' => 'creditor', 'name' => 'Jenny Internet', 'amount' => 300, 'balance' => 300, 'status' => 'Outstanding', 'entry_date' => '2026-08-10']);
        LedgerEntry::query()->create(['type' => 'creditor', 'name' => 'MTN Eswatini', 'amount' => 200, 'balance' => 200, 'status' => 'Outstanding', 'entry_date' => '2026-09-10']);

        $data = app(\App\Services\AnalyticsService::class)->finance($director, CarbonImmutable::parse('2026-08-01'), CarbonImmutable::parse('2026-09-30'));

        $monthly = collect($data['monthly'])->keyBy('label');
        $august = $monthly['Aug 2026'];
        $september = $monthly['Sep 2026'];

        // August owes 300; by the end of September the August balance still counts.
        $this->assertSame(300.0, round((float) $august['creditors'], 2));
        $this->assertSame(500.0, round((float) $september['creditors'], 2));
        $this->assertGreaterThan($august['creditors'], $september['creditors']);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'directors'], ['name' => 'Directors', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
