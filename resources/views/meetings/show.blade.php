@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $meeting->title }}</h1>
            <p class="page-subtitle">
                {{ $meeting->starts_at?->format('l d M Y, H:i') }}
                @if($meeting->ends_at) – {{ $meeting->ends_at->format('H:i') }} @endif
                | {{ $meeting->type }}
                | called by {{ $meeting->creator?->name ?? 'unknown' }}
            </p>
        </div>
        <div class="flex gap-2">
            @if($canEdit)
                <a class="btn-secondary" href="{{ route('meetings.edit', $meeting) }}">Edit</a>
                <form method="POST" action="{{ route('meetings.destroy', $meeting) }}" onsubmit="return confirm('Cancel this meeting?')">
                    @csrf
                    @method('DELETE')
                    <button class="btn-secondary" type="submit">Cancel meeting</button>
                </form>
            @endif
            <a class="btn-secondary" href="{{ route('meetings.index') }}">All meetings</a>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[2fr_1fr]">
        <section class="panel">
            <h2 class="section-title">Agenda</h2>
            <p class="mt-3 text-sm whitespace-pre-line">{{ $meeting->agenda ?: 'No agenda recorded.' }}</p>
            @if($meeting->notes)
                <h2 class="section-title mt-6">Notes</h2>
                <p class="mt-3 text-sm whitespace-pre-line">{{ $meeting->notes }}</p>
            @endif
        </section>

        <section class="panel">
            <h2 class="section-title">Where</h2>
            @if($meeting->isVirtual())
                <p class="mt-3 text-sm">
                    Online meeting<br>
                    @if($meeting->meeting_link)
                        <a class="link break-all" href="{{ $meeting->meeting_link }}" target="_blank" rel="noopener">{{ $meeting->meeting_link }}</a>
                    @else
                        No link recorded.
                    @endif
                </p>
            @else
                <p class="mt-3 text-sm">Physical meeting<br>{{ $meeting->location ?: 'Location not recorded.' }}</p>
            @endif

            @if($meeting->stakeholders)
                <h2 class="section-title mt-6">Stakeholders</h2>
                <p class="mt-3 text-sm whitespace-pre-line">{{ $meeting->stakeholders }}</p>
            @endif

            <h2 class="section-title mt-6">Employees attending</h2>
            <ul class="mt-3 space-y-1 text-sm">
                @forelse($meeting->attendees as $person)
                    <li>{{ $person->name }}@if($person->department) <span class="text-neutral-500">— {{ $person->department->name }}</span>@endif</li>
                @empty
                    <li class="text-neutral-500">Nobody tagged yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
