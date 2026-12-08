<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmNotification;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagementControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_filters_real_balances_by_due_date_and_reminders_are_repeat_safe(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 8)->setTime(14, 0));
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $executive = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $frontDesk = User::factory()->create(['role' => User::ROLE_RECEPTION, 'is_active' => true]);
        $client = Client::query()->create(['client_code' => 'DEMO', 'name' => 'Example client']);
        foreach ([
            ['DUE-NOW', '2026-12-08', Invoice::STATUS_PARTIALLY_PAID],
            ['DUE-SEVEN', '2026-12-15', Invoice::STATUS_ISSUED],
            ['DUE-EIGHT', '2026-12-16', Invoice::STATUS_ISSUED],
            ['AGED', '2026-11-08', Invoice::STATUS_ISSUED],
            ['DRAFT-EXCLUDED', '2026-11-01', Invoice::STATUS_DRAFT],
        ] as [$number, $date, $status]) {
            Invoice::query()->create([
                'client_id' => $client->id, 'invoice_number' => $number, 'status' => $status,
                'issue_date' => '2026-11-01', 'due_date' => $date, 'total' => 100, 'amount_paid' => 60, 'balance_due' => 40,
            ]);
        }

        $this->actingAs($frontDesk)->get(route('reports.management'))->assertForbidden();
        $this->actingAs($director)->get(route('reports.management', ['state' => 'Due today']))
            ->assertOk()->assertSee('DUE-NOW')->assertDontSee('AGED')->assertDontSee('DRAFT-EXCLUDED');
        $this->get(route('reports.management', ['state' => 'Due soon']))
            ->assertOk()->assertSee('DUE-SEVEN')->assertDontSee('DUE-EIGHT');
        $this->actingAs($executive)->get(route('reports.management', ['state' => 'Overdue']))
            ->assertOk()->assertSee('AGED')->assertSee('30 days')->assertDontSee('DUE-NOW');

        $this->artisan('crm:send-management-reminders')->assertSuccessful();
        $this->artisan('crm:send-management-reminders')->assertSuccessful();
        $notices = CrmNotification::query()->where('type', 'management_obligations')->get();
        $this->assertEqualsCanonicalizing([$director->id, $executive->id], $notices->pluck('user_id')->all());
        $this->assertStringContainsString('1 overdue, 1 due today, 1 due', $notices->first()->body);
    }

    public function test_confirmed_payments_change_creditor_balances_and_proposals_do_not(): void
    {
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $this->actingAs($director)->post(route('ledger.entries.store'), [
            'type' => 'creditor', 'name' => 'Example supplier', 'amount' => 1000,
            'proposed' => 700, 'confirmed_paid' => 200, 'due_date' => today()->toDateString(),
        ])->assertSessionHasNoErrors();
        $entry = LedgerEntry::query()->firstOrFail();
        $this->assertSame('800.00', $entry->balance);
        $this->assertSame('Part paid', $entry->status);
        $this->get(route('reports.management', ['group' => 'payable', 'state' => 'Due today']))
            ->assertOk()->assertSee('Example supplier')->assertSee('800.00');

        $this->put(route('ledger.entries.update', $entry), [
            'amount' => 1000, 'proposed' => 0, 'confirmed_paid' => 1000,
        ])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $entry->fresh()->status);
        $this->get(route('reports.management'))->assertOk()->assertDontSee('Example supplier');
    }

    public function test_only_director_can_record_finalised_payroll_settlement(): void
    {
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $executive = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $administrator = User::factory()->create(['role' => User::ROLE_BUSINESS_ADMIN, 'is_active' => true]);
        $run = PayrollRun::query()->create([
            'reference' => 'PAY-DEMO', 'period_month' => today()->startOfMonth(),
            'status' => PayrollRun::STATUS_FINALISED, 'prepared_by' => $director->id,
            'net_total' => 900, 'paye_total' => 50, 'enpf_total' => 25, 'employer_enpf_total' => 25,
        ]);
        $url = route('payroll.obligations.update', [$run, 'enpf']);
        $settlement = ['due_on' => today()->toDateString(), 'settled_on' => today()->toDateString(), 'settlement_reference' => 'DEMO-RECEIPT'];

        $this->actingAs($executive)->put($url, $settlement)->assertForbidden();
        $this->actingAs($administrator)->put($url, $settlement)->assertForbidden();
        $this->actingAs($director)->get(route('payroll.show', $run))
            ->assertOk()->assertSee('Payroll obligations')->assertSee('Save ENPF');
        $this->put($url, $settlement)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_obligations', ['payroll_run_id' => $run->id, 'kind' => 'enpf', 'settlement_reference' => 'DEMO-RECEIPT']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payroll_obligation_updated', 'user_id' => $director->id]);
        $this->assertSame('25.00', $run->fresh()->employer_enpf_total);
        $this->get(route('reports.management', ['group' => 'payroll']))
            ->assertOk()->assertSee('Net wages')->assertDontSee('ENPF');
    }
}
