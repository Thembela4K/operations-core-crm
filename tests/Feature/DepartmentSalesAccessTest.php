<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentSalesAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_mis_and_gis_cannot_open_the_sales_documents(): void
    {
        foreach (['MIS Department', 'GIS Department'] as $name) {
            $user = $this->user($name);

            foreach (['sales-quotations', 'sales-orders', 'job-cards', 'delivery-notes'] as $path) {
                $this->actingAs($user)->get('/'.$path)->assertForbidden();
            }
        }
    }

    public function test_it_can_still_open_the_sales_documents(): void
    {
        $user = $this->user('IT Department');

        $this->actingAs($user)->get('/sales-quotations')->assertOk();
        $this->actingAs($user)->get('/job-cards')->assertOk();
    }

    private function user(string $departmentName): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => \Illuminate\Support\Str::slug($departmentName)],
            ['name' => $departmentName, 'is_active' => true],
        );

        return User::query()->create([
            'name' => $departmentName.' Officer',
            'email' => \Illuminate\Support\Str::slug($departmentName).'@example.com',
            'password' => 'password',
            'role' => User::ROLE_DEPARTMENT_USER,
            'level' => User::LEVEL_OFFICER,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
