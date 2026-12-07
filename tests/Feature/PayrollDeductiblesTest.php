<?php

namespace Tests\Feature;

use App\Models\DeductionRule;
use App\Models\Department;
use App\Models\PayrollSetting;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollDeductiblesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_director_sets_the_rates_and_they_drive_the_payroll(): void
    {
        $director = $this->user('Director', 'director.paye@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($director)->post(route('payroll.deductibles.update'), [
            'bands' => [
                ['up_to' => 120000, 'rate' => 22],
                ['up_to' => null, 'rate' => 30],
            ],
            'rebate' => 9000,
            'enpf_rate' => 6,
            'enpf_employer_rate' => 6,
            'enpf_earnings_cap' => 5000,
        ])->assertRedirect();

        $payroll = app(PayrollService::class);
        $this->assertSame(0.06, $payroll->enpfRate());
        $this->assertSame(9000.0, $payroll->rebate());
        $this->assertSame(120000.0, (float) $payroll->bands()[0]['up_to']);

        // 120,000 at 22% + the rest at 30%, less the rebate, over 12 months.
        $annual = $payroll->annualTax(300000);
        $this->assertEquals(120000 * 0.22 + 180000 * 0.30, $annual);
    }

    public function test_a_deduction_can_target_one_department(): void
    {
        $department = Department::query()->create(['name' => 'MIS Department', 'slug' => 'mis-department', 'is_active' => true]);
        $other = Department::query()->create(['name' => 'GIS Department', 'slug' => 'gis-department', 'is_active' => true]);
        $director = $this->user('Director', 'director.ded@example.com', User::ROLE_DIRECTOR, $department);
        $member = $this->user('Member', 'member.ded@example.com', User::ROLE_DEPARTMENT_USER, $department);
        $outsider = $this->user('Outsider', 'outsider.ded@example.com', User::ROLE_DEPARTMENT_USER, $other);

        $this->actingAs($director)->post(route('payroll.deductions.store'), [
            'name' => 'Staff loan',
            'basis' => 'fixed',
            'value' => 500,
            'applies_to' => 'department',
            'department_id' => $department->id,
        ])->assertRedirect();

        $payroll = app(PayrollService::class);
        $this->assertSame(500.0, $payroll->deductionFor($member, 10000));
        $this->assertSame(0.0, $payroll->deductionFor($outsider, 10000));

        // And a percentage rule scales with gross.
        DeductionRule::query()->create(['name' => 'Union', 'basis' => 'percent_gross', 'value' => 2, 'applies_to' => 'all', 'is_active' => true]);
        $this->assertSame(700.0, $payroll->deductionFor($member, 10000));
    }

    public function test_a_reception_user_cannot_open_deductibles(): void
    {
        $reception = $this->user('Front Desk', 'desk.paye@example.com', User::ROLE_RECEPTION);

        $this->actingAs($reception)->get(route('payroll.deductibles'))->assertForbidden();
    }

    private function user(string $name, string $email, string $role, ?Department $department = null): User
    {
        $department ??= Department::query()->firstOrCreate(
            ['slug' => 'directors'],
            ['name' => 'Directors', 'is_active' => true],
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
