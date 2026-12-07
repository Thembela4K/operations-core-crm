<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PurchaseRecord;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceHistoryProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_can_be_edited_and_issued_but_issued_invoice_keeps_its_journal(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->actingAs($this->reception());
        $payload = $this->invoicePayload();
        $this->post(route('invoices.store'), $payload)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();

        $payload['status'] = Invoice::STATUS_ISSUED;
        $payload['items'][0]['unit_price'] = 120;
        $this->put(route('invoices.update', $invoice), $payload)->assertSessionHasNoErrors();
        $this->assertSame('120.00', $invoice->fresh()->total);
        $this->assertNotNull($invoice->fresh()->issued_at);
        $this->assertSame(120.0, $this->journalFor(Invoice::class, $invoice->id)->totalDebit());

        $this->get(route('invoices.edit', $invoice))->assertForbidden();
        $this->delete(route('invoices.destroy', $invoice))->assertForbidden();
        $this->post(route('invoices.mark-sent', $invoice))->assertSessionHasNoErrors();
        $this->assertSame(Invoice::STATUS_SENT, $invoice->fresh()->status);
    }

    public function test_unposted_independent_draft_can_be_discarded(): void
    {
        $this->actingAs($this->reception())->post(route('invoices.store'), $this->invoicePayload())->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();

        $this->delete(route('invoices.destroy', $invoice))->assertRedirect(route('invoices.index'));
        $this->assertModelMissing($invoice);
    }

    public function test_payments_stay_within_balance_and_keep_payment_history(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->actingAs($this->reception());
        $payload = $this->invoicePayload();
        $payload['status'] = Invoice::STATUS_ISSUED;
        $this->post(route('invoices.store'), $payload)->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();

        $payment = ['payment_date' => now()->toDateString(), 'amount' => 40, 'method' => 'Bank Transfer', 'reference' => 'EXAMPLE-01'];
        $this->post(route('payments.store', $invoice), $payment)->assertSessionHasNoErrors();
        $this->post(route('payments.store', $invoice), $payment)->assertSessionHasErrors('reference');
        $this->post(route('payments.store', $invoice), array_replace($payment, ['amount' => 61, 'reference' => 'EXAMPLE-02']))->assertSessionHasErrors('amount');
        $this->post(route('payments.store', $invoice), array_replace($payment, ['amount' => 60, 'reference' => 'EXAMPLE-02']))->assertSessionHasNoErrors();

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame('100.00', $invoice->fresh()->amount_paid);
        $this->assertCount(2, $invoice->payments);
        foreach ($invoice->payments as $receipt) {
            $this->assertTrue($this->journalFor(Payment::class, $receipt->id)->isBalanced());
        }
        $this->delete(route('invoices.destroy', $invoice))->assertForbidden();
        $this->assertDatabaseCount('payments', 2);
    }

    public function test_purchase_posts_on_receipt_and_remains_readable_but_locked(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->actingAs($this->reception());
        $payload = ['title' => 'Office equipment', 'amount' => 300, 'status' => PurchaseRecord::STATUS_PLANNED];
        $this->post(route('purchases.store'), $payload)->assertSessionHasNoErrors();
        $purchase = PurchaseRecord::query()->firstOrFail();
        $this->assertDatabaseCount('journal_entries', 0);

        $payload['status'] = PurchaseRecord::STATUS_RECEIVED;
        $this->put(route('purchases.update', $purchase), $payload)->assertSessionHasNoErrors();
        $this->assertSame(300.0, $this->journalFor(PurchaseRecord::class, $purchase->id)->totalDebit());
        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('locked to preserve');
        $this->get(route('purchases.edit', $purchase))->assertForbidden();
        $this->delete(route('purchases.destroy', $purchase))->assertForbidden();
    }

    public function test_unposted_expense_posts_when_recorded_and_still_accepts_receipts(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);
        $this->actingAs($this->reception());
        $payload = [
            'category' => 'Rent', 'payee' => 'Example payee', 'expense_date' => now()->toDateString(),
            'amount' => 300, 'vat_amount' => 0, 'status' => 'Pending',
        ];
        $this->post(route('expenses.store'), $payload)->assertSessionHasNoErrors();
        $expense = Expense::query()->firstOrFail();
        $this->assertDatabaseCount('journal_entries', 0);

        $payload['status'] = 'Recorded';
        $this->put(route('expenses.update', $expense), $payload)->assertSessionHasNoErrors();
        $this->assertSame(300.0, $this->journalFor(Expense::class, $expense->id)->totalDebit());
        $this->get(route('expenses.edit', $expense))->assertOk()->assertSee('Upload Receipt')->assertDontSee('Save Expense');
        $this->delete(route('expenses.destroy', $expense))->assertForbidden();
    }

    private function reception(): User
    {
        return User::query()->create([
            'name' => 'Finance test user', 'email' => 'finance-protection@example.test',
            'password' => 'test-password', 'role' => User::ROLE_RECEPTION, 'is_active' => true,
        ]);
    }

    private function invoicePayload(): array
    {
        $client = Client::query()->create(['name' => 'Example client', 'client_code' => 'CLT-EXAMPLE']);

        return [
            'client_id' => $client->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'items' => [['description' => 'Service', 'quantity' => 1, 'unit_price' => 100, 'taxable' => 0]],
        ];
    }

    private function journalFor(string $source, int $id): JournalEntry
    {
        return JournalEntry::query()->where('source_type', $source)->where('source_id', $id)->firstOrFail();
    }
}
