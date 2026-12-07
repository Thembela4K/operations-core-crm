<?php

namespace Tests\Feature;

use App\Models\CrmNotification;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Forwarding;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Services\FinanceRecordPdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinanceRecordForwardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_monthly_pack_covers_both_sides_and_keeps_the_forwarded_snapshot(): void
    {
        Storage::fake('local');
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $md = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $debtor = LedgerEntry::query()->create([
            'name' => 'December customer', 'type' => 'debtor', 'reference' => 'TEST-D-01',
            'amount' => 120, 'balance' => 120, 'entry_date' => '2026-12-01',
        ]);
        LedgerEntry::query()->create([
            'name' => 'December supplier', 'type' => 'creditor', 'amount' => 80,
            'balance' => 80, 'entry_date' => '2026-12-31',
        ]);
        LedgerEntry::query()->create([
            'name' => 'January supplier', 'type' => 'creditor', 'amount' => 999,
            'balance' => 999, 'entry_date' => '2027-01-01',
        ]);

        $this->actingAs($director)->get(route('ledger.index', ['month' => '2026-12']))
            ->assertOk()->assertSee('December customer')->assertSee('December supplier')->assertDontSee('January supplier')
            ->assertSee(route('ledger.month.forward', '2026-12'), false);
        $pdf = $this->get(route('ledger.month.pdf', '2026-12'))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertDatabaseCount('forwardings', 0);

        $this->post(route('finance-records.forward', ['kind' => 'ledger', 'record' => $debtor->id]))->assertNotFound();
        $this->post(route('ledger.month.forward', '2026-12'))->assertSessionHas('success');
        $forwarding = Forwarding::query()->sole();
        $this->assertSame('ledger_month', $forwarding->forwardable_type);
        $this->assertSame(202612, (int) $forwarding->forwardable_id);
        $notice = CrmNotification::query()->where('user_id', $md->id)->sole();
        $this->assertSame('2026-12', $notice->data['month']);
        $this->assertSame(route('ledger.month.archive', $forwarding, false), $notice->action_url);
        $document = Document::query()->findOrFail($notice->data['document_id']);
        $path = $document->path;
        $original = Storage::disk('local')->get($path);
        $this->assertStringStartsWith('%PDF-', $original);

        $debtor->update(['balance' => 50]);
        $this->actingAs($md)->get($notice->action_url)->assertDownload('Debtors-and-Creditors-2026-12.pdf');
        $this->assertSame($original, Storage::disk('local')->get($path));
        $this->post(route('ledger.month.forward', '2026-12'))->assertForbidden();
    }

    public function test_creation_of_a_source_expense_attaches_a_private_creditor_pdf(): void
    {
        Storage::fake('local');
        $expense = Expense::query()->create([
            'expense_number' => 'TEST-EXP-01', 'category' => 'Office Supplies', 'expense_type' => 'Operational',
            'payee' => 'Example Supplier', 'expense_date' => '2026-12-07', 'amount' => 80,
            'total_amount' => 80, 'status' => 'Recorded',
        ]);
        $document = app(FinanceRecordPdfService::class)->versions($expense)->sole();
        $this->assertSame(Document::CATEGORY_FINANCE_RECORD, $document->category);
        $this->assertSame('Creditor PDF', $document->title);
        Storage::disk('local')->assertExists($document->path);
        $this->assertDatabaseMissing('document_texts', ['document_id' => $document->id]);
    }

    public function test_no_notification_is_created_without_an_active_managing_director(): void
    {
        Storage::fake('local');
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $entry = LedgerEntry::query()->create([
            'type' => 'creditor', 'name' => 'Example Supplier', 'amount' => 80, 'entry_date' => '2026-12-07',
        ]);

        $this->actingAs($director)->post(route('ledger.month.forward', '2026-12'))
            ->assertSessionHas('warning');
        $this->assertDatabaseCount('forwardings', 0);
    }
}
