<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SidebarModuleIconsTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_sidebar_icon_has_distinct_artwork(): void
    {
        $names = ['dashboard', 'reports', 'audit', 'clients', 'projects', 'operations', 'suppliers', 'finance', 'invoices', 'people', 'leave', 'policies', 'documents', 'admin', 'tasks', 'tickets', 'user-profile', 'profile', 'team'];
        $artwork = [];

        foreach ($names as $name) {
            $markup = Blade::render('<x-sidebar-module-icon :name="$name" />', ['name' => $name]);
            $this->assertStringContainsString('data-module-icon="'.$name.'"', $markup);
            $this->assertStringContainsString('aria-hidden="true"', $markup);
            $artwork[] = trim(substr($markup, strpos($markup, '>') + 1, -strlen('</svg>')));
        }

        $this->assertCount(count($names), array_unique($artwork));
    }

    public function test_officer_sidebar_keeps_restricted_modules_hidden_and_labels_the_active_page(): void
    {
        $department = Department::query()->create(['name' => 'MIS', 'slug' => 'mis', 'is_active' => true]);
        $officer = User::query()->create([
            'name' => 'Test Officer', 'email' => 'rail.officer@example.test', 'password' => 'password',
            'role' => User::ROLE_DEPARTMENT_USER, 'level' => User::LEVEL_OFFICER,
            'department_id' => $department->id, 'is_active' => true,
        ]);

        $this->actingAs($officer)->get(route('user-profile.index'))->assertOk()
            ->assertSee('data-module-icon="leave"', false)
            ->assertSee('data-module-icon="tickets"', false)
            ->assertSee('data-module="user-profile"', false)
            ->assertSee('aria-current="location"', false)
            ->assertDontSee('data-module-icon="audit"', false)
            ->assertDontSee('data-module-icon="admin"', false);

        $this->get(route('dashboard'))->assertOk()
            ->assertSee('aria-label="Dashboard navigation"', false)
            ->assertSee('subnav-link-active', false)
            ->assertSee('aria-current="page"', false)
            ->assertSee('Notifications')
            ->assertDontSee('class="module-header-top"', false);

        $this->get(route('notifications.index'))->assertOk()
            ->assertSee('aria-label="Dashboard navigation"', false)
            ->assertSee('aria-current="page"', false)
            ->assertDontSee('class="module-header-top"', false);

        $this->get(route('tickets.index'))->assertOk()
            ->assertSee('class="module-header-top"', false)
            ->assertSee('Ticket Queue');
    }
}