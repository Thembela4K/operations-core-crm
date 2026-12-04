@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $meeting->exists ? 'Edit Meeting' : 'New Meeting' }}</h1>
            <p class="page-subtitle">Anyone can call a meeting and tag the people involved.</p>
        </div>
        <a class="btn-secondary" href="{{ route('meetings.index') }}">Back to meetings</a>
    </div>

    <form class="panel mt-6 space-y-5" method="POST"
          action="{{ $meeting->exists ? route('meetings.update', $meeting) : route('meetings.store') }}">
        @csrf
        @if($meeting->exists)
            @method('PUT')
        @endif

        <div class="grid gap-4 md:grid-cols-2">
            <label><span class="label">Meeting name</span><input class="input" name="title" value="{{ old('title', $meeting->title) }}" required></label>
            <label>
                <span class="label">Type</span>
                <select class="input" name="type" data-meeting-type>
                    @foreach(\App\Models\Meeting::TYPES as $type)
                        <option value="{{ $type }}" @selected(old('type', $meeting->type) === $type)>{{ $type }}</option>
                    @endforeach
                </select>
            </label>
            <label><span class="label">Date &amp; start</span><input class="input" type="datetime-local" name="starts_at" value="{{ old('starts_at', optional($meeting->starts_at)->format('Y-m-d\TH:i')) }}" required></label>
            <label><span class="label">Ends</span><input class="input" type="datetime-local" name="ends_at" value="{{ old('ends_at', optional($meeting->ends_at)->format('Y-m-d\TH:i')) }}"></label>
        </div>

        <div class="grid gap-4 md:grid-cols-2" data-physical-field>
            <label><span class="label">Location (physical)</span><input class="input" name="location" value="{{ old('location', $meeting->location) }}" placeholder="Boardroom, Ministry of Labour…"></label>
        </div>
        <div class="grid gap-4 md:grid-cols-2" data-virtual-field>
            <label><span class="label">Meeting link (virtual)</span><input class="input" name="meeting_link" value="{{ old('meeting_link', $meeting->meeting_link) }}" placeholder="https://teams.microsoft.com/…"></label>
        </div>

        <div>
            <label class="block"><span class="label">Agenda</span><textarea class="input min-h-24" name="agenda">{{ old('agenda', $meeting->agenda) }}</textarea></label>
        </div>

        <div>
            <label class="block">
                <span class="label">Stakeholders</span>
                <textarea class="input min-h-20" name="stakeholders" placeholder="Ministry of Labour, Datamatics, Vodacom, external consultant…">{{ old('stakeholders', $meeting->stakeholders) }}</textarea>
            </label>
            <p class="page-subtitle mt-1">Outside parties — companies, ministries, organisations, anyone not on the staff list.</p>
        </div>

        <div>
            <span class="label">Employees to notify</span>
            <p class="page-subtitle">Tag colleagues who should attend — the meeting appears on their dashboard.</p>
            <div class="mt-2 grid gap-2 md:grid-cols-3">
                @foreach($staff as $person)
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="attendees[]" value="{{ $person->id }}"
                               @checked(in_array($person->id, old('attendees', $meeting->exists ? $meeting->attendees->pluck('id')->all() : [])))>
                        {{ $person->name }}
                    </label>
                @endforeach
            </div>
        </div>

        <label class="block"><span class="label">Notes</span><textarea class="input min-h-20" name="notes">{{ old('notes', $meeting->notes) }}</textarea></label>

        <div class="flex justify-end gap-3">
            <a class="btn-secondary" href="{{ route('meetings.index') }}">Cancel</a>
            <button class="btn-primary" type="submit">{{ $meeting->exists ? 'Save Changes' : 'Schedule Meeting' }}</button>
        </div>
    </form>

    <script>
        (function () {
            var type = document.querySelector('[data-meeting-type]');
            var physical = document.querySelector('[data-physical-field]');
            var virtual = document.querySelector('[data-virtual-field]');

            function toggle() {
                var isVirtual = type.value === 'Virtual';
                virtual.style.display = isVirtual ? '' : 'none';
                physical.style.display = isVirtual ? 'none' : '';
            }

            type.addEventListener('change', toggle);
            toggle();
        })();
    </script>
@endsection
