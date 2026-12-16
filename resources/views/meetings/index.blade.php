@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Meetings</h1>
            <p class="page-subtitle">Meetings you called or were tagged in. Upcoming ones appear on your dashboard.</p>
        </div>
        @unless(auth()->user()->isReadOnly())
            <a class="btn-primary" href="{{ route('meetings.create') }}">New Meeting</a>
        @endunless
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Meeting</th>
                    <th>When</th>
                    <th>Type</th>
                    <th>Where</th>
                    <th>Stakeholders</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($meetings as $meeting)
                    <tr>
                        <td><a class="link" href="{{ route('meetings.show', $meeting) }}">{{ $meeting->title }}</a></td>
                        <td>{{ $meeting->starts_at?->format('d M Y H:i') }}</td>
                        <td>{{ $meeting->type }}</td>
                        <td>{{ $meeting->isVirtual() ? 'Online' : ($meeting->location ?: '—') }}</td>
                        <td>{{ $meeting->attendees->count() }}</td>
                        <td class="text-right"><a class="link" href="{{ route('meetings.show', $meeting) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><p class="empty">No meetings yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $meetings->links() }}</div>
    </section>
@endsection
