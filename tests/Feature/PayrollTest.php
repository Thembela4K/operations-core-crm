<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Payroll on the Eswatini schedule: ENPF (5%, capped E215/month) deducted before
 * tax, PAYE on the ERS bands, less the E8,200 annual rebate.
 */
class PayrollTest extends TestCase
{
    use RefreshDatabase;

    public function test_paye_is_computed_on_the_eswatini_bands(): void
    {
        $payroll = app(PayrollService::class);

        // E10,000/month: ENPF capped at 215, taxable 9,785, annual 117,420.
        // Tax = 20,000 + 25% of 17,420 = 24,355; less 8,200 rebate = 16,155; /12.
        $result = $payroll->compute(10000, month: '2026-12');

        $this->assertSame(215.00, $result['enpf']);
        $this->assertSame(9785.00, $result['taxable']);
        $this->assertSame(1346.25, $result['paye']);
        $this->assertSame(8438.75, $result['net']);
    }

    public function test_income_below_the_rebate_pays_no_paye(): void
    {
        $result = app(PayrollService::class)->compute(3000);

        $this->assertSame(150.00, $result['enpf']);   // 5% of 3,000
        $this->assertSame(0.00, $result['paye']);     // rebate covers the liability
        $this->assertSame(2850.00, $result['net']);
    }

    public function test_the_top_band_is_taxed_at_33_percent(): void
    {
        // E30,000/month: ENPF 215, taxable 29,785, annual 357,420.
        // Tax = 20,000 + 12,500 + 15,000 + 33% of 157,420 (51,948.60) = 99,448.60
        // less 8,200 = 91,248.60, /12 = 7,604.05.
        $result = app(PayrollService::class)->compute(30000, month: '2026-12');

        $this->assertSame(7604.05, $result['paye']);
    }

    public function test_a_director_can_build_a_payroll_run_with_external_people(): void
    {
        $department = $this->department();
        $director = $this->user('Director', 'director.payroll@example.com', User::ROLE_DIRECTOR, $department);
        $employee = $this->user('Employee', 'employee.payroll@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $this->actingAs($director)->post(route('payroll.store'), [
            'period_month' => '2026-12',
            'notes' => 'December payroll',
            'employees' => [
                $employee->id => ['gross' => 10000, 'other_deductions' => 0],
            ],
            'external' => [
                ['name' => 'Outside Contractor', 'position' => 'Consultant', 'gross' => 3000],
            ],
        ])->assertRedirect();

        $run = PayrollRun::query()->firstOrFail();

        $this->assertSame('PR-2026-12', $run->reference);
        $this->assertSame(PayrollRun::STATUS_DRAFT, $run->status);
        $this->assertCount(2, $run->lines()->get());
        $this->assertSame(13000.00, (float) $run->gross_total);
        $this->assertSame(11288.75, (float) $run->net_total); // 8,438.75 + 2,850.00

        $external = PayrollLine::query()->where('is_external', true)->firstOrFail();
        $this->assertSame('Outside Contractor', $external->employee_name);
        $this->assertSame('Consultant', $external->job_title);
    }

    public function test_the_run_can_be_finalised_and_printed(): void
    {
        $department = $this->department();
        $director = $this->user('Director', 'director.print.payroll@example.com', User::ROLE_DIRECTOR, $department);
        $employee = $this->user('Employee', 'employee.print.payroll@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $this->actingAs($director)->post(route('payroll.store'), [
            'period_month' => '2026-12',
            'employees' => [$employee->id => ['gross' => 10000]],
        ]);

        $run = PayrollRun::query()->firstOrFail();

        $this->actingAs($director)->post(route('payroll.finalise', $run))->assertRedirect();
        // Submitting now waits for the Managing Director before payslips issue.
        $this->assertSame(PayrollRun::STATUS_AWAITING_APPROVAL, $run->fresh()->status);

        $this->actingAs($director)->get(route('payroll.print', $run))
            ->assertOk()
            ->assertSee('PAYROLL SCHEDULE')
            ->assertSee('December 2026')
            ->assertSee('10,000.00', false)
            ->assertSee('1,346.25', false)
            ->assertSee('8,438.75', false);
    }

    public function test_only_a_director_or_admin_may_open_payroll(): void
    {
        $department = $this->department();
        $officer = $this->user('Officer', 'officer.payroll@example.com', User::ROLE_DEPARTMENT_USER, $department);
        $frontDesk = $this->user('Front Desk', 'front.payroll@example.com', User::ROLE_RECEPTION, $department);

        $this->actingAs($officer)->get(route('payroll.index'))->assertForbidden();
        $this->actingAs($frontDesk)->get(route('payroll.index'))->assertForbidden();
    }

    public function test_the_employer_also_contributes_enpf(): void
    {
        $payroll = app(PayrollService::class);

        // 5% + 5% on earnings capped at E4,300 a month.
        $this->assertSame(215.00, $payroll->compute(10000, month: '2026-12')['employer_enpf']);
        $this->assertSame(150.00, $payroll->compute(3000)['employer_enpf']);
        $this->assertSame(215.00, $payroll->compute(4300, month: '2026-12')['employer_enpf']);
    }

    public function test_external_people_are_saved_and_offered_next_time(): void
    {
        $department = $this->department();
        $director = $this->user('Director', 'director.ext@example.com', User::ROLE_DIRECTOR, $department);
        $employee = $this->user('Employee', 'employee.ext@example.com', User::ROLE_DEPARTMENT_USER, $department);

        $this->actingAs($director)->post(route('payroll.store'), [
            'period_month' => '2026-12',
            'employees' => [$employee->id => ['gross' => 5000]],
            'external' => [
                ['name' => 'Contract Cleaner', 'position' => 'Cleaning', 'gross' => 2000],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('external_payees', ['name' => 'Contract Cleaner']);

        $payee = \App\Models\ExternalPayee::query()->where('name', 'Contract Cleaner')->firstOrFail();

        // Next month it can be picked from the list instead of typed again.
        $this->actingAs($director)->post(route('payroll.store'), [
            'period_month' => '2027-01',
            'external' => [
                ['payee_id' => $payee->id, 'gross' => 2000],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('payroll_lines', [
            'employee_name' => 'Contract Cleaner',
            'job_title' => 'Cleaning',
        ]);
    }

    private function department(): Department
    {
        return Department::query()->firstOrCreate(
            ['slug' => Str::slug('MIS Department')],
            ['name' => 'MIS Department', 'is_active' => true],
        );
    }

    private function user(string $name, string $email, string $role, Department $department): User
    {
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
