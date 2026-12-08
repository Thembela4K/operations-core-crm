<?php

namespace Tests\Feature;

use App\Mail\InvoiceDueReminderMail;
use App\Models\CatalogItem;
use App\Models\Client;
use App\Models\Department;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceReminderAndCodesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_client_is_emailed_once_when_the_invoice_falls_due(): void
    {
        Mail::fake();

        $client = Client::query()->create([
            'client_code' => 'CL-1',
            'name' => 'Ministry of Health',
            'email' => 'finance@health.example',
            'is_active' => true,
        ]);

        $invoice = Invoice::query()->create([
            'client_id' => $client->id,
            'invoice_number' => 'INV-DUE-1',
            'status' => 'Issued',
            'issue_date' => now()->subDays(25)->toDateString(),
            'due_date' => now()->addDays(2)->toDateString(),
            'total' => 1200,
            'amount_paid' => 0,
            'balance_due' => 1200,
            'subtotal' => 1043.48,
            'vat_total' => 156.52,
        ]);

        $this->artisan('invoices:remind-due')->assertExitCode(0);
        Mail::assertSent(InvoiceDueReminderMail::class, 1);

        // A second run does not nag the same client twice.
        $this->artisan('invoices:remind-due')->assertExitCode(0);
        Mail::assertSent(InvoiceDueReminderMail::class, 1);
    }

    public function test_a_catalog_item_carries_a_code(): void
    {
        $finance = $this->user('Front Desk', 'desk.code@example.com', User::ROLE_RECEPTION);

        $this->actingAs($finance)->post(route('catalog-items.store'), [
            'type' => array_key_first(CatalogItem::TYPES),
            'name' => 'Laptop',
            'code' => 'LAP-001',
            'unit_price' => 12000,
            'taxable' => 1,
            'is_active' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('catalog_items', ['name' => 'Laptop', 'code' => 'LAP-001']);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => 'admin-reception'],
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
