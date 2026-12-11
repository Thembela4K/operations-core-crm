@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $policy->title }}</h1>
            <p class="page-subtitle">
                {{ $policy->category }} · {{ $policy->status }} · updated {{ $policy->updated_at?->format('d M Y') }}
                @if($policy->author) · written by {{ $policy->author->name }} @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if($canManage)
                <a class="btn-secondary" href="{{ route('policies.edit', $policy) }}">Edit</a>
                <form method="POST" action="{{ route('policies.destroy', $policy) }}" onsubmit="return confirm('Remove this policy?')">
                    @csrf @method('DELETE')
                    <button class="btn-secondary" type="submit">Delete</button>
                </form>
            @endif
            <a class="btn-secondary" href="{{ route('policies.index') }}">All policies</a>
        </div>
    </div>

    <section class="panel mt-6">
        <div class="whitespace-pre-line text-sm leading-relaxed">{{ $policy->body }}</div>
    </section>

    @if($policy->isPublished())
        <section class="panel mt-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-sm font-semibold">Acknowledged by {{ $policy->acknowledgements->count() }} staff</p>
                <p class="text-xs text-neutral-500">Recorded in your name with the date you confirmed reading it.</p>
            </div>
            @if($acknowledged)
                <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Acknowledged</span>
            @else
                <form method="POST" action="{{ route('policies.acknowledge', $policy) }}">
                    @csrf
                    <button class="btn-primary" type="submit">I have read this policy</button>
                </form>
            @endif
        </section>
    @endif
@endsection
