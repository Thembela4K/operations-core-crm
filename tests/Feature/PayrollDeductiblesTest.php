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


    public function test_reopening_a_draft_preserves_manual_amount_without_duplicating_automatic_deductions(): void
    {
        $director = $this->user('Director', 'director.repeat@example.com', User::ROLE_DIRECTOR);
        $employee = $this->user('Employee', 'employee.repeat@example.com', User::ROLE_DEPARTMENT_USER);
        DeductionRule::query()->create(['name' => 'Staff loan', 'basis' => 'fixed', 'value' => 250, 'applies_to' => 'employee', 'user_id' => $employee->id]);
        $payload = ['period_month' => '2026-12', 'employees' => [
            $employee->id => ['gross' => 10000, 'other_deductions' => 25],
        ]];

        $this->actingAs($director)->post(route('payroll.store'), $payload)->assertSessionHasNoErrors();
        $run = \App\Models\PayrollRun::query()->firstOrFail();
        $response = $this->get(route('payroll.edit', $run))->assertOk();
        $response->assertSee('One-off deduction');
        $this->assertMatchesRegularExpression('/name="employees\['.$employee->id.'\]\[other_deductions\]"\s+value="25\.00"/', $response->getContent());

        for ($i = 0; $i < 2; $i++) {
            $this->put(route('payroll.update', $run), $payload)->assertSessionHasNoErrors();
            $line = $run->lines()->firstOrFail();
            $this->assertSame('25.00', $line->manual_deductions);
            $this->assertSame('275.00', $line->other_deductions);
            $this->assertEquals([['name' => 'Staff loan', 'amount' => 250]], $line->automatic_deductions);
            $this->assertSame('8163.75', $line->net);
        }
        $this->get(route('payroll.show', $run))->assertOk()->assertSee('Staff loan: E250.00');
    }

    public function test_monthly_rates_accept_the_blank_optional_row_and_keep_earlier_months(): void
    {
        $director = $this->user('Director', 'director.months@example.com', User::ROLE_DIRECTOR);
        $payroll = app(PayrollService::class);
        $this->assertSame(215.0, $payroll->compute(10000, month: '2026-12')['enpf']);
        $this->assertSame(230.0, $payroll->compute(10000, month: '2027-01')['enpf']);
        $this->actingAs($director)->get(route('payroll.deductibles', ['month' => '2027-01']))
            ->assertOk()->assertSee('E4,600.00')->assertSee('Calculate ENPF for');

        $payload = [
            'effective_month' => '2027-01',
            'bands' => [['up_to' => 100000, 'rate' => 20], ['up_to' => null, 'rate' => null], ['up_to' => null, 'rate' => 33]],
            'rebate' => 9000, 'enpf_rate' => 5, 'enpf_employer_rate' => 5,
            'enpf_earnings_cap' => null, 'paye_scope' => 'employees', 'enpf_scope' => 'employees',
        ];
        $this->post(route('payroll.deductibles.update'), $payload)->assertSessionHasNoErrors();
        $this->assertSame(8200.0, $payroll->settingsFor('2026-12')['rebate']);
        $this->assertSame(9000.0, (float) $payroll->settingsFor('2027-02')['rebate']);
        $this->assertSame(230.0, $payroll->compute(10000, month: '2027-01')['employer_enpf']);
        $this->assertSame(10000.0, $payroll->compute(10000, month: '2027-01', external: true)['net']);
        $this->assertSame(215.0, $payroll->compute(10000, month: '2026-12', external: true)['enpf']);

        $payload['bands'] = [['up_to' => 100000, 'rate' => 20], ['up_to' => 90000, 'rate' => 25], ['up_to' => null, 'rate' => 33]];
        $this->post(route('payroll.deductibles.update'), $payload)->assertSessionHasErrors('bands');
        $this->assertCount(2, $payroll->settingsFor('2027-01')['bands']);
    }

    public function test_a_recurring_deduction_requires_the_selected_target_and_valid_percentage(): void
    {
        $director = $this->user('Director', 'director.target@example.com', User::ROLE_DIRECTOR);
        $this->actingAs($director)->post(route('payroll.deductions.store'), [
            'name' => 'Union fee', 'basis' => 'percent_gross', 'value' => 101, 'applies_to' => 'employee',
        ])->assertSessionHasErrors(['user_id', 'value']);
        $this->assertDatabaseCount('deduction_rules', 0);
    }

    public function test_an_older_combined_deduction_must_be_confirmed_before_editing_or_finalising(): void
    {
        $director = $this->user('Director', 'director.legacy@example.com', User::ROLE_DIRECTOR);
        $employee = $this->user('Employee', 'employee.legacy@example.com', User::ROLE_DEPARTMENT_USER);
        $payload = ['period_month' => '2026-12', 'employees' => [$employee->id => ['gross' => 6000]]];
        $this->actingAs($director)->post(route('payroll.store'), $payload)->assertSessionHasNoErrors();
        $run = \App\Models\PayrollRun::query()->firstOrFail();
        $run->lines()->firstOrFail()->update(['manual_deductions' => null, 'automatic_deductions' => null, 'other_deductions' => 250]);
        $this->post(route('payroll.finalise', $run))->assertSessionHas('warning');
        $this->assertTrue($run->fresh()->isDraft());
        $this->get(route('payroll.edit', $run))->assertOk()->assertSee('Older draft');
        $this->put(route('payroll.update', $run), $payload)->assertSessionHasErrors('employees.'.$employee->id.'.other_deductions');
        $this->assertSame('250.00', $run->lines()->firstOrFail()->other_deductions);
        $payload['employees'][$employee->id]['other_deductions'] = 0;
        $this->put(route('payroll.update', $run), $payload)->assertSessionHasNoErrors();
        $this->assertSame('0.00', $run->lines()->firstOrFail()->manual_deductions);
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
