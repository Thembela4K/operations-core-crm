<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The debtors and creditors table: Name, Amount, Status, Balance.
 */
class DebtorsCreditorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_debtors_show_amount_status_and_balance(): void
    {
        $user = $this->user('Admin', 'admin.ledger@example.com', User::ROLE_BUSINESS_ADMIN);
        $client = Client::query()->create(['client_code' => 'CLT-OWE', 'name' => 'Owing Client']);

        $this->invoice($client, 'INV-1', 1000, 250, '2099-01-01');   // part paid, not yet due
        $this->invoice($client, 'INV-2', 500, 500, '2026-11-01');    // unpaid and overdue
        $this->invoice($client, 'INV-3', 300, 300, '2099-01-01');    // outstanding, not due

        $this->actingAs($user)->get(route('ledger.index'))
            ->assertOk()
            ->assertSee('Owing Client')
            ->assertSee('Part paid')
            ->assertSee('Outstanding')
            ->assertSee('Overdue')
            ->assertSee('1,050.00', false);   // 250 + 500 + 300 balance
    }

    public function test_a_fully_paid_invoice_is_not_a_debtor(): void
    {
        $user = $this->user('Admin', 'admin.ledger2@example.com', User::ROLE_BUSINESS_ADMIN);
        $client = Client::query()->create(['client_code' => 'CLT-PAID', 'name' => 'Paid Client']);

        $this->invoice($client, 'INV-3', 1000, 0, '2026-11-01');

        $this->actingAs($user)->get(route('ledger.index'))
            ->assertOk()
            ->assertDontSee('Paid Client');
    }

    public function test_a_director_can_add_entries_and_notes(): void
    {
        $director = $this->user('Director', 'director.ledger@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($director)->post(route('ledger.entries.store'), [
            'type' => 'debtor',
            'name' => 'Walk-in Client',
            'reference' => 'INV-MANUAL-1',
            'amount' => 4000,
            'balance' => 1500,
            'status' => 'Part paid',
            'due_date' => '2026-12-20',
        ])->assertRedirect();

        $this->assertDatabaseHas('ledger_entries', [
            'type' => 'debtor',
            'name' => 'Walk-in Client',
            'balance' => 1500,
        ]);

        $this->actingAs($director)->post(route('ledger.entries.store'), [
            'type' => 'creditor',
            'name' => 'Cable Supplier',
            'amount' => 900,
            'balance' => 900,
            'status' => 'Outstanding',
        ])->assertRedirect();

        $this->actingAs($director)->post(route('ledger.notes'), [
            'notes' => 'Chasing the two oldest invoices this week.',
        ])->assertRedirect();

        $this->actingAs($director)->get(route('ledger.index'))
            ->assertOk()
            ->assertSee('Walk-in Client')
            ->assertSee('Cable Supplier')
            ->assertSee('Chasing the two oldest invoices this week.')
            ->assertSee('recorded by hand');

        // A recorded entry can be removed again.
        $entry = \App\Models\LedgerEntry::query()->where('name', 'Cable Supplier')->firstOrFail();
        $this->actingAs($director)->delete(route('ledger.entries.destroy', $entry))->assertRedirect();
        $this->assertDatabaseMissing('ledger_entries', ['id' => $entry->id]);
    }

    public function test_a_department_user_may_not_add_entries(): void
    {
        $officer = $this->user('Officer', 'officer.ledger@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($officer)->post(route('ledger.entries.store'), [
            'type' => 'debtor',
            'name' => 'Sneaky Entry',
            'amount' => 100,
            'balance' => 100,
            'status' => 'Outstanding',
        ])->assertForbidden();

        $this->actingAs($officer)->post(route('ledger.notes'), ['notes' => 'nope'])->assertForbidden();
    }

    private function invoice(Client $client, string $number, float $total, float $balance, string $due): void
    {
        Invoice::query()->create([
            'client_id' => $client->id,
            'invoice_number' => $number,
            'status' => Invoice::STATUS_ISSUED,
            'issue_date' => '2026-10-01',
            'due_date' => $due,
            'subtotal' => round($total / 1.15, 2),
            'vat_total' => round($total - ($total / 1.15), 2),
            'total' => $total,
            'amount_paid' => round($total - $balance, 2),
            'balance_due' => $balance,
        ]);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => Str::slug('Admin (Reception)')],
            ['name' => 'Admin (Reception)', 'is_active' => true],
        );

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
