<?php

namespace Tests\Feature;

use App\Models\Department;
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

        $this->actingAs($officer)->get(route('clients.create'))->assertForbidden();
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
