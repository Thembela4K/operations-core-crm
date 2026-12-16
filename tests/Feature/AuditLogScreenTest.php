<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_management_reads_the_audit_trail(): void
    {
        $director = $this->user('Director', 'director.audit@example.com', User::ROLE_DIRECTOR);
        $actor = $this->user('Officer', 'officer.audit@example.com', User::ROLE_DEPARTMENT_USER);

        AuditLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'invoice_issued',
            'description' => 'Invoice INV-1 issued to a client.',
            'auditable_type' => \App\Models\Invoice::class,
            'auditable_id' => 1,
            'ip_address' => '127.0.0.1',
        ]);

        $this->actingAs($director)->get(route('audit.index'))
            ->assertOk()
            ->assertSee('Invoice INV-1 issued to a client.')
            ->assertSee('invoice_issued')
            ->assertSee('Officer');

        // Filters narrow the list.
        $this->actingAs($director)->get(route('audit.index', ['event' => 'invoice_issued']))->assertOk()->assertSee('Invoice INV-1');
        $this->actingAs($director)->get(route('audit.index', ['event' => 'nothing_like_this']))->assertOk()->assertSee('No audit entries match these filters.');
    }

    public function test_staff_and_the_business_development_role_cannot_read_it(): void
    {
        foreach ([User::ROLE_DEPARTMENT_USER, User::ROLE_BUSINESS_ADMIN, User::ROLE_HR, User::ROLE_RECEPTION] as $role) {
            $actor = $this->user($role, $role.'.audit@example.com', $role);
            $this->actingAs($actor)->get(route('audit.index'))->assertForbidden();
        }
    }

    public function test_audit_log_is_a_management_only_tab_under_reports(): void
    {
        foreach ([User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR] as $role) {
            $manager = $this->user($role, $role.'.audit.nav@example.com', $role);
            $this->actingAs($manager)->get(route('reports.index'))->assertOk()
                ->assertSee(route('audit.index'), false)
                ->assertDontSee('data-module="audit"', false);

            $page = $this->get(route('audit.index'))->assertOk();
            $document = new \DOMDocument;
            $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new \DOMXPath($document);

            $activeModule = $xpath->query('//a[@data-module="reports" and @aria-current="location"]');
            $activeTab = $xpath->query('//nav[@aria-label="Module navigation"]//a[@href="'.route('audit.index').'" and @aria-current="page"]');
            $this->assertCount(1, $activeModule);
            $this->assertCount(1, $activeTab);
            $page->assertSee(route('reports.index'), false);
        }

        $businessDev = $this->user('BDM', 'bdm.audit.nav@example.com', User::ROLE_BUSINESS_ADMIN);
        $this->actingAs($businessDev)->get(route('reports.index'))->assertOk()
            ->assertDontSee(route('audit.index'), false);
        $this->get(route('audit.index'))->assertForbidden();
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'admin'], ['name' => 'Administration', 'is_active' => true]);

        return User::query()->create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'role' => $role, 'department_id' => $department->id, 'is_active' => true,
        ]);
    }
}
