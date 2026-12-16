@extends('layouts.app')

@section('content')
    @if(session('invitation_link'))
        @php($invite = session('invitation_link'))
        <div class="panel mb-4 border border-sky-200 bg-sky-50 p-4">
            <p class="text-sm font-semibold text-sky-900">Invitation link for {{ $invite['name'] }}</p>
            <p class="mt-1 text-xs text-sky-800">Share this with them directly. It expires {{ $invite['expires'] }}.</p>
            <input class="input mt-2" type="text" value="{{ $invite['url'] }}" readonly onclick="this.select()">
        </div>
    @endif
    <div class="flex items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Users</h1>
            <p class="page-subtitle">Create staff accounts, roles, review access, and department-level permissions.</p>
        </div>
        @if(auth()->user()->canCreateAccounts())
            <a class="btn-primary" href="{{ route('users.create') }}">Invite User</a>
        @endif
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead><tr><th>Name</th><th>Login</th><th>Role</th><th>Department</th><th>Invitation</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @foreach($users as $user)
                    @php($latestInvitation = $user->invitations->first())
                    <tr>
                        <td>{{ $user->name }}</td>
                        <td>{{ $user->username ?: '-' }}<br><span class="text-xs text-neutral-500">{{ $user->email ?: 'No email' }}</span></td>
                        <td>{{ \App\Models\User::ROLES[$user->role] ?? $user->role }}</td>
                        <td>{{ $user->department?->name ?? '-' }}</td>
                        <td>
                            @if($user->invitation_accepted_at)
                                Accepted
                            @elseif($latestInvitation)
                                {{ $latestInvitation->status }}
                                <div class="text-xs text-neutral-500">Expires {{ $latestInvitation->expires_at->toFormattedDateString() }}</div>
                            @else
                                Legacy / manual
                            @endif
                        </td>
                        <td>{{ $user->is_active ? 'Active' : 'Inactive' }}</td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if(! auth()->user()->isReadOnly() && $user->email && ! $user->invitation_accepted_at)
                                    <form method="POST" action="{{ route('users.resend-invitation', $user) }}">
                                        @csrf
                                        <button class="link" type="submit">Resend</button>
                                    </form>
                                    <form method="POST" action="{{ route('users.invitation-link', $user) }}">
                                        @csrf
                                        <button class="link" type="submit">Get link</button>
                                    </form>
                                @endif
                                @if(auth()->user()->canViewUserProfile($user))
                                    <a class="link" href="{{ route('user-information.show', $user) }}">View</a>
                                @endif
                                @if($user->is_active && auth()->user()->canDeleteUsers() && ! auth()->user()->is($user) && ! $user->isManagingDirector() && ! auth()->user()->isReadOnly())
                                    <form method="POST" action="{{ route('users.deactivate', $user) }}"
                                          onsubmit="return confirm('Deactivate this account and sign it out? Staff records will be kept.')">
                                        @csrf
                                        <button class="link text-rose-700" type="submit">Deactivate</button>
                                    </form>
                                @endif
                                @if(auth()->user()->canResetStaffPassword($user))
                                    <a class="link" href="{{ route('users.password.edit', $user) }}">Reset password</a>
                                @endif
                                @if(auth()->user()->canEditAccounts() && auth()->user()->canEditUser($user))
                                    <a class="link" href="{{ route('users.edit', $user) }}">Edit my details</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $users->links() }}</div>
    </section>
@endsection
