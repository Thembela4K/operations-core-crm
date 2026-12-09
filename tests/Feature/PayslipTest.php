<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayslipTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_employee_requests_and_the_business_approves_before_printing(): void
    {
        $admin = $this->user('Admin', 'admin.payslip@example.com', User::ROLE_BUSINESS_ADMIN);
        $employee = $this->user('Officer', 'officer.payslip@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->finalisedRun($admin, $employee);

        // Request
        $this->actingAs($employee)->post(route('payslips.store'), ['payroll_run_id' => $run->id])->assertRedirect();
        $slip = PayslipRequest::query()->firstOrFail();
        $this->assertSame(PayslipRequest::STATUS_REQUESTED, $slip->status);

        // Not printable yet
        $this->actingAs($employee)->get(route('payslips.print', $slip))->assertForbidden();

        // Business approves
        $this->actingAs($admin)->post(route('payslips.approve', $slip))->assertRedirect();
        $this->assertSame(PayslipRequest::STATUS_APPROVED, $slip->fresh()->status);

        // Now the employee can print it
        $this->actingAs($employee)->get(route('payslips.print', $slip))
            ->assertOk()
            ->assertSee('Datamatics Eswatini')
            ->assertSee('Net pay')
            ->assertSee('E4,150.00');
    }

    public function test_an_employee_cannot_open_another_persons_payslip(): void
    {
        $admin = $this->user('Admin', 'admin.payslip2@example.com', User::ROLE_BUSINESS_ADMIN);
        $employee = $this->user('Officer', 'officer.payslip2@example.com', User::ROLE_DEPARTMENT_USER);
        $other = $this->user('Other', 'other.payslip@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->finalisedRun($admin, $employee);
        $slip = PayslipRequest::query()->create([
            'user_id' => $employee->id, 'payroll_run_id' => $run->id,
            'status' => PayslipRequest::STATUS_APPROVED, 'requested_at' => now(),
            'decided_by' => $admin->id, 'decided_at' => now(),
        ]);

        $this->actingAs($other)->get(route('payslips.print', $slip))->assertForbidden();
    }

    public function test_a_draft_payroll_month_cannot_be_requested(): void
    {
        $admin = $this->user('Admin', 'admin.payslip3@example.com', User::ROLE_BUSINESS_ADMIN);
        $employee = $this->user('Officer', 'officer.payslip3@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->finalisedRun($admin, $employee, PayrollRun::STATUS_DRAFT);

        $this->actingAs($employee)->post(route('payslips.store'), ['payroll_run_id' => $run->id])->assertSessionHas('warning');
        $this->assertSame(0, PayslipRequest::query()->count());
    }

    private function finalisedRun(User $admin, User $employee, string $status = PayrollRun::STATUS_FINALISED): PayrollRun
    {
        $run = PayrollRun::query()->create([
            'reference' => 'PAY-PS-'.uniqid(), 'period_month' => '2026-11-01', 'status' => $status,
            'prepared_by' => $admin->id, 'gross_total' => 5000, 'enpf_total' => 100,
            'employer_enpf_total' => 100, 'paye_total' => 750, 'deductions_total' => 850, 'net_total' => 4150,
        ]);

        PayrollLine::query()->create([
            'payroll_run_id' => $run->id, 'user_id' => $employee->id,
            'employee_name' => $employee->name, 'job_title' => 'Officer',
            'gross' => 5000, 'enpf' => 100, 'employer_enpf' => 100, 'taxable' => 4900,
            'paye' => 750, 'other_deductions' => 0, 'net' => 4150, 'position' => 1,
        ]);

        return $run;
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'mis-department'], ['name' => 'MIS Department', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
