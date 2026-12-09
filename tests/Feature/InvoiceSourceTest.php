<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\SalesQuotation;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceSourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tender_invoice_bills_a_percentage_of_the_contract(): void
    {
        $user = $this->user('Director', 'director.source@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'CL-9', 'name' => 'Ministry of Works', 'is_active' => true]);
        $tender = TenderProposal::query()->create([
            'tender_reference' => 'TDR-SRC-1', 'title' => 'Road works', 'owner' => $user->name,
            'received_date' => '2026-01-05', 'closing_date' => '2026-02-05', 'status' => 'Assigned',
            'priority' => 'High', 'rating' => 0, 'risk' => 'Low', 'progress_percent' => 0,
            'budget' => 100000, 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->post(route('invoices.store'), [
            'client_id' => $client->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'source_type' => 'tender',
            'tender_proposal_id' => $tender->id,
            'segment_percentage' => 40,
            'items' => [['description' => 'placeholder', 'quantity' => 1, 'unit_price' => 0]],
        ])->assertRedirect();

        $invoice = Invoice::query()->latest('id')->firstOrFail();
        $this->assertSame('tender', $invoice->source_type);
        $this->assertSame($tender->id, $invoice->tender_proposal_id);
        $this->assertSame('40000.00', number_format((float) $invoice->subtotal, 2, '.', ''));
        $this->assertSame(1, $invoice->items()->count());
        $this->assertStringContainsString('40%', $invoice->items()->first()->description);
    }

    public function test_a_quotation_source_pulls_the_customer(): void
    {
        $user = $this->user('Director', 'director.q@example.com', User::ROLE_DIRECTOR);
        $client = Client::query()->create(['client_code' => 'CL-10', 'name' => 'Ministry of Health', 'is_active' => true]);
        $quotation = SalesQuotation::query()->create([
            'quotation_number' => 'SQ-1',
            'title' => 'Network upgrade', 'client_id' => $client->id, 'department_id' => $user->department_id,
            'status' => 'Approved', 'issue_date' => now()->toDateString(), 'valid_until' => now()->addDays(20)->toDateString(),
            'subtotal' => 1000, 'vat_total' => 150, 'total' => 1150, 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->get(route('invoices.create', ['source' => 'quotation', 'source_id' => $quotation->id]))
            ->assertOk()
            ->assertSee('Ministry of Health');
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
