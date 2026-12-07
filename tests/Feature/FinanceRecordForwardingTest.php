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

    public function test_forwarding_references_one_record_and_preserves_the_pdf_version(): void
    {
        Storage::fake('local');
        $director = User::factory()->create(['role' => User::ROLE_DIRECTOR, 'is_active' => true]);
        $md = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $this->actingAs($director)->post(route('ledger.entries.store'), [
            'name' => 'Example Ltd', 'type' => 'debtor', 'reference' => 'TEST-D-01',
            'amount' => 120, 'balance' => 120,
        ])->assertSessionHasNoErrors();
        $entry = LedgerEntry::query()->firstOrFail();
        $pdfs = app(FinanceRecordPdfService::class);
        $original = $pdfs->versions($entry)->sole();
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($original->path));

        $params = ['kind' => 'ledger', 'record' => $entry->id];
        $this->post(route('finance-records.forward', $params))->assertSessionHas('success');
        $forwarding = Forwarding::query()->sole();
        $this->assertSame($entry->id, (int) $forwarding->forwardable_id);
        $this->assertSame($entry->getMorphClass(), $forwarding->forwardable_type);
        $notice = CrmNotification::query()->where('user_id', $md->id)->sole();
        $this->assertSame($original->id, $notice->data['document_id']);
        $this->assertSame(route('finance-records.pdf', $params + ['version' => $original->id], false), $notice->action_url);

        $this->put(route('ledger.entries.update', $entry), ['amount' => 120, 'balance' => 80])->assertSessionHasNoErrors();
        $this->assertNotSame($original->id, $pdfs->versions($entry)->latest('id')->firstOrFail()->id);
        Storage::disk('local')->assertExists($original->path);

        $this->actingAs($md)->get($notice->action_url)->assertDownload('TEST-D-01.pdf');
        $this->post(route('finance-records.forward', $params))->assertForbidden();
        $this->actingAs($director)->delete(route('ledger.entries.destroy', $entry))->assertRedirect();
        $this->actingAs($md)->get($notice->action_url)->assertDownload('TEST-D-01.pdf');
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

        $this->actingAs($director)->post(route('finance-records.forward', ['kind' => 'ledger', 'record' => $entry->id]))
            ->assertSessionHas('warning');
        $this->assertDatabaseCount('forwardings', 0);
    }
}
