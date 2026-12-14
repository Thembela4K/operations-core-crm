<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Policy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Business Administration: one Office Administrator covering Human Resources,
 * Finance and Front Desk. Business Development is kept off money and paperwork.
 */
class OfficeAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_office_administrator_covers_accounts_finance_and_front_desk(): void
    {
        $office = $this->user('Office Administrator', 'office@example.com', User::ROLE_OFFICE_ADMIN);
        $department = Department::query()->first();

        foreach (['/users', '/users/create', '/invoices', '/invoices/create', '/expenses', '/delivery-notes', '/suppliers', '/clients', '/policies', '/policies/create', '/documents'] as $url) {
            $response = $this->actingAs($office)->get($url);
            $this->assertSame(200, $response->getStatusCode(), "GET {$url} returned ".$response->getStatusCode());
        }

        $this->actingAs($office)->post(route('policies.store'), [
            'title' => 'Office policy', 'category' => 'General', 'body' => 'Text', 'status' => Policy::STATUS_PUBLISHED,
        ])->assertRedirect();

        $this->assertTrue($office->canEditAccounts());
        $this->assertTrue($office->canManageFinance());
        $this->assertTrue($office->canManageDeliveryNotes());
        $this->assertTrue($office->canApproveLeave());
        $this->assertNotNull($department);
    }

    public function test_business_development_is_kept_off_money_and_paperwork(): void
    {
        $bd = $this->user('Business Development', 'bd@example.com', User::ROLE_BUSINESS_ADMIN);

        $this->assertFalse($bd->canManageFinance());
        $this->assertFalse($bd->canManageDeliveryNotes());
        $this->assertFalse($bd->canManageExpenses());
        $this->assertFalse($bd->canAdministerRequisitions());
        $this->assertTrue($bd->canManageFinanceDocuments()); // invoices stay

        $this->actingAs($bd)->get(route('access-matrix'))->assertForbidden();
        $this->actingAs($bd)->get(route('policies.index'))->assertOk();
    }

    public function test_management_reads_the_matrix_and_business_development_creates_invoices(): void
    {
        $director = $this->user('Director', 'director.matrix@example.com', User::ROLE_DIRECTOR);
        $bd = $this->user('Business Development', 'bd2@example.com', User::ROLE_BUSINESS_ADMIN);

        $this->actingAs($director)->get(route('access-matrix'))->assertOk();
        $this->actingAs($bd)->get(route('invoices.create'))->assertOk();
        $this->actingAs($bd)->get(route('delivery-notes.index'))->assertForbidden();
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administration', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
