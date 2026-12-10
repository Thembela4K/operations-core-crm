<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The front desk, the business development manager and IT all add suppliers.
 */
class SupplierAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_front_desk_business_development_manager_and_it_add_suppliers(): void
    {
        $it = Department::query()->create(['slug' => 'it', 'name' => 'IT', 'is_active' => true, 'is_it_department' => true]);

        $people = [
            'reception' => $this->user('Front Desk', 'desk.supplier@example.com', User::ROLE_RECEPTION, $it),
            'business admin' => $this->user('BDM', 'bdm.supplier@example.com', User::ROLE_BUSINESS_ADMIN, $it),
            'it officer' => $this->user('IT Officer', 'it.supplier@example.com', User::ROLE_DEPARTMENT_USER, $it),
        ];

        foreach ($people as $label => $person) {
            $this->actingAs($person)->get(route('suppliers.index'))->assertOk();

            $this->actingAs($person)->post(route('suppliers.store'), [
                'name' => 'Supplier by '.$label,
                'contact_person' => 'Contact',
                'phone' => '24040000',
                'email' => 'supplier@example.com',
                'is_active' => 1,
            ])->assertRedirect();

            $this->assertDatabaseHas('suppliers', ['name' => 'Supplier by '.$label]);
        }
    }

    public function test_other_department_users_still_cannot_reach_suppliers(): void
    {
        $gis = Department::query()->create(['slug' => 'gis', 'name' => 'GIS', 'is_active' => true, 'is_it_department' => false]);
        $officer = $this->user('GIS Officer', 'gis.supplier@example.com', User::ROLE_DEPARTMENT_USER, $gis);

        $this->actingAs($officer)->get(route('suppliers.index'))->assertForbidden();
        $this->actingAs($officer)->post(route('suppliers.store'), ['name' => 'Nope', 'is_active' => 1])->assertForbidden();
    }

    private function user(string $name, string $email, string $role, Department $department): User
    {
        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
