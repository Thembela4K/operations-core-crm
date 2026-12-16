@extends('layouts.app')

@section('content')
<div class="max-w-xl">
    <h1 class="page-title">Reset staff password</h1>
    <p class="page-subtitle">Reset the password for {{ $user->name }}. Share the new password privately with this employee.</p>
    <form class="panel mt-6 space-y-4" action="{{ route('users.password.update', $user) }}" method="POST">
        @csrf
        @method('PUT')
        <label class="block">
            <span class="label">Your current password</span>
            <input class="input" name="current_password" type="password" autocomplete="current-password" required>
        </label>
        <label class="block">
            <span class="label">New staff password (at least 12 characters)</span>
            <input class="input" name="password" type="password" autocomplete="new-password" minlength="12" required>
        </label>
        <label class="block">
            <span class="label">Confirm new staff password</span>
            <input class="input" name="password_confirmation" type="password" autocomplete="new-password" required>
        </label>
        <div class="flex items-center gap-3">
            <button class="btn-primary" type="submit">Reset staff password</button>
            <a class="btn-secondary" href="{{ route('users.index') }}">Cancel</a>
        </div>
    </form>
</div>
@endsection
