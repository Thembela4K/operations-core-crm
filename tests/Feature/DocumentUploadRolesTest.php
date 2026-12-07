<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Company documents: Director, Managing Director, Business Admin and Front Desk.
 * Attachments on records: anyone who can open the record.
 */
class DocumentUploadRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_four_trusted_roles_can_file_company_documents(): void
    {
        foreach ([User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR, User::ROLE_BUSINESS_ADMIN, User::ROLE_RECEPTION] as $role) {
            $user = $this->user('Uploader', str_replace('_', '.', $role).'.co@example.com', $role);

            $this->actingAs($user)->post(route('documents.company.store'), [
                'category' => array_key_first(\App\Models\Document::COMPANY_CATEGORIES),
                'title' => 'Company doc '.$role,
                'document' => UploadedFile::fake()->create('co-'.$role.'.pdf', 20, 'application/pdf'),
            ])->assertRedirect();
        }

        $this->assertSame(4, \App\Models\Document::query()->whereNotNull('documentable_id')->orWhereNull('documentable_id')->count());
    }

    public function test_a_department_user_may_not_file_a_company_document(): void
    {
        $officer = $this->user('Officer', 'officer.co@example.com', User::ROLE_DEPARTMENT_USER);

        $this->actingAs($officer)->post(route('documents.company.store'), [
            'category' => array_key_first(\App\Models\Document::COMPANY_CATEGORIES),
            'title' => 'Should not exist',
            'document' => UploadedFile::fake()->create('nope.pdf', 10, 'application/pdf'),
        ])->assertForbidden();
    }

    public function test_anyone_can_attach_a_document_to_their_own_record(): void
    {
        $officer = $this->user('Officer', 'officer.attach@example.com', User::ROLE_DEPARTMENT_USER);
        $tender = $this->tenderFor($officer);

        $this->actingAs($officer)->post(route('documents.store'), [
            'module' => 'tender_proposal',
            'record_id' => $tender->id,
            'document' => UploadedFile::fake()->create('response.pdf', 15, 'application/pdf'),
        ])->assertRedirect();

        $this->assertDatabaseHas('documents', [
            'documentable_id' => $tender->id,
            'original_name' => 'response.pdf',
        ]);
    }

    private function tenderFor(User $owner): TenderProposal
    {
        $tender = TenderProposal::query()->create([
            'tender_reference' => 'TDR-ATT-'.uniqid(),
            'title' => 'Attachment test',
            'owner' => $owner->name,
            'received_date' => now()->toDateString(),
            'closing_date' => now()->addDays(10)->toDateString(),
            'status' => 'Assigned',
            'priority' => 'High',
            'rating' => 0,
            'risk' => 'Low',
            'progress_percent' => 0,
            'created_by' => $owner->id,
        ]);

        // The officer's department is assigned, so the record is theirs to open.
        $tender->assignments()->create([
            'assignable_type' => TenderProposal::class,
            'assignable_id' => $tender->id,
            'department_id' => $owner->department_id,
            'assigned_user_id' => $owner->id,
            'assignee_name' => $owner->name,
            'assignee_email' => $owner->email,
            'status' => 'Assigned',
            'workflow_status' => 'Assigned',
            'assigned_at' => now(),
            'created_by' => $owner->id,
        ]);

        return $tender;
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => 'mis-department'],
            ['name' => 'MIS Department', 'is_active' => true],
        );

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
