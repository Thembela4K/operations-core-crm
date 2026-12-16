@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">User Profile</h1>
            <p class="page-subtitle">Your own record. Read-only — Human Resources maintains these details.</p>
        </div>
        @if(auth()->user()->canChangeOwnPassword())
            <a class="btn-secondary" href="{{ route('profile.password') }}">Change Password</a>
        @endif
    </div>

    <section class="panel mt-6">
        <h2 class="section-title">Identity</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Name</dt><dd class="mt-1 font-semibold">{{ $subject->name }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Staff number</dt><dd class="mt-1">{{ $subject->employee_no ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Role</dt><dd class="mt-1">{{ \App\Models\User::ROLES[$subject->role] ?? $subject->role }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Department</dt><dd class="mt-1">{{ $department?->name ?? '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Level</dt><dd class="mt-1">{{ $subject->level ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Email</dt><dd class="mt-1">{{ $subject->email ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Contact</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Phone</dt><dd class="mt-1">{{ $profile->phone ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Alternate phone</dt><dd class="mt-1">{{ $profile->alternate_phone ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Personal email</dt><dd class="mt-1">{{ $profile->personal_email ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">City / town</dt><dd class="mt-1">{{ $profile->city ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Region</dt><dd class="mt-1">{{ $profile->region ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">National ID</dt><dd class="mt-1">{{ $profile->national_id ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Emergency contact</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Name</dt><dd class="mt-1">{{ $profile->emergency_contact_name ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Phone</dt><dd class="mt-1">{{ $profile->emergency_contact_phone ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Relationship</dt><dd class="mt-1">{{ $profile->emergency_contact_relationship ?: '—' }}</dd></div>
        </dl>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Banking</h2>
        <dl class="mt-4 grid gap-4 sm:grid-cols-3">
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Bank</dt><dd class="mt-1">{{ $profile->bank_name ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Account name</dt><dd class="mt-1">{{ $profile->bank_account_name ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Account number</dt><dd class="mt-1">{{ $profile->bank_account_number ?: '—' }}</dd></div>
            <div><dt class="text-xs uppercase tracking-wide text-neutral-500">Account type</dt><dd class="mt-1">{{ $profile->bank_account_type ?: '—' }}</dd></div>
        </dl>
    </section>
@endsection
