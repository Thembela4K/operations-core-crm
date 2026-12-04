<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TenderCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tender_can_be_created_without_an_owner_and_assigned_to_a_department(): void
    {
        $department = $this->department('MIS Department');
        $admin = $this->user('Admin', 'admin.tender.create@example.com');
        $target = $this->department('GIS Department');

        $this->actingAs($admin)->post(route('tender-proposals.store'), [
            'tender_reference' => 'TDR-NEW-1',
            'title' => 'Network upgrade',
            'closing_date' => '2027-01-30',
            'tender_document' => UploadedFile::fake()->create('notice.pdf', 40, 'application/pdf'),
            'department_id' => $target->id,
            'due_date' => '2026-12-20',
            'instructions' => 'Produce the technical response',
        ])->assertRedirect();

        $tender = TenderProposal::query()->where('tender_reference', 'TDR-NEW-1')->firstOrFail();

        // The blank owner falls back to the person creating it.
        $this->assertSame($admin->name, $tender->owner);
        $this->assertSame('Assigned', $tender->status);

        $this->assertDatabaseHas('assignments', [
            'assignable_id' => $tender->id,
            'department_id' => $target->id,
        ]);
    }

    private function department(string $name): Department
    {
        return Department::query()->firstOrCreate(
            ['slug' => \Illuminate\Support\Str::slug($name)],
            ['name' => $name, 'is_active' => true],
        );
    }

    private function user(string $name, string $email): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => User::ROLE_BUSINESS_ADMIN,
            'department_id' => $this->department('Admin (Reception)')->id,
            'is_active' => true,
        ]);
    }
}
