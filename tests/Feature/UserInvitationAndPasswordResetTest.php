<?php

namespace Tests\Feature;

use App\Mail\PasswordResetOtpMail;
use App\Mail\UserInvitationMail;
use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserInvitationAndPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_invites_user_and_user_accepts_with_password(): void
    {
        Mail::fake();
        $admin = $this->user('HR User', 'hr@example.com', User::ROLE_HR);
        $department = $this->department('MIS Department');

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Invited Staff',
            'email' => 'invited@example.com',
            'role' => User::ROLE_DEPARTMENT_USER,
            'department_id' => $department->id,
        ])->assertRedirect(route('users.index'));

        $invitedUser = User::query()->where('email', 'invited@example.com')->firstOrFail();
        $this->assertFalse($invitedUser->is_active);
        $this->assertNotNull($invitedUser->invited_at);
        $this->assertNull($invitedUser->invitation_accepted_at);

        $token = null;
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$token): bool {
            $token = $mail->token;

            return $mail->hasTo('invited@example.com');
        });

        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->get(route('invitations.accept', $token))->assertOk();
        $this->post(route('invitations.accept.store', $token), [
            'name' => 'Invited Staff',
            'username' => 'invited.staff',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('dashboard'));

        $invitedUser->refresh();
        $this->assertAuthenticatedAs($invitedUser);
        $this->assertTrue($invitedUser->is_active);
        $this->assertSame('invited.staff', $invitedUser->username);
        $this->assertNotNull($invitedUser->invitation_accepted_at);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('passwordRoles')]
    public function test_password_change_access_is_role_scoped(string $role, bool $allowed): void
    {
        $user = $this->user('Portal User', 'portal@example.com', $role);

        $this->actingAs($user);
        $page = $this->get(route('user-profile.index'))->assertOk();
        if ($allowed) {
            $page->assertSee(route('profile.password'), false);
            $this->get(route('profile.password'))->assertOk();
        } else {
            $page->assertDontSee(route('profile.password'), false);
            $this->get(route('profile.password'))->assertForbidden();
        }

        $response = $this->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ]);
        if ($allowed) {
            $response->assertRedirect();
        } else {
            $response->assertForbidden();
        }
        $this->assertTrue(Hash::check($allowed ? 'changed-password' : 'password', $user->fresh()->password));
    }

    public static function passwordRoles(): array
    {
        return [
            'HR' => [User::ROLE_HR, true],
            'office admin performs HR' => [User::ROLE_OFFICE_ADMIN, true],
            'director' => [User::ROLE_DIRECTOR, true],
            'managing director' => [User::ROLE_MANAGING_DIRECTOR, true],
            'employee' => [User::ROLE_DEPARTMENT_USER, false],
            'front desk' => [User::ROLE_RECEPTION, false],
            'business development' => [User::ROLE_BUSINESS_ADMIN, false],
        ];
    }

    public function test_staff_cannot_request_or_redeem_password_reset_code(): void
    {
        Mail::fake();
        $user = $this->user('Staff Member', 'staff@example.com', User::ROLE_DEPARTMENT_USER);
        $otps = app(\App\Services\PasswordResetOtpService::class);
        $existing = \App\Models\PasswordResetOtp::query()->create([
            'user_id' => $user->id,
            'email' => $user->email,
            'code_hash' => $otps->hashCode('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.reset.form', ['email' => $user->email]));
        Mail::assertNothingSent();
        $this->assertDatabaseCount('password_reset_otps', 1);

        $this->post(route('password.reset'), [
            'email' => $user->email,
            'otp' => '123456',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])->assertSessionHasErrors('otp');

        $this->assertNull($existing->fresh()->used_at);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_management_can_sign_in_after_changing_own_password(): void
    {
        $user = $this->user('Portal User', 'portal@example.com', User::ROLE_DIRECTOR);

        $this->actingAs($user)->put(route('profile.password.update'), [
            'current_password' => 'password',
            'password' => 'changed-password',
            'password_confirmation' => 'changed-password',
        ])->assertRedirect();

        auth()->logout();

        $this->post(route('login.store'), [
            'login' => $user->email,
            'password' => 'changed-password',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_invited_user_can_reset_password_with_email_otp(): void
    {
        Mail::fake();
        $user = $this->user('Reset User', 'reset@example.com', User::ROLE_HR);

        $this->post(route('password.email'), [
            'email' => 'reset@example.com',
        ])->assertRedirect(route('password.reset.form', ['email' => 'reset@example.com']));

        $otp = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use (&$otp): bool {
            $otp = $mail->otp;

            return $mail->hasTo('reset@example.com');
        });

        $this->post(route('password.reset'), [
            'email' => 'reset@example.com',
            'otp' => $otp,
            'password' => 'reset-password',
            'password_confirmation' => 'reset-password',
        ])->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'login' => 'reset@example.com',
            'password' => 'reset-password',
        ])->assertRedirect(route('dashboard'));
    }

    public function test_only_hr_can_reset_staff_passwords_and_cannot_reset_management(): void
    {
        $staff = $this->user('Staff', 'staff@example.com', User::ROLE_DEPARTMENT_USER);
        $management = $this->user('Director', 'director@example.com', User::ROLE_DIRECTOR);
        $hr = $this->user('HR', 'hr@example.com', User::ROLE_HR);
        $frontDesk = $this->user('Front Desk', 'front@example.com', User::ROLE_RECEPTION);
        $payload = [
            'current_password' => 'password',
            'password' => 'new-staff-password',
            'password_confirmation' => 'new-staff-password',
        ];

        foreach ([$staff, $management, $frontDesk] as $actor) {
            $this->actingAs($actor)->get(route('users.password.edit', $staff))->assertForbidden();
            $this->put(route('users.password.update', $staff), $payload)->assertForbidden();
        }
        $this->assertTrue(Hash::check('password', $staff->fresh()->password));

        $this->actingAs($hr)->get(route('users.index'))->assertSee(route('users.password.edit', $staff), false);
        $this->get(route('users.password.edit', $staff))->assertOk();
        $this->put(route('users.password.update', $management), $payload)->assertForbidden();
        $this->put(route('users.password.update', $staff), ['current_password' => 'incorrect'] + $payload)
            ->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password', $staff->fresh()->password));
        $this->put(route('users.password.update', $staff), $payload)->assertRedirect(route('users.index'));
        $this->assertTrue(Hash::check('new-staff-password', $staff->fresh()->password));
        $this->assertTrue(Hash::check('password', $management->fresh()->password));
    }

    public function test_uninvited_email_does_not_receive_password_reset_otp(): void
    {
        Mail::fake();
        User::query()->create([
            'name' => 'Manual User',
            'email' => 'manual@example.com',
            'password' => 'password',
            'role' => User::ROLE_HR,
            'is_active' => true,
        ]);

        $this->post(route('password.email'), [
            'email' => 'manual@example.com',
        ])->assertRedirect(route('password.reset.form', ['email' => 'manual@example.com']));

        Mail::assertNothingSent();
    }

    private function department(string $name): Department
    {
        return Department::query()->create([
            'name' => $name,
            'slug' => Str::slug($name),
            'is_active' => true,
        ]);
    }

    private function user(string $name, string $email, string $role): User
    {
        return User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'is_active' => true,
            'invited_at' => now(),
            'invitation_accepted_at' => now(),
        ]);
    }
}
