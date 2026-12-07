<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\TenderProposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Only the Director, Managing Director, Business Admin and Front Desk may
 * upload documents.
 */
class DocumentUploadRolesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_four_trusted_roles_can_upload(): void
    {
        foreach ([User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR, User::ROLE_BUSINESS_ADMIN, User::ROLE_RECEPTION] as $role) {
            $user = $this->user('Uploader', str_replace('_', '.', $role).'.docs@example.com', $role);
            $tender = $this->tender($user);

            $this->actingAs($user)->post(route('documents.store'), [
                'module' => 'tender_proposal',
                'record_id' => $tender->id,
                'document' => UploadedFile::fake()->create('doc-'.$role.'.pdf', 20, 'application/pdf'),
            ])->assertRedirect();

            $this->assertDatabaseHas('documents', ['documentable_id' => $tender->id, 'original_name' => 'doc-'.$role.'.pdf']);
        }
    }

    public function test_a_department_user_may_not_upload(): void
    {
        $officer = $this->user('Officer', 'officer.docs@example.com', User::ROLE_DEPARTMENT_USER);
        $tender = $this->tender($officer);

        $this->actingAs($officer)->post(route('documents.store'), [
            'module' => 'tender_proposal',
            'record_id' => $tender->id,
            'document' => UploadedFile::fake()->create('nope.pdf', 10, 'application/pdf'),
        ])->assertForbidden();

        $this->assertDatabaseMissing('documents', ['documentable_id' => $tender->id]);
    }

    private function tender(User $owner): TenderProposal
    {
        return TenderProposal::query()->create([
            'tender_reference' => 'TDR-U-'.uniqid(),
            'title' => 'Upload roles',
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
