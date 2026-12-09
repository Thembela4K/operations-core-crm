<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsDashboardsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The acceptance case: E1,000 invoiced in November, E200 paid in December,
     * E800 outstanding — each in its own period, never mixed.
     */
    public function test_billing_collection_and_outstanding_are_separated_by_date(): void
    {
        $director = $this->user('Director', 'director.an@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'CL-A1', 'name' => 'Ministry of Works', 'is_active' => true]);

        $invoice = Invoice::query()->create([
            'client_id' => $client->id,
            'invoice_number' => 'INV-AN-1',
            'status' => Invoice::STATUS_PARTIALLY_PAID,
            'issue_date' => '2026-11-15',
            'due_date' => '2026-12-15',
            'subtotal' => 1000, 'vat_total' => 0, 'total' => 1000,
            'amount_paid' => 200, 'balance_due' => 800,
        ]);

        Payment::query()->create([
            'invoice_id' => $invoice->id,
            'payment_number' => 'PAY-AN-1',
            'payment_date' => '2026-12-05',
            'amount' => 200,
            'method' => 'Bank transfer',
            'recorded_by' => $director->id,
        ]);

        $service = app(AnalyticsService::class);

        $november = $service->finance($director, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));
        $this->assertSame(1000.0, $november['totals']['billed']);
        $this->assertSame(0.0, $november['totals']['collected']);

        $december = $service->finance($director, CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-31'));
        $this->assertSame(200.0, $december['totals']['collected']);
        $this->assertSame(0.0, $december['totals']['billed']);

        $this->assertSame(800.0, $this->outstanding($december['buckets']));
    }

    public function test_drafts_and_cancellations_are_never_billed_or_receivable(): void
    {
        $director = $this->user('Director', 'director.draft@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'CL-A2', 'name' => 'Council', 'is_active' => true]);

        foreach ([[Invoice::STATUS_DRAFT, 'INV-D'], [Invoice::STATUS_CANCELLED, 'INV-C']] as [$status, $number]) {
            Invoice::query()->create([
                'client_id' => $client->id, 'invoice_number' => $number, 'status' => $status,
                'issue_date' => '2026-11-10', 'due_date' => '2026-12-10',
                'subtotal' => 500, 'vat_total' => 0, 'total' => 500, 'amount_paid' => 0, 'balance_due' => 500,
            ]);
        }

        $data = app(AnalyticsService::class)->finance($director, CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30'));

        $this->assertSame(0.0, $data['totals']['billed']);
        $this->assertSame(0.0, $this->outstanding($data['buckets']));
    }

    public function test_department_users_cannot_open_the_analytics_pages(): void
    {
        $officer = $this->user('Officer', 'officer.an@example.com', User::ROLE_DEPARTMENT_USER);

        foreach (['analytics.finance', 'analytics.workload', 'analytics.pipeline'] as $route) {
            $this->actingAs($officer)->get(route($route))->assertForbidden();
        }
    }

    public function test_each_page_renders_for_a_director(): void
    {
        $director = $this->user('Director', 'director.pages@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($director)->get(route('analytics.finance'))->assertOk()->assertSee('Cash collected vs recorded expenses');
        $this->actingAs($director)->get(route('analytics.workload'))->assertOk()->assertSee('New work vs completed by week');
        $this->actingAs($director)->get(route('analytics.pipeline'))->assertOk()->assertSee('Sales quotations by stage');
    }

    private function outstanding(array $buckets): float
    {
        return round(collect($buckets)->sum('amount'), 2);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'directors'], ['name' => 'Directors', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
