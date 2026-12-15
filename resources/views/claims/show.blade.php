@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $claim->claim_number }} — {{ $claim->title }}</h1>
            <p class="page-subtitle">
                {{ $claim->user?->name }}
                @if($claim->user?->department) · {{ $claim->user->department->name }} @endif
                · {{ $claim->category }}
                · submitted {{ $claim->submitted_at?->format('d M Y') ?? '—' }}
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($manager && $claim->status === 'Submitted')
                <form method="POST" action="{{ route('claims.approve', $claim) }}">@csrf<button class="btn-primary" type="submit">Approve</button></form>
                <form method="POST" action="{{ route('claims.reject', $claim) }}">@csrf<button class="btn-secondary" type="submit">Decline</button></form>
            @endif
            @if($manager && $claim->status === 'Approved')
                <form method="POST" action="{{ route('claims.paid', $claim) }}">@csrf<button class="btn-primary" type="submit">Mark paid</button></form>
            @endif
            <a class="btn-secondary" href="{{ route('claims.index') }}">All claims</a>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <section class="metric-card">
            <span>Amount claimed</span>
            <strong>E{{ number_format((float) $claim->amount, 2) }}</strong>
            <p class="metric-foot">{{ $claim->status }}</p>
        </section>
        <section class="metric-card">
            <span>Decision</span>
            <strong>{{ $claim->status }}</strong>
            <p class="metric-foot">{{ $claim->decider?->name ?? 'Not decided yet' }}{{ $claim->decided_at ? ' · '.$claim->decided_at->format('d M Y') : '' }}</p>
        </section>
        <section class="metric-card">
            <span>Paid</span>
            <strong>{{ $claim->paid_at?->format('d M Y') ?? '—' }}</strong>
            <p class="metric-foot">{{ $claim->paid_at ? 'Reimbursed' : 'Not paid yet' }}</p>
        </section>
    </div>

    <section class="panel mt-6">
        <h2 class="section-title">Details</h2>
        <p class="mt-3 whitespace-pre-line text-sm">{{ $claim->description ?: 'No further details given.' }}</p>
        @if($claim->decision_note)
            <p class="mt-4 text-sm text-neutral-600"><strong>Decision note:</strong> {{ $claim->decision_note }}</p>
        @endif
    </section>
@endsection
