<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\AuditLogService;
use App\Services\UserInvitationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()
                ->with(['department', 'invitations' => fn ($query) => $query->latest()])
                ->orderBy('name')
                ->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        $actor = $request->user();

        abort_unless($actor->canCreateAccounts(), 403);

        // Officers and heads only ever add juniors to their own department.
        $restricted = ! $actor->canManageUsers();

        return view('admin.users.create', [
            'user' => new User([
                'role' => User::ROLE_DEPARTMENT_USER,
                'level' => $restricted ? User::LEVEL_TRAINEE : null,
                'department_id' => $restricted ? $actor->department_id : null,
                'is_active' => true,
            ]),
            'departments' => $restricted
                ? Department::query()->whereKey($actor->department_id)->get()
                : Department::query()->where('is_active', true)->orderBy('name')->get(),
            'roles' => $actor->assignableRoles(),
            'levels' => $actor->assignableLevels(),
            'restricted' => $restricted,
        ]);
    }

    public function store(Request $request, UserInvitationService $invitations): RedirectResponse
    {
        $actor = $request->user();

        abort_unless($actor->canCreateAccounts(), 403);

        $data = $this->validatedForInvite($request);
        $this->guardAssignableRole($request, (string) $data['role']);

        // A departmental officer may only create trainees/interns in their own
        // department, regardless of what the form sends.
        if (! $actor->canManageUsers()) {
            if ($actor->department_id === null) {
                return back()->withInput()->withErrors([
                    'department_id' => 'Your account is not linked to a department, so you cannot add team members.',
                ]);
            }

            if (! in_array($data['level'] ?? null, User::JUNIOR_LEVELS, true)) {
                return back()->withInput()->withErrors([
                    'level' => 'You may only add trainees and interns.',
                ]);
            }

            $data['role'] = User::ROLE_DEPARTMENT_USER;
            $data['department_id'] = $actor->department_id;
        }

        $data['name'] = ($data['name'] ?? null) ?: $this->nameFromEmail($data['email']);
        $data['username'] = ($data['username'] ?? null) ?: null;
        $data['receives_submissions'] = $request->boolean('receives_submissions');
        $data['can_access_sppra'] = $request->boolean('can_access_sppra');

        $landing = $actor->canManageUsers() ? route('users.index') : route('team.create');

        // Invitation onboarding stays the default. An administrator may instead
        // hand over credentials directly, which is what makes local testing and
        // staff without a mailbox workable.
        if ($request->boolean('activate_now')) {
            $activation = $request->validate([
                'password' => ['required', 'string', 'min:8'],
            ]);

            User::query()->create($data + [
                'password' => $activation['password'],
                'is_active' => true,
                'invited_by' => $actor->id,
                'invited_at' => now(),
                'invitation_accepted_at' => now(),
            ])->forceFill(['email_verified_at' => now()])->save();

            return redirect($landing)
                ->with('success', 'User created and activated with the password you set.');
        }

        $data['password'] = Str::password(24);
        $data['is_active'] = false;

        $user = User::query()->create($data);
        $invitation = $invitations->invite($user, $actor);

        $message = $invitation->status === UserInvitation::STATUS_EMAIL_FAILED
            ? 'User invitation was created, but the email could not be sent. Check SMTP settings and resend.'
            : 'Invitation sent.';

        return redirect($landing)->with($invitation->status === UserInvitation::STATUS_EMAIL_FAILED ? 'warning' : 'success', $message);
    }

    public function show(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($actor->canEditAccounts() && $actor->canEditUser($user)) {
            return redirect()->route('users.edit', $user);
        }

        if ($actor->canViewUserProfile($user)) {
            return redirect()->route('user-information.show', $user);
        }

        return redirect()->route('users.index');
    }

    public function edit(Request $request, User $user): View
    {
        // Account details are Human Resources' work: nobody edits their own record.
        $this->guardManagedUser($request, $user);

        abort_unless($request->user()->canEditAccounts(), 403, 'Only Human Resources may edit account details.');
        $this->guardEditableUser($request, $user);

        return view('admin.users.edit', [
            'user' => $user,
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(),
            'roles' => $request->user()->assignableRoles(),
            'levels' => User::LEVELS,
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        // Account details are edited by Human Resources alone, never by the
        // account holder.
        $this->guardManagedUser($request, $user);
        abort_unless($request->user()->canEditAccounts(), 403, 'Only Human Resources may edit account details.');

        $this->guardEditableUser($request, $user);

        $data = $this->validated($request, $user);
        $this->guardAssignableRole($request, (string) $data['role']);

        if (! $data['password']) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data): void {
            $deactivating = $user->is_active && ! (bool) $data['is_active'];
            $user->fill($data);
            if ($deactivating) {
                $this->revokeAccess($user);
            } else {
                $user->save();
            }
        });

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    public function passwordResetForm(Request $request, User $user): View
    {
        abort_unless($request->user()->canResetStaffPassword($user), 403);

        return view('admin.users.password', ['user' => $user]);
    }

    public function resetStaffPassword(Request $request, User $user, AuditLogService $audit): RedirectResponse
    {
        abort_unless($request->user()->canResetStaffPassword($user), 403);

        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($request, $user, $data, $audit): void {
            $target = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($request->user()->canResetStaffPassword($target), 403);

            $target->setRememberToken(Str::random(60));
            $target->forceFill(['password' => $data['password']])->save();

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $target->id)->delete();
            }

            $audit->record('staff_password_reset', $target, 'Human Resources reset a staff password.');
        });

        return redirect()->route('users.index')->with('success', 'Staff password reset.');
    }

    public function resendInvitation(Request $request, User $user, UserInvitationService $invitations): RedirectResponse
    {
        $this->guardManagedUser($request, $user);

        if (! $user->email) {
            return back()->with('warning', 'This user has no email address to invite.');
        }

        if ($user->invitation_accepted_at) {
            return back()->with('warning', 'This user has already accepted an invitation.');
        }

        $invitation = $invitations->resend($user, $request->user());

        return back()->with(
            $invitation->status === UserInvitation::STATUS_EMAIL_FAILED ? 'warning' : 'success',
            $invitation->status === UserInvitation::STATUS_EMAIL_FAILED
                ? 'Invitation regenerated, but the email could not be sent. Check SMTP settings.'
                : 'Invitation resent.',
        );
    }

    public function deactivate(Request $request, User $user, AuditLogService $audit): RedirectResponse
    {
        $this->guardManagedUser($request, $user);

        abort_unless($request->user()->canDeleteUsers() && ! $user->isManagingDirector(), 403);
        if ($request->user()->is($user)) {
            return back()->with('warning', 'You cannot deactivate your own account from this list.');
        }

        if ($user->is_active) {
            DB::transaction(function () use ($user, $audit): void {
                $this->revokeAccess($user);
                $audit->record('user_deactivated', $user, 'Staff account deactivated.');
            });
        }

        return back()->with('success', 'Account deactivated. Staff records were kept.');
    }

    private function revokeAccess(User $user): void
    {
        // Rotate persistent sign-in even if session storage is not database-backed.
        $user->setRememberToken(Str::random(60));
        $user->forceFill(['is_active' => false])->save();
        $user->invitations()->where('status', UserInvitation::STATUS_PENDING)
            ->update(['status' => UserInvitation::STATUS_EXPIRED]);

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))
                ->where('user_id', $user->id)->delete();
        }
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->guardManagedUser($request, $user);

        if (! $request->user()->canDeleteUsers()) {
            abort(403);
        }

        if ($request->user()->is($user)) {
            return back()->with('warning', 'You cannot delete your own account.');
        }

        $user->delete();

        return redirect()->route('users.index')->with('success', 'User deleted.');
    }


    /**
     * Generate a fresh invitation and hand the admin the link to share, for
     * when email cannot reach the new starter.
     */
    public function invitationLink(Request $request, User $user, UserInvitationService $invitations): RedirectResponse
    {
        $this->guardManagedUser($request, $user);

        if (! $user->email) {
            return back()->with('warning', 'This user has no email address.');
        }

        $invitation = $invitations->invite($user, $request->user(), false);

        return redirect()->route('users.index')->with('invitation_link', [
            'name' => $user->name,
            'url' => route('invitations.accept', $invitation->plain_token),
            'expires' => $invitation->expires_at?->format('d M Y'),
        ]);
    }

    /**
     * Only staff administrators may manage accounts, and only a super admin
     * may act on another super admin.
     */
    private function guardManagedUser(Request $request, ?User $target = null): void
    {
        $actor = $request->user();

        if (! $actor->canManageUsers()) {
            abort(403);
        }

        // The business admin and directors are peers and may manage each other's
        // accounts. The front desk onboards ordinary staff only, so it may never
        // touch an administrator or a director.
        if ($target !== null
            && $actor->hasRole(User::ROLE_RECEPTION)
            && ! $target->hasRole(User::ROLE_DEPARTMENT_USER, User::ROLE_RECEPTION)) {
            abort(403, 'The front desk may only manage ordinary staff accounts.');
        }
    }

    /**
     * Blocks privilege escalation: an actor may only assign roles they are
     * allowed to hand out (business admins cannot create super admins).
     */
    private function guardAssignableRole(Request $request, string $role): void
    {
        if (! array_key_exists($role, $request->user()->assignableRoles())) {
            abort(403, 'You are not allowed to assign that role.');
        }
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required_without:email', 'nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')->ignore($user)],
            'email' => ['required_without:username', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', 'min:8'],
            'employee_no' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'level' => ['nullable', Rule::in(User::LEVELS)],
            'department_id' => ['required', 'exists:departments,id'],
            'is_active' => ['nullable', 'boolean'],
            'receives_submissions' => ['nullable', 'boolean'],
            'can_access_sppra' => ['nullable', 'boolean'],
        ]) + [
            'is_active' => $request->boolean('is_active'),
            'receives_submissions' => $request->boolean('receives_submissions'),
            'can_access_sppra' => $request->boolean('can_access_sppra'),
        ];
    }

    private function validatedForInvite(Request $request): array
    {
        return $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('users', 'username')],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'employee_no' => ['nullable', 'string', 'max:40'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'level' => ['nullable', Rule::in(User::LEVELS)],
            'department_id' => ['required', 'exists:departments,id'],
            'receives_submissions' => ['nullable', 'boolean'],
            'can_access_sppra' => ['nullable', 'boolean'],
        ]);
    }

    private function nameFromEmail(string $email): string
    {
        return Str::of($email)
            ->before('@')
            ->replace(['.', '_', '-'], ' ')
            ->title()
            ->toString();
    }

    /**
     * Directors and managing directors may read, add and delete accounts, but
     * changing an account is reserved for the staff administrators.
     */
    private function guardEditableUser(Request $request, User $target): void
    {
        if (! $request->user()->canEditUser($target)) {
            abort(403, 'Account details can only be changed by the account holder.');
        }
    }

}