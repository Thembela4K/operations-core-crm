<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_call_a_meeting_and_tag_stakeholders(): void
    {
        $officer = $this->user('Officer', 'officer.meet@example.com');
        $colleague = $this->user('Colleague', 'colleague.meet@example.com');

        $this->actingAs($officer)->post(route('meetings.store'), [
            'title' => 'Tender kick-off',
            'agenda' => 'Scope, timeline and owners.',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'type' => 'Virtual',
            'meeting_link' => 'https://meet.example/xyz',
            'attendees' => [$colleague->id],
        ])->assertRedirect();

        $meeting = Meeting::query()->firstOrFail();

        $this->assertSame('Virtual', $meeting->type);
        $this->assertSame('https://meet.example/xyz', $meeting->meeting_link);
        $this->assertTrue($meeting->attendees->contains($colleague));
    }

    public function test_a_tagged_person_sees_the_meeting_on_their_dashboard(): void
    {
        $organiser = $this->user('Organiser', 'organiser.meet@example.com');
        $attendee = $this->user('Attendee', 'attendee.meet@example.com');
        $outsider = $this->user('Outsider', 'outsider.meet@example.com');

        $meeting = Meeting::query()->create([
            'title' => 'Budget review',
            'starts_at' => now()->addDay()->setTime(11, 0),
            'type' => 'Physical',
            'location' => 'Boardroom',
            'created_by' => $organiser->id,
        ]);
        $meeting->attendees()->sync([$attendee->id]);

        $this->actingAs($attendee)->get('/')->assertOk()->assertSee('Budget review');
        $this->actingAs($outsider)->get('/')->assertOk()->assertDontSee('Budget review');
    }

    private function user(string $name, string $email): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => Str::slug('MIS Department')],
            ['name' => 'MIS Department', 'is_active' => true],
        );

        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => User::ROLE_DEPARTMENT_USER,
            'level' => User::LEVEL_OFFICER,
            'department_id' => $department->id,
            'is_active' => true,
        ]);
    }
}
