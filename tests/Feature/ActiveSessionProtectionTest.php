<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActiveSessionProtectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_session_is_signed_out_on_a_personal_page(): void
    {
        $member = $this->account('former@example.test', User::ROLE_DEPARTMENT_USER, false);

        $this->actingAs($member)->get(route('profile.information'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_deactivation_keeps_staff_records_and_revokes_persistent_access(): void
    {
        $director = $this->account('director@example.test', User::ROLE_DIRECTOR);
        $member = $this->account('member@example.test', User::ROLE_DEPARTMENT_USER);
        $member->forceFill(['remember_token' => 'previous-token'])->save();
        $member->invitations()->create([
            'email' => $member->email,
            'token_hash' => hash('sha256', 'test-pending-invitation'),
            'status' => UserInvitation::STATUS_PENDING,
            'expires_at' => now()->addHour(),
        ]);
        foreach ([$member, $director] as $account) {
            DB::table('sessions')->insert([
                'id' => 'offboarding-test-'.$account->id,
                'user_id' => $account->id,
                'payload' => '',
                'last_activity' => now()->timestamp,
            ]);
        }
        config(['session.driver' => 'database']);

        $this->actingAs($director)->post(route('users.deactivate', $member))
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('users', ['id' => $member->id, 'is_active' => false]);
        $this->assertNotSame('previous-token', $member->fresh()->getRememberToken());
        $this->assertDatabaseMissing('sessions', ['id' => 'offboarding-test-'.$member->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'offboarding-test-'.$director->id]);
        $this->assertDatabaseHas('user_invitations', ['user_id' => $member->id, 'status' => UserInvitation::STATUS_EXPIRED]);
    }

    public function test_reception_cannot_deactivate_staff(): void
    {
        $reception = $this->account('reception@example.test', User::ROLE_RECEPTION);
        $member = $this->account('member@example.test', User::ROLE_DEPARTMENT_USER);
        $this->actingAs($reception)->post(route('users.deactivate', $member))->assertForbidden();
        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_sign_in_recovers_after_the_failure_limit_expires(): void
    {
        $member = $this->account('member@example.test', User::ROLE_DEPARTMENT_USER);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post(route('login.store'), ['login' => $member->email, 'password' => 'incorrect'])
                ->assertSessionHasErrors(['login' => 'The supplied credentials could not be verified.']);
        }
        $this->post(route('login.store'), ['login' => strtoupper($member->email), 'password' => 'local-test-password'])
            ->assertSessionHasErrors(['login' => 'Too many sign-in attempts. Try again shortly.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login.store'), ['login' => $member->email, 'password' => 'local-test-password'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($member);
    }

    private function account(string $address, string $role, bool $active = true): User
    {
        return User::query()->create([
            'name' => 'Test account',
            'email' => $address,
            'password' => 'local-test-password',
            'role' => $role,
            'is_active' => $active,
        ]);
    }
}
