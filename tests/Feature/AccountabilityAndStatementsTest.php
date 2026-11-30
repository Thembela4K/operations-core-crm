<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CrmTask;
use App\Models\Department;
use App\Models\EmailLog;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Accountability by owner and client statements with reminders.
 */
class AccountabilityAndStatementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_accountability_dashboard_groups_overdue_work_by_owner(): void
    {
        $department = $this->department();
        $manager = $this->user('Manager', 'manager.acc@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $officer = $this->user('Officer', 'officer.acc@example.com', User::ROLE_DEPARTMENT_USER, $department);

        CrmTask::query()->create([
            'task_number' => 'TSK-ACC-1',
            'title' => 'Overdue task',
            'status' => CrmTask::STATUS_TO_DO,
            'priority' => 'High',
            'department_id' => $department->id,
            'assigned_to' => $officer->id,
            'created_by' => $manager->id,
            'due_date' => now()->subDays(20)->toDateString(),
        ]);

        $this->actingAs($manager)->get(route('reports.accountability'))
            ->assertOk()
            ->assertSee('Accountability')
            ->assertSee('Officer')
            ->assertSee('Overdue tasks')
            ->assertSee('Escalation');
    }

    public function test_a_client_statement_lists_outstanding_invoices(): void
    {
        $department = $this->department();
        $user = $this->user('Admin', 'admin.statement@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $client = Client::query()->create([
            'client_code' => 'CLT-ST',
            'name' => 'Ministry of Labour',
            'email' => 'finance@labour.example',
            'address' => 'P.O. Box 198',
            'city' => 'Mbabane',
        ]);

        Invoice::query()->create([
            'client_id' => $client->id,
            'invoice_number' => 'INV-ST-1',
            'status' => Invoice::STATUS_ISSUED,
            'issue_date' => now()->subDays(40)->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(),
            'subtotal' => 626086.96,
            'vat_total' => 93913.04,
            'total' => 720000,
            'amount_paid' => 0,
            'balance_due' => 720000,
        ]);

        $this->actingAs($user)->get(route('statements.show', $client))
            ->assertOk()
            ->assertSee('STATEMENT OF ACCOUNT')
            ->assertSee('Ministry of Labour')
            ->assertSee('INV-ST-1')
            ->assertSee('720,000.00', false)
            ->assertSee('overdue', false);
    }

    public function test_a_reminder_is_emailed_and_logged(): void
    {
        Mail::fake();

        $department = $this->department();
        $user = $this->user('Admin', 'admin.remind@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $client = Client::query()->create([
            'client_code' => 'CLT-RM',
            'name' => 'Reminder Client',
            'email' => 'billing@reminder.example',
        ]);

        Invoice::query()->create([
            'client_id' => $client->id,
            'invoice_number' => 'INV-RM-1',
            'status' => Invoice::STATUS_ISSUED,
            'issue_date' => now()->subDays(30)->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(),
            'subtotal' => 1000,
            'vat_total' => 150,
            'total' => 1150,
            'amount_paid' => 0,
            'balance_due' => 1150,
        ]);

        $this->actingAs($user)->post(route('statements.remind', $client))->assertRedirect();

        Mail::assertSent(\App\Mail\ClientStatementReminderMail::class);

        $log = EmailLog::query()->where('category', 'invoice_reminder')->firstOrFail();
        $this->assertSame('billing@reminder.example', $log->recipient);
        $this->assertSame('Sent', $log->status);
    }

    public function test_a_client_with_nothing_outstanding_is_not_reminded(): void
    {
        Mail::fake();

        $department = $this->department();
        $user = $this->user('Admin', 'admin.remind2@example.com', User::ROLE_BUSINESS_ADMIN, $department);
        $client = Client::query()->create([
            'client_code' => 'CLT-OK',
            'name' => 'Settled Client',
            'email' => 'settled@example.com',
        ]);

        $this->actingAs($user)->post(route('statements.remind', $client))->assertSessionHas('warning');

        Mail::assertNothingSent();
        $this->assertSame(0, EmailLog::query()->where('category', 'invoice_reminder')->count());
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
