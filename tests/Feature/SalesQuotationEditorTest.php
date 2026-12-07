<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\SalesQuotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesQuotationEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_editor_creates_and_edits_quotations_without_changing_the_approval_workflow(): void
    {
        $actor = User::factory()->create(['role' => User::ROLE_RECEPTION, 'is_active' => true]);
        $customer = Client::query()->create([
            'client_code' => 'CLT-EDITOR', 'name' => 'Sample customer', 'is_active' => true, 'address' => '12 Test Road',
        ]);

        $this->actingAs($actor)->get(route('sales-quotations.create'))->assertOk()
            ->assertSee('New Sales Quotation')
            ->assertSee('Quotation number')
            ->assertSee('Quotation total')
            ->assertSee('Valid until')
            ->assertSee('Add product or service')
            ->assertSee('data-invoice-add-customer', false)
            ->assertSee('12 Test Road')
            ->assertDontSee('Save &amp; issue', false);

        $payload = [
            'client_id' => $customer->id,
            'title' => 'Equipment quote',
            'issue_date' => '2026-12-07',
            'valid_until' => '2027-01-06',
            'notes' => 'Keep the notes',
            'terms' => 'Valid for 30 days',
            'items' => [['description' => 'Test equipment', 'quantity' => 2, 'unit_price' => 500, 'discount_amount' => 50, 'taxable' => 1]],
        ];

        $this->post(route('sales-quotations.store'), $payload)->assertSessionHasNoErrors();
        $quote = SalesQuotation::query()->sole();
        $this->assertSame(SalesQuotation::STATUS_DRAFT, $quote->status);
        $this->assertStringStartsWith('QUO-', $quote->quotation_number);
        $this->assertSame(1092.50, (float) $quote->total);

        $this->get(route('sales-quotations.edit', $quote))->assertOk()
            ->assertSee('Edit Sales Quotation')
            ->assertSee('Test equipment')
            ->assertSee('Keep the notes')
            ->assertSee('Valid for 30 days')
            ->assertSee($quote->quotation_number);

        $payload['items'][0]['quantity'] = 1;
        $payload['quotation_number'] = '';
        $this->put(route('sales-quotations.update', $quote), $payload)->assertSessionHasNoErrors();
        $this->assertSame($quote->quotation_number, $quote->fresh()->quotation_number);
        $this->assertSame(517.50, (float) $quote->fresh()->total);
        $this->assertSame(SalesQuotation::STATUS_DRAFT, $quote->fresh()->status);
    }

    public function test_the_editor_does_not_grant_customer_creation_to_other_quote_drafters(): void
    {
        $department = Department::query()->create(['name' => 'Data Services', 'slug' => 'data-services', 'is_active' => true]);
        $employee = User::factory()->create([
            'role' => User::ROLE_DEPARTMENT_USER, 'is_active' => true, 'department_id' => $department->id,
        ]);

        $this->actingAs($employee)->get(route('sales-quotations.create'))->assertOk()
            ->assertDontSee('data-invoice-add-customer', false);
        $this->postJson(route('invoices.customers.store'), ['name' => 'Example'])->assertForbidden();
    }
}
