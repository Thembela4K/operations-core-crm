<?php

namespace Tests\Feature;

use App\Mail\PayrollApprovalRequestMail;
use App\Models\Department;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\PayslipRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A prepared payroll goes to the Managing Director, who is emailed, and whose
 * approval is what creates the payslips.
 */
class PayrollApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitting_emails_the_managing_director_and_waits(): void
    {
        Mail::fake();

        $director = $this->user('Director', 'director.appr@example.com', User::ROLE_DIRECTOR);
        $md = $this->user('Managing Director', 'md.appr@example.com', User::ROLE_MANAGING_DIRECTOR);
        $employee = $this->user('Officer', 'officer.appr@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->runFor($director, $employee);

        $this->actingAs($director)->post(route('payroll.finalise', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(PayrollRun::STATUS_AWAITING_APPROVAL, $run->status);
        $this->assertNotNull($run->approval_requested_at);
        $this->assertSame(0, PayslipRequest::query()->count());

        Mail::assertSent(PayrollApprovalRequestMail::class, fn (PayrollApprovalRequestMail $mail): bool => $mail->hasTo($md->email));
    }

    public function test_only_the_managing_director_approves_and_payslips_appear_immediately(): void
    {
        $director = $this->user('Director', 'director.appr2@example.com', User::ROLE_DIRECTOR);
        $md = $this->user('Managing Director', 'md.appr2@example.com', User::ROLE_MANAGING_DIRECTOR);
        $employee = $this->user('Officer', 'officer.appr2@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->runFor($director, $employee);
        $run->update(['status' => PayrollRun::STATUS_AWAITING_APPROVAL, 'approval_requested_at' => now()]);

        // A director cannot approve.
        $this->actingAs($director)->post(route('payroll.approve', $run))->assertForbidden();

        $this->actingAs($md)->get(route('payroll.show', $run))->assertOk()->assertSee('Approve payroll');

        $this->actingAs($md)->post(route('payroll.approve', $run))->assertRedirect();

        $run->refresh();
        $this->assertSame(PayrollRun::STATUS_FINALISED, $run->status);
        $this->assertSame($md->id, $run->approved_by);

        $slip = PayslipRequest::query()->firstOrFail();
        $this->assertSame($employee->id, $slip->user_id);
        $this->assertSame(PayslipRequest::STATUS_APPROVED, $slip->status);

        // Visible to the employee straight away.
        $this->actingAs($employee)->get(route('payslips.index'))->assertOk()->assertSee($run->monthLabel());
        $this->actingAs($employee)->get(route('payslips.print', $slip))->assertOk()->assertSee('Net pay');
    }


    public function test_forwarding_a_draft_payroll_submits_it_and_links_the_approval_page(): void
    {
        Mail::fake();

        $director = $this->user('Director', 'director.fwd@example.com', User::ROLE_DIRECTOR);
        $md = $this->user('Managing Director', 'md.fwd@example.com', User::ROLE_MANAGING_DIRECTOR);
        $employee = $this->user('Officer', 'officer.fwd@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->runFor($director, $employee);

        $this->actingAs($director)
            ->post(route('finance-records.forward', ['kind' => 'payroll', 'record' => $run->id]))
            ->assertRedirect();

        $run->refresh();
        $this->assertSame(PayrollRun::STATUS_AWAITING_APPROVAL, $run->status);

        // The notification opens the payroll run itself, so the Approve button is there.
        $notice = \App\Models\CrmNotification::query()->where('user_id', $md->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('/payroll/'.$run->id, $notice->action_url);

        $this->actingAs($md)->get(route('payroll.show', $run))->assertOk()->assertSee('Approve payroll');
    }

    public function test_the_preparer_is_told_when_the_managing_director_approves(): void
    {
        $director = $this->user('Director', 'director.notify@example.com', User::ROLE_DIRECTOR);
        $md = $this->user('Managing Director', 'md.notify@example.com', User::ROLE_MANAGING_DIRECTOR);
        $employee = $this->user('Officer', 'officer.notify@example.com', User::ROLE_DEPARTMENT_USER);

        $run = $this->runFor($director, $employee);
        $run->update(['status' => PayrollRun::STATUS_AWAITING_APPROVAL, 'approval_requested_at' => now()]);

        $this->actingAs($md)->post(route('payroll.approve', $run))->assertRedirect();

        $notice = \App\Models\CrmNotification::query()->where('user_id', $director->id)->latest('id')->first();
        $this->assertNotNull($notice);
        $this->assertStringContainsString('approved', strtolower($notice->title));
        $this->assertStringContainsString('/payroll/'.$run->id, $notice->action_url);
    }

    private function runFor(User $director, User $employee): PayrollRun
    {
        $run = PayrollRun::query()->create([
            'reference' => 'PAY-'.uniqid(), 'period_month' => '2026-12-01', 'status' => PayrollRun::STATUS_DRAFT,
            'prepared_by' => $director->id, 'gross_total' => 5000, 'enpf_total' => 100,
            'employer_enpf_total' => 100, 'paye_total' => 500, 'deductions_total' => 600, 'net_total' => 4400,
        ]);

        PayrollLine::query()->create([
            'payroll_run_id' => $run->id, 'user_id' => $employee->id,
            'employee_name' => $employee->name, 'job_title' => 'Officer',
            'gross' => 5000, 'enpf' => 100, 'employer_enpf' => 100, 'taxable' => 4900,
            'paye' => 500, 'other_deductions' => 0, 'net' => 4400, 'position' => 1,
        ]);

        return $run;
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'directors'], ['name' => 'Directors', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'level' => $role === User::ROLE_DEPARTMENT_USER ? User::LEVEL_OFFICER : null,
            'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
