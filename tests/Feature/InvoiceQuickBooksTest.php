<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\User;
use Database\Seeders\ChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Invoices are now created directly, QuickBooks style, instead of only from
 * job cards.
 */
class InvoiceQuickBooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_create_form_renders_quickbooks_fields(): void
    {
        $this->actingAs($this->admin())->get(route('invoices.create'))
            ->assertOk()
            ->assertSee('Customer')
            ->assertSee('Add product or service')
            ->assertSee('Invoice date')
            ->assertSee('Invoice number')
            ->assertSee('data-invoice-add-customer', false)
            ->assertSee('Leave blank to assign the next available number on save.')
            ->assertSee('Balance due')
            ->assertSee('Save draft')
            ->assertSee('Save &amp; issue', false)
            ->assertSee('P.O. No.')
            ->assertSee('Bill To')
            ->assertSee('Ship To')
            ->assertSee('Customer Message')
            ->assertSee('Net 30');
    }

    public function test_an_invoice_can_be_created_directly_with_quickbooks_fields(): void
    {
        $client = $this->client();

        $response = $this->actingAs($this->admin())->post(route('invoices.store'), [
            'client_id' => $client->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'terms' => 'Net 30',
            'po_number' => 'PO-7788',
            'ship_to' => 'Warehouse 4',
            'customer_message' => 'Thanks for your business.',
            'items' => [
                ['description' => 'Network installation', 'quantity' => 2, 'unit_price' => 500, 'taxable' => 1],
            ],
        ]);

        $invoice = Invoice::query()->firstOrFail();

        $response->assertRedirect(route('invoices.show', $invoice));

        $this->assertSame('PO-7788', $invoice->po_number);
        $this->assertSame('Net 30', $invoice->terms);
        $this->assertSame('Warehouse 4', $invoice->ship_to);
        $this->assertSame('Thanks for your business.', $invoice->customer_message);
        $this->assertStringStartsWith('INV-', $invoice->invoice_number);

        // Totals come from the shared calculator, not the form.
        $this->assertSame(1000.00, (float) $invoice->subtotal);
        $this->assertSame(150.00, (float) $invoice->vat_total);
        $this->assertSame(1150.00, (float) $invoice->total);
        $this->assertCount(1, $invoice->items);
    }

    public function test_an_issued_invoice_posts_to_the_ledger(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);

        $this->actingAs($this->admin())->post(route('invoices.store'), [
            'client_id' => $this->client()->id,
            'status' => Invoice::STATUS_ISSUED,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'items' => [
                ['description' => 'Consulting', 'quantity' => 1, 'unit_price' => 1000, 'taxable' => 1],
            ],
        ]);

        $invoice = Invoice::query()->firstOrFail();

        $this->assertNotNull($invoice->issued_at);

        $entry = JournalEntry::query()->where('source_type', Invoice::class)->where('source_id', $invoice->id)->first();

        $this->assertNotNull($entry, 'Issued invoice did not post to the ledger.');
        $this->assertTrue($entry->isBalanced());
    }

    public function test_a_draft_invoice_does_not_post_to_the_ledger(): void
    {
        $this->seed(ChartOfAccountsSeeder::class);

        $this->actingAs($this->admin())->post(route('invoices.store'), [
            'client_id' => $this->client()->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'items' => [
                ['description' => 'Consulting', 'quantity' => 1, 'unit_price' => 1000, 'taxable' => 1],
            ],
        ]);

        $this->assertSame(0, JournalEntry::query()->count());
    }

    public function test_the_printed_invoice_uses_the_quickbooks_layout(): void
    {
        $this->actingAs($this->admin())->post(route('invoices.store'), [
            'client_id' => $this->client()->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'po_number' => 'PO-PRINT-1',
            'customer_message' => 'Printed message here',
            'items' => [
                ['description' => 'Printed line', 'quantity' => 1, 'unit_price' => 100, 'taxable' => 1],
            ],
        ]);

        $invoice = Invoice::query()->firstOrFail();

        $this->actingAs($this->admin())->get(route('invoices.print', $invoice))
            ->assertOk()
            ->assertSee('Tax Invoice')
            ->assertSee('Bill To')
            ->assertSee('NOT FOR PAYMENT')
            ->assertSee('Payment details')
            ->assertSee('P.O. No.')
            ->assertSee('Customer Message')
            ->assertSee('PO-PRINT-1')
            ->assertSee('Printed message here');
    }

    public function test_four_roles_can_create_standalone_invoices_without_granting_it_or_business_admin_other_finance_access(): void
    {
        $it = Department::query()->create(['name' => 'IT', 'slug' => 'it', 'is_active' => true, 'is_it_department' => true]);
        $client = $this->client();
        $roles = [User::ROLE_RECEPTION, User::ROLE_DIRECTOR, User::ROLE_BUSINESS_ADMIN, User::ROLE_DEPARTMENT_USER];

        foreach ($roles as $role) {
            $actor = User::factory()->create([
                'role' => $role,
                'is_active' => true,
                'department_id' => $role === User::ROLE_DEPARTMENT_USER ? $it->id : null,
            ]);
            $this->actingAs($actor)->get(route('invoices.index'))->assertOk()->assertSee('New Invoice');
            $form = $this->get(route('invoices.create'))->assertOk()->assertSee('Save draft');
            if ($role !== User::ROLE_RECEPTION) {
                $form->assertDontSee('Save &amp; issue', false);
            }
            $payload = [
                'client_id' => $client->id,
                'status' => Invoice::STATUS_DRAFT,
                'issue_date' => '2026-12-07',
                'due_date' => '2027-01-06',
                'items' => [['description' => 'Standalone service', 'quantity' => 1, 'unit_price' => 450]],
            ];
            $response = $this->post(route('invoices.store'), $payload);
            $invoice = Invoice::query()->where('created_by', $actor->id)->sole();
            $response->assertRedirect(route('invoices.show', $invoice));
            $this->assertNull($invoice->sales_quotation_id);
            $this->assertNull($invoice->job_card_id);
            $this->get(route('invoices.show', $invoice))->assertOk();
            $this->get(route('invoices.edit', $invoice))->assertOk();
            $this->get(route('invoices.pdf', $invoice))->assertDownload();
            if (in_array($role, [User::ROLE_BUSINESS_ADMIN, User::ROLE_DEPARTMENT_USER], true)) {
                $this->get(route('ledger.index'))->assertForbidden();
                $other = Invoice::query()->where('created_by', '<>', $actor->id)->firstOrFail();
                $this->get(route('invoices.show', $other))->assertForbidden();
                $this->get(route('invoices.pdf', $other))->assertForbidden();
                $this->put(route('invoices.update', $other), $payload)->assertForbidden();
            }
            if ($role !== User::ROLE_RECEPTION) {
                $this->postJson(route('invoices.store'), array_replace($payload, ['status' => Invoice::STATUS_ISSUED]))
                    ->assertUnprocessable()->assertJsonValidationErrors('status');
                $this->post(route('invoices.issue', $invoice))->assertForbidden();
            }
        }

        $employee = User::factory()->create(['role' => User::ROLE_DEPARTMENT_USER, 'is_active' => true, 'department_id' => null]);
        $this->actingAs($employee)->get(route('invoices.index'))->assertForbidden();
        $this->get(route('invoices.create'))->assertForbidden();
        $this->post(route('invoices.store'), [])->assertForbidden();

        $md = User::factory()->create(['role' => User::ROLE_MANAGING_DIRECTOR, 'is_active' => true]);
        $this->actingAs($md)->get(route('invoices.index'))->assertOk()->assertDontSee('New Invoice');
        $this->post(route('invoices.store'), [])->assertForbidden();
    }

    public function test_a_saved_invoice_attaches_a_private_template_pdf_without_duplicating_it_on_download(): void
    {
        config(['company.invoice.vat_registration' => 'TEST-VAT', 'company.bank' => []]);

        $this->actingAs($this->admin())->post(route('invoices.store'), [
            'client_id' => $this->client()->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => '2026-12-07',
            'due_date' => '2027-01-06',
            'notes' => 'Keep this internal',
            'items' => [['description' => 'Template line item', 'quantity' => 1, 'unit_price' => 100, 'taxable' => 1]],
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::query()->sole();
        $pdf = $invoice->documents()->where('category', Document::CATEGORY_FINANCE_RECORD)->sole();
        $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($pdf->path));
        $this->assertStringContainsString('/Subtype /Image', Storage::disk('local')->get($pdf->path));
        $this->get(route('invoices.pdf', $invoice))->assertDownload($pdf->original_name);
        $this->assertSame(1, $invoice->documents()->count());
        $this->get(route('invoices.print', $invoice))->assertOk()
            ->assertSee('data-document-letterhead', false)
            ->assertSee('TEST-VAT')->assertSee('Template line item')->assertSee('SZL 115.00')
            ->assertDontSee('Keep this internal');
    }

    public function test_invoice_creators_can_quick_add_customers_without_client_admin_access(): void
    {
        $it = Department::query()->create(['name' => 'IT', 'slug' => 'it', 'is_active' => true, 'is_it_department' => true]);
        $actor = User::factory()->create(['role' => User::ROLE_DEPARTMENT_USER, 'is_active' => true, 'department_id' => $it->id]);
        $this->actingAs($actor)->postJson(route('invoices.customers.store'), ['name' => ''])->assertUnprocessable()
            ->assertJsonValidationErrors('name');

        $customer = $this->postJson(route('invoices.customers.store'), [
            'name' => 'New Billing Customer',
            'billing_email' => 'billing@example.com',
            'address' => '10 Billing Street',
            'is_active' => false,
            'notes' => 'Do not apply arbitrary fields',
        ])->assertCreated()->assertJsonPath('name', 'New Billing Customer')->assertJsonPath('address', '10 Billing Street')->json('id');
        $this->assertDatabaseHas('clients', ['id' => $customer, 'is_active' => true, 'created_by' => $actor->id, 'notes' => null]);
        $this->post(route('clients.store'), ['name' => 'Not an admin'])->assertForbidden();

        $payload = [
            'client_id' => $customer,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'items' => [['description' => 'First item', 'quantity' => 1, 'unit_price' => 100]],
        ];
        $this->post(route('invoices.store'), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['client_id' => $customer]);
        $this->assertDatabaseCount('invoices', 1);

        $unrelated = User::factory()->create(['role' => User::ROLE_DEPARTMENT_USER, 'is_active' => true]);
        $this->actingAs($unrelated)->postJson(route('invoices.customers.store'), ['name' => 'Denied'])->assertForbidden();
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_invoice_numbers_are_visible_unique_and_use_the_highest_existing_sequence(): void
    {
        $year = now()->format('Y');
        $prefix = 'INV-'.$year.'-';
        $this->actingAs($this->admin());
        $base = [
            'client_id' => $this->client()->id,
            'status' => Invoice::STATUS_DRAFT,
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'items' => [['description' => 'Line', 'quantity' => 1, 'unit_price' => 100]],
        ];
        foreach ([$prefix.'10000', $prefix.'0003', $prefix.'OTHER', 'OLD-633'] as $manual) {
            $this->post(route('invoices.store'), $base + ['invoice_number' => $manual])->assertSessionHasNoErrors();
        }

        $this->get(route('invoices.create'))->assertOk()->assertSee($prefix.'10001');
        $this->postJson(route('invoices.store'), $base + ['invoice_number' => 'OLD-633'])
            ->assertUnprocessable()->assertJsonValidationErrors('invoice_number');
        $this->post(route('invoices.store'), $base)->assertSessionHasNoErrors();
        $new = Invoice::query()->where('invoice_number', $prefix.'10001')->sole();
        $this->get(route('invoices.print', $new))->assertOk()->assertSee($prefix.'10001');
        $this->get(route('invoices.pdf', $new))->assertDownload($prefix.'10001.pdf');
        $this->assertDatabaseCount('invoices', 5);
    }

    private function admin(): User
    {
        return User::query()->firstOrCreate(
            ['email' => 'invoice.admin@example.com'],
            [
                'name' => 'Invoice Admin',
                'password' => 'password',
                'role' => User::ROLE_RECEPTION,
                'is_active' => true,
            ],
        );
    }

    private function client(): Client
    {
        return Client::query()->firstOrCreate(
            ['client_code' => 'CLT-QB'],
            ['name' => 'QB Client', 'is_active' => true],
        );
    }
}
