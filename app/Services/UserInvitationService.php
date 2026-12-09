<?php

namespace App\Services;

use App\Mail\UserInvitationMail;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class UserInvitationService
{
    public function __construct(private readonly LocalMailMirror $localMailMirror) {}

    public function invite(User $user, ?User $inviter, bool $sendEmail = true): UserInvitation
    {
        return DB::transaction(function () use ($user, $inviter, $sendEmail): UserInvitation {
            $user->invitations()
                ->where('status', UserInvitation::STATUS_PENDING)
                ->update(['status' => UserInvitation::STATUS_EXPIRED]);

            $token = Str::random(48);
            $invitation = $user->invitations()->create([
                'invited_by' => $inviter?->id,
                'email' => (string) $user->email,
                'token_hash' => $this->hashToken($token),
                'status' => UserInvitation::STATUS_PENDING,
                'expires_at' => now()->addDays(7),
            ]);

            $user->forceFill([
                'invited_by' => $inviter?->id,
                'invited_at' => now(),
                'invitation_accepted_at' => null,
            ])->save();

            if ($sendEmail) {
                $this->send($user, $invitation, $token);
            }

            // The plain token is only available here, so it is returned alongside
            // the record for callers that show the link instead of emailing it.
            $invitation->setAttribute('plain_token', $token);

            return $invitation->fresh()->setAttribute('plain_token', $token);
        });
    }

    public function resend(User $user, ?User $inviter): UserInvitation
    {
        return $this->invite($user, $inviter);
    }

    public function findPendingByToken(string $token): ?UserInvitation
    {
        return UserInvitation::query()
            ->with(['user.department'])
            ->where('token_hash', $this->hashToken($token))
            ->where('status', UserInvitation::STATUS_PENDING)
            ->first();
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function send(User $user, UserInvitation $invitation, string $token): void
    {
        try {
            $this->localMailMirror->sendMailable($user->email, new UserInvitationMail($user, $invitation, $token));
            Mail::to($user->email)->send(new UserInvitationMail($user, $invitation, $token));

            $invitation->update([
                'status' => UserInvitation::STATUS_PENDING,
                'sent_at' => now(),
                'last_error' => null,
            ]);
        } catch (Throwable $exception) {
            $invitation->update([
                'status' => UserInvitation::STATUS_EMAIL_FAILED,
                'last_error' => $exception->getMessage(),
            ]);
        }
    }
}
