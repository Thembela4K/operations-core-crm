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
            @if($manager && ! auth()->user()->isReadOnly() && $claim->status === 'Submitted')
                <form method="POST" action="{{ route('claims.approve', $claim) }}">@csrf<button class="btn-primary" type="submit">Approve</button></form>
                <form method="POST" action="{{ route('claims.reject', $claim) }}">@csrf<button class="btn-secondary" type="submit">Decline</button></form>
            @endif
            @if($manager && ! auth()->user()->isReadOnly() && $claim->status === 'Approved')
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
    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Receipts and attachments</h2>
            <span>{{ $claim->documents->count() }}</span>
        </div>

        @if($claim->documents->isNotEmpty())
            <ul class="mt-4 space-y-2 text-sm">
                @foreach($claim->documents as $document)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                        @if(auth()->user()->canAccessModule('documents') && \Illuminate\Support\Facades\Storage::exists($document->path))
                            <a class="link" href="{{ route('documents.download', $document) }}">{{ $document->title ?: $document->original_name }}</a>
                        @else
                            <span>{{ $document->title ?: $document->original_name }}</span>
                        @endif
                        <span class="text-xs text-neutral-500">{{ $document->uploader?->name }} · {{ $document->created_at?->format('d M Y') }} · {{ number_format($document->size / 1024) }} KB</span>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="empty mt-3">No receipts attached yet.</p>
        @endif

        @if(auth()->user()->canAccessModule('documents'))
        <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
            @csrf
            <input type="hidden" name="module" value="claim">
            <input type="hidden" name="record_id" value="{{ $claim->id }}">
            <label class="min-w-64 flex-1"><span class="label">Receipt</span><input class="input" type="file" name="document" required></label>
            <label class="min-w-56"><span class="label">Title (optional)</span><input class="input" name="title" maxlength="255" placeholder="e.g. Fuel slip — 12 Dec"></label>
            <button class="btn-primary" type="submit">Attach Receipt</button>
        </form>
        @endif
    </section>

@endsection
