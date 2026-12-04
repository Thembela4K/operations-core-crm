<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The managing director reads everything a director reads, and writes nothing.
 */
class ManagingDirectorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_managing_director_can_read_the_same_screens_as_a_director(): void
    {
        $md = $this->user('Managing Director', 'md.read@example.com', User::ROLE_MANAGING_DIRECTOR);

        foreach (['/', '/clients', '/invoices', '/expenses', '/requisitions', '/tender-proposals', '/reports', '/users', '/payroll', '/debtors-creditors', '/statements'] as $path) {
            $this->actingAs($md)->get($path)->assertOk();
        }
    }

    public function test_a_managing_director_cannot_write(): void
    {
        $md = $this->user('Managing Director', 'md.write@example.com', User::ROLE_MANAGING_DIRECTOR);

        $this->actingAs($md)->post('/clients', ['name' => 'Should Not Exist'])->assertForbidden();
        $this->actingAs($md)->post('/expenses', [])->assertForbidden();
        $this->actingAs($md)->post('/requisitions', [])->assertForbidden();

        $this->assertDatabaseMissing('clients', ['name' => 'Should Not Exist']);
    }

    public function test_the_dashboard_shows_meetings_for_today_and_tomorrow(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 09:00:00'));

        $md = $this->user('Managing Director', 'md.meet@example.com', User::ROLE_MANAGING_DIRECTOR);

        \App\Models\Meeting::query()->create([
            'title' => 'Standup today',
            'starts_at' => now()->setTime(10, 0),
            'type' => 'Physical',
            'location' => 'Boardroom',
            'created_by' => $md->id,
        ]);

        \App\Models\Meeting::query()->create([
            'title' => 'Planning tomorrow',
            'starts_at' => now()->addDay()->setTime(9, 0),
            'type' => 'Virtual',
            'meeting_link' => 'https://meet.example/abc',
            'created_by' => $md->id,
        ]);

        \App\Models\Meeting::query()->create([
            'title' => 'Old meeting',
            'starts_at' => now()->subDays(3),
            'type' => 'Physical',
            'created_by' => $md->id,
        ]);

        $this->actingAs($md)->get('/')
            ->assertOk()
            ->assertSee('Standup today')
            ->assertSee('Planning tomorrow')
            ->assertDontSee('Old meeting')
            ->assertSee('Upcoming Meetings and Public Holidays');

        Carbon::setTestNow();
    }

    public function test_a_director_approves_and_the_managing_director_releases(): void
    {
        $director = $this->user('Director', 'director.init@example.com', User::ROLE_DIRECTOR);
        $md = $this->user('Managing Director', 'md.release@example.com', User::ROLE_MANAGING_DIRECTOR);

        $this->actingAs($director)->post(route('requisitions.store'), [
            'title' => 'New laptops',
            'addressed_to' => 'Directors',
            'category' => 'Hardware',
            'priority' => 'High',
            'action' => 'submit',
            'department_id' => $director->department_id,
            'items' => [
                ['description' => 'Laptop', 'payment_type' => 'Bank', 'quantity' => 1, 'estimated_unit_cost' => 15000],
            ],
        ])->assertRedirect();

        $requisition = \App\Models\Requisition::query()->firstOrFail();

        // The managing director may not approve; the director does.
        $this->actingAs($md)->post(route('requisitions.approve', $requisition))->assertForbidden();

        $this->actingAs($director)->post(route('requisitions.approve', $requisition), ['decision_notes' => 'Approved.'])->assertRedirect();
        $this->assertSame(\App\Models\Requisition::STATUS_APPROVED, $requisition->fresh()->status);

        // Releasing the funds belongs to the managing director.
        $this->actingAs($director)->post(route('requisitions.release-funds', $requisition))->assertForbidden();
        $this->actingAs($md)->post(route('requisitions.release-funds', $requisition), ['release_notes' => 'Released.'])->assertRedirect();

        $this->assertSame(\App\Models\Requisition::STATUS_FUNDS_RELEASED, $requisition->fresh()->status);
        $this->assertSame($md->id, $requisition->fresh()->released_by);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => Str::slug('Directors')],
            ['name' => 'Directors', 'is_active' => true],
        );

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
