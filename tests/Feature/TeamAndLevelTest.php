<?php

namespace Tests\Feature;

use App\Models\CrmTask;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Departmental officers add trainees and interns to their own department, and
 * week-plan deadlines appear on the reminders page.
 */
class TeamAndLevelTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_officer_can_no_longer_add_staff(): void
    {
        $department = $this->department('MIS Department');
        $officer = $this->user('Officer Person', 'officer@example.com', $department, User::LEVEL_OFFICER);

        // Accounts belong to Human Resources now.
        $this->actingAs($officer)->get(route('team.create'))->assertForbidden();
        $this->actingAs($officer)->post(route('team.store'), [
            'name' => 'New Trainee', 'email' => 'trainee@example.com',
            'role' => User::ROLE_DEPARTMENT_USER, 'level' => User::LEVEL_TRAINEE,
            'department_id' => $department->id, 'password' => 'password123', 'activate_now' => '1',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'trainee@example.com']);
    }

    public function test_a_department_head_can_no_longer_add_staff(): void
    {
        $department = $this->department('MIS Department');
        $head = $this->user('Head Person', 'head@example.com', $department, User::LEVEL_HEAD);

        $this->actingAs($head)->get(route('team.create'))->assertForbidden();
    }

    public function test_human_resources_adds_staff(): void
    {
        $department = $this->department('MIS Department');
        $hr = User::query()->create([
            'name' => 'HR Person', 'email' => 'hr.team@example.com', 'password' => 'password',
            'role' => User::ROLE_HR, 'department_id' => $department->id, 'is_active' => true,
        ]);

        $this->actingAs($hr)->get(route('users.create'))->assertOk();
    }

    public function test_a_director_can_assign_any_level(): void
    {
        $director = User::query()->create([
            'name' => 'Director',
            'email' => 'director.levels@example.com',
            'password' => 'password',
            'role' => User::ROLE_DIRECTOR,
            'is_active' => true,
        ]);

        $this->assertSame(User::LEVELS, $director->assignableLevels());
        $this->assertContains(User::LEVEL_OFFICER, $director->assignableLevels());

        $this->actingAs($director)->get(route('users.create'))
            ->assertOk()
            ->assertSee('Officer')
            ->assertSee('Head');
    }

    public function test_an_officer_is_still_limited_to_juniors(): void
    {
        $department = $this->department('MIS Department');
        $officer = $this->user('Officer Person', 'officer.levels@example.com', $department, User::LEVEL_OFFICER);

        $this->assertSame(User::JUNIOR_LEVELS, $officer->assignableLevels());
    }

    public function test_the_reminders_page_lists_week_plan_deadlines(): void
    {
        $department = $this->department('MIS Department');
        $user = $this->user('Deadline Owner', 'deadline@example.com', $department, User::LEVEL_OFFICER);

        CrmTask::query()->create([
            'task_number' => 'TSK-REMIND-1',
            'title' => 'Intern induction pack',
            'status' => CrmTask::STATUS_IN_PROGRESS,
            'priority' => 'High',
            'department_id' => $department->id,
            'assigned_to' => $user->id,
            'created_by' => $user->id,
            'due_date' => now()->addDay()->toDateString(),
        ]);

        $this->actingAs($user)->get(route('reminders.index'))
            ->assertOk()
            ->assertSee('TSK-REMIND-1')
            ->assertSee('Intern induction pack')
            ->assertSee('Week Plan Entry');
    }

    private function department(string $name): Department
    {
        return Department::query()->firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name, 'is_active' => true],
        );
    }

    private function user(string $name, string $email, Department $department, ?string $level = null): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => 'password',
                'role' => User::ROLE_DEPARTMENT_USER,
                'level' => $level,
                'department_id' => $department->id,
                'is_active' => true,
            ],
        );
    }
}
