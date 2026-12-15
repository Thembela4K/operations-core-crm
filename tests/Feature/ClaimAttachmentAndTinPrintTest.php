<?php

namespace Tests\Feature;

use App\Models\Claim;
use App\Models\Client;
use App\Models\Department;
use App\Models\Payment;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ClaimAttachmentAndTinPrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_receipt_can_be_attached_to_a_claim(): void
    {
        Storage::fake('local');
        $officer = $this->user('Officer', 'officer.rec@example.com', User::ROLE_DEPARTMENT_USER);
        $office = $this->user('Office Administrator', 'office.rec@example.com', User::ROLE_OFFICE_ADMIN);

        $claim = Claim::query()->create([
            'claim_number' => 'CLM-2026-001', 'user_id' => $officer->id, 'title' => 'Fuel to site',
            'category' => 'Fuel', 'amount' => 450, 'status' => 'Submitted', 'submitted_at' => now(),
        ]);

        $this->actingAs($officer)->post(route('documents.store'), [
            'module' => 'claim',
            'record_id' => $claim->id,
            'title' => 'Fuel slip',
            'document' => UploadedFile::fake()->create('fuel-slip.pdf', 30, 'application/pdf'),
        ])->assertRedirect();

        $this->assertSame(1, $claim->documents()->count());

        $this->actingAs($office)->get(route('claims.show', $claim))
            ->assertOk()
            ->assertSee('Receipts and attachments')
            ->assertSee('Fuel slip');
    }

    public function test_tin_prints_on_invoice_statement_and_receipt(): void
    {
        $director = $this->user('Director', 'director.print@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['name' => 'Client Co', 'client_code' => 'CLT-TIN2', 'tin_number' => 'TIN-INV-900', 'is_active' => true]);

        $invoice = Invoice::query()->create([
            'client_id' => $client->id, 'invoice_number' => 'INV-TIN-1', 'status' => Invoice::STATUS_ISSUED,
            'issue_date' => '2026-12-01', 'due_date' => '2026-12-31', 'subtotal' => 100, 'vat_total' => 15, 'total' => 115,
            'amount_paid' => 0, 'balance_due' => 115,
        ]);

        $this->actingAs($director)->get(route('invoices.print', $invoice))
            ->assertOk()
            ->assertSee('TIN-INV-900');

        $this->actingAs($director)->get(route('statements.show', $client))
            ->assertOk()
            ->assertSee('TIN-INV-900');

        $payment = Payment::query()->create([
            'invoice_id' => $invoice->id, 'payment_number' => 'PAY-TIN-1', 'payment_date' => '2026-12-05',
            'amount' => 50, 'method' => 'Cash', 'recorded_by' => $director->id,
        ]);

        $lines = app(\App\Services\OfficialDocumentService::class)->paymentLines($payment);
        $this->assertContains('Client TIN: TIN-INV-900', $lines);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'ops'], ['name' => 'Operations', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password', 'role' => $role,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
