<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Department;
use App\Models\SalesQuotation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClientPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_director_can_add_a_client(): void
    {
        $director = $this->user('Director', 'director.clients@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($director)->get(route('clients.create'))->assertOk();

        $this->actingAs($director)->post(route('clients.store'), [
            'name' => 'Ministry of Health',
            'client_code' => 'CLT-MOH',
        ])->assertRedirect();

        $this->assertDatabaseHas('clients', ['name' => 'Ministry of Health']);
    }

    public function test_a_department_user_may_not_add_a_client(): void
    {
        $officer = $this->user('Officer', 'officer.clients@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($officer)->get(route('clients.index'))->assertOk()
            ->assertDontSee(route('clients.create'), false);
        $this->get(route('clients.create'))->assertForbidden();
    }

    public function test_client_actions_match_permissions_on_the_record_page(): void
    {
        $admin = $this->user('Business admin', 'admin.clients@example.com', User::ROLE_BUSINESS_ADMIN);
        $officer = $this->user('MIS officer', 'mis.link.clients@example.com', User::ROLE_DEPARTMENT_USER);
        $client = Client::query()->create(['name' => 'Test client', 'client_code' => 'CLT-ACTIONS']);
        $quote = SalesQuotation::query()->create([
            'client_id' => $client->id,
            'quotation_number' => 'SQ-CLIENT-LINK',
            'title' => 'Private sales quotation',
            'department_id' => $officer->department_id,
            'created_by' => $officer->id,
            'status' => SalesQuotation::STATUS_DRAFT,
            'issue_date' => today(),
            'valid_until' => today()->addDays(30),
        ]);

        $this->actingAs($officer)->get(route('clients.show', $client))->assertOk()
            ->assertDontSee(route('clients.edit', $client), false)
            ->assertDontSee(route('sales-quotations.show', $quote), false)
            ->assertDontSee($quote->title);
        $this->get(route('sales-quotations.show', $quote))->assertForbidden();

        $this->actingAs($admin)->get(route('clients.index'))->assertOk()
            ->assertSee(route('clients.create'), false);
        $this->get(route('clients.show', $client))->assertOk()
            ->assertSee(route('clients.edit', $client), false);
        $this->get(route('clients.edit', $client))->assertOk();
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => Str::slug('MIS Department')],
            ['name' => 'MIS Department', 'is_active' => true],
        );

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
