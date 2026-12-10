<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\PurchaseRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Services\FinanceRecordPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DebtorsCreditorsScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_ledger_shows_each_source_pdf_but_only_forwards_monthly_packs(): void
    {
        $client = Client::query()->create(['name' => 'Test customer', 'client_code' => 'LED-C1']);
        $invoice = Invoice::query()->create([
            'client_id' => $client->id, 'invoice_number' => 'LED-I1', 'status' => Invoice::STATUS_ISSUED,
            'issue_date' => today(), 'due_date' => today()->addDays(7), 'total' => 100, 'balance_due' => 70,
        ]);
        $supplier = Supplier::query()->create(['name' => 'Test supplier', 'supplier_code' => 'LED-S1']);
        $purchase = PurchaseRecord::query()->create([
            'supplier_id' => $supplier->id, 'purchase_number' => 'LED-P1', 'title' => 'Office tools',
            'status' => 'Ordered', 'purchase_date' => today(), 'expected_date' => today()->addDays(7), 'amount' => 45,
        ]);
        $expense = Expense::query()->create([
            'expense_number' => 'LED-E1', 'category' => 'Office', 'payee' => 'Test payee',
            'expense_date' => today(), 'amount' => 22, 'total_amount' => 22, 'status' => 'Pending',
        ]);
        $entry = LedgerEntry::query()->create([
            'type' => LedgerEntry::TYPE_CREDITOR, 'name' => 'Test manual creditor', 'reference' => 'LED-M1',
            'amount' => 80, 'proposed' => 20, 'balance' => 60, 'entry_date' => today(),
        ]);

        $director = $this->employee(User::ROLE_DIRECTOR);
        $page = $this->actingAs($director)->get(route('ledger.index'))->assertOk()
            ->assertSee('Still to collect')->assertSee('Remaining balance')
            ->assertSee('Proposed: E20.00', false)
            ->assertSee('Purchase and expense documents')->assertSee('Open expenses statement')
            ->assertSee('Print full ledger')
            ->assertDontSee(route('forwardings.store'), false);
        $md = $this->employee(User::ROLE_MANAGING_DIRECTOR);
        $readOnlyPage = $this->actingAs($md)
            ->get(route('ledger.index'))->assertOk();

        $this->actingAs($director)->get(route('ledger.index', ['month' => today()->format('Y-m')]))
            ->assertOk()->assertSee(route('ledger.month.forward', today()->format('Y-m')), false);
        $this->actingAs($md)->get(route('ledger.index', ['month' => today()->format('Y-m')]))
            ->assertOk()->assertDontSee(route('ledger.month.forward', today()->format('Y-m')), false);

        foreach (['invoice' => $invoice, 'purchase' => $purchase, 'expense' => $expense, 'ledger' => $entry] as $kind => $source) {
            $params = ['kind' => $kind, 'record' => $source->id];
            $page->assertSee(route('finance-records.pdf', $params), false)
                ->assertDontSee(route('finance-records.forward', $params), false);
            $readOnlyPage->assertSee(route('finance-records.pdf', $params), false)
                ->assertDontSee(route('finance-records.forward', $params), false);
        }
    }

    public function test_creating_and_editing_manual_entries_refreshes_the_individual_pdf(): void
    {
        Storage::fake('local');

        $this->actingAs($this->employee(User::ROLE_DIRECTOR))->post(route('ledger.entries.store'), [
            'type' => 'creditor', 'name' => 'Test creditor', 'amount' => 200, 'proposed' => 50,
        ])->assertSessionHasNoErrors();
        $entry = LedgerEntry::query()->sole();
        $this->assertSame('200.00', $entry->balance);
        $pdfs = app(FinanceRecordPdfService::class);
        $first = $pdfs->versions($entry)->sole();
        $firstBytes = Storage::disk('local')->get($first->path);
        $this->assertStringStartsWith('%PDF-', $firstBytes);

        $this->put(route('ledger.entries.update', $entry), [
            'amount' => 200, 'proposed' => 60, 'confirmed_paid' => 30,
        ])->assertSessionHasNoErrors();
        $this->assertSame('170.00', $entry->fresh()->balance);
        $this->assertSame(2, $pdfs->versions($entry)->count());
        $latest = $pdfs->versions($entry)->latest('id')->firstOrFail();
        $this->assertNotSame($first->path, $latest->path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($latest->path));
        $this->assertSame($firstBytes, Storage::disk('local')->get($first->path));
    }

    private function employee(string $role): User
    {
        return User::query()->create([
            'name' => 'Ledger test user', 'email' => $role.'-ledger@example.test',
            'password' => 'test-password', 'role' => $role, 'is_active' => true,
        ]);
    }
}
