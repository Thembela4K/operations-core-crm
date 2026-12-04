<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpensePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_director_can_record_an_expense(): void
    {
        $director = $this->user('Director', 'director.expenses@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($director)->get(route('expenses.create'))->assertOk();

        $this->actingAs($director)->post(route('expenses.store'), [
            'category' => 'Rent',
            'payee' => 'Landlord',
            'expense_date' => now()->toDateString(),
            'amount' => 5000,
            'vat_amount' => 0,
            'status' => 'Recorded',
        ])->assertRedirect();

        $this->assertDatabaseHas('expenses', ['payee' => 'Landlord']);
    }

    public function test_a_department_user_may_not_record_an_expense(): void
    {
        $officer = $this->user('Officer', 'officer.expenses@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($officer)->get(route('expenses.create'))->assertForbidden();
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
