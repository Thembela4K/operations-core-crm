<?php

namespace Tests\Feature;

use App\Http\Middleware\IdentifyAuditBrowser;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditBrowserIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_browser_profiles_on_the_same_ip_have_distinct_audit_labels(): void
    {
        $this->actingAs($this->user(User::ROLE_DEPARTMENT_USER));

        $first = $this->recordTask('Browser one');
        $cookie = $first->getCookie(IdentifyAuditBrowser::COOKIE);
        $firstLog = AuditLog::query()->latest('id')->firstOrFail();

        $this->assertNotNull($cookie);
        $this->assertMatchesRegularExpression('/\A[0-9a-f]{20}\z/', $firstLog->browser_id);
        $this->assertNotSame($cookie->getValue(), $firstLog->browser_id);
        $this->assertNotSame($first->getCookie(IdentifyAuditBrowser::COOKIE, false)->getValue(), $cookie->getValue());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNull($cookie->getDomain());

        $this->recordTask('Browser two')->assertCookie(IdentifyAuditBrowser::COOKIE);
        $secondLog = AuditLog::query()->latest('id')->firstOrFail();

        $this->assertSame($firstLog->ip_address, $secondLog->ip_address);
        $this->assertNotSame($firstLog->browser_id, $secondLog->browser_id);

        $this->withCookie(IdentifyAuditBrowser::COOKIE, $cookie->getValue());
        $this->recordTask('First browser again')->assertCookieMissing(IdentifyAuditBrowser::COOKIE);
        $this->assertSame($firstLog->browser_id, AuditLog::query()->latest('id')->value('browser_id'));

        $this->get(route('audit.index', ['browser_id' => $firstLog->browser_id]))->assertForbidden();
        AuditLog::query()->create(['event' => 'legacy_event', 'description' => 'Entry without a browser']);

        $this->actingAs($this->user(User::ROLE_DIRECTOR))->get(route('audit.index'))->assertOk()
            ->assertSee('IP address')->assertSee('Not recorded')
            ->assertSee($firstLog->browser_id)->assertSee($secondLog->browser_id)
            ->assertDontSee($cookie->getValue());
        $this->get(route('audit.index', ['browser_id' => $firstLog->browser_id]))->assertOk()
            ->assertSee($firstLog->browser_id)->assertDontSee($secondLog->browser_id)
            ->assertDontSee('Entry without a browser');
    }

    public function test_guests_do_not_receive_an_audit_cookie(): void
    {
        $this->get(route('login'))->assertOk()->assertCookieMissing(IdentifyAuditBrowser::COOKIE);
    }

    private function recordTask(string $title): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('tasks.store'), ['title' => $title, 'status' => 'To Do', 'priority' => 'Medium'])
            ->assertRedirect();
    }

    private function user(string $role): User
    {
        $department = Department::query()->firstOrCreate(['slug' => 'audit-test'], ['name' => 'Audit Test', 'is_active' => true]);

        return User::query()->create([
            'name' => 'Audit Test User',
            'email' => $role.'@example.test',
            'password' => 'test-only-password',
            'role' => $role,
            'is_active' => true,
            'department_id' => $department->id,
        ]);
    }
}
