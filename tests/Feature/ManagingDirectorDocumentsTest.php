<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * The Managing Director is read-only, but may still file documents.
 */
class ManagingDirectorDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_managing_director_can_upload_a_tender_document(): void
    {
        $md = $this->user('Managing Director', 'md.docs@example.com', User::ROLE_MANAGING_DIRECTOR);
        $tender = $this->tender($md);

        $this->actingAs($md)->post(route('documents.store'), [
            'module' => 'tender_proposal',
            'record_id' => $tender->id,
            'document' => UploadedFile::fake()->create('signed-notice.pdf', 30, 'application/pdf'),
        ])->assertRedirect();

        $this->assertDatabaseHas('documents', [
            'documentable_id' => $tender->id,
            'original_name' => 'signed-notice.pdf',
        ]);
    }

    public function test_the_managing_director_still_cannot_edit_the_record(): void
    {
        $md = $this->user('Managing Director', 'md.docs2@example.com', User::ROLE_MANAGING_DIRECTOR);
        $tender = $this->tender($md);

        $this->actingAs($md)->put(route('tender-proposals.update', $tender), ['title' => 'Changed'])->assertForbidden();

        $this->assertNotSame('Changed', $tender->fresh()->title);
    }

    private function tender(User $owner): TenderProposal
    {
        return TenderProposal::query()->create([
            'tender_reference' => 'TDR-DOC-'.uniqid(),
            'title' => 'Document test',
            'owner' => $owner->name,
            'received_date' => now()->toDateString(),
            'closing_date' => now()->addDays(20)->toDateString(),
            'status' => 'Assigned',
            'priority' => 'High',
            'rating' => 0,
            'risk' => 'Low',
            'progress_percent' => 0,
            'created_by' => $owner->id,
        ]);
    }

    private function user(string $name, string $email, string $role): User
    {
        $department = Department::query()->firstOrCreate(
            ['slug' => 'directors'],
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
