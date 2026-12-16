@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Audit Log</h1>
            <p class="page-subtitle">Every recorded action, who did it, and when. Read-only — entries can never be edited or removed.</p>
        </div>
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-5" method="GET">
        <label class="md:col-span-2">
            <span class="label">Search</span>
            <input class="input" name="search" value="{{ request('search') }}" placeholder="Description, event or record">
        </label>
        <label>
            <span class="label">Event</span>
            <select class="input" name="event">
                <option value="">All events</option>
                @foreach($events as $event)
                    <option value="{{ $event }}" @selected(request('event') === $event)>{{ $event }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="label">Person</span>
            <select class="input" name="user_id">
                <option value="">Anyone</option>
                @foreach($people as $person)
                    <option value="{{ $person->id }}" @selected((int) request('user_id') === $person->id)>{{ $person->name }}</option>
                @endforeach
            </select>
        </label>
        <div class="grid grid-cols-2 gap-2">
            <label><span class="label">From</span><input class="input" type="date" name="from" value="{{ request('from') }}"></label>
            <label><span class="label">To</span><input class="input" type="date" name="to" value="{{ request('to') }}"></label>
        </div>
        <label class="md:col-span-2">
            <span class="label">Browser ID</span>
            <input class="input" name="browser_id" value="{{ request('browser_id') }}" placeholder="Paste a Browser ID">
        </label>
        <div class="md:col-span-3 flex items-end justify-end gap-2">
            <a class="btn-secondary" href="{{ route('audit.index') }}">Reset</a>
            <button class="btn-primary" type="submit">Apply filters</button>
        </div>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Recorded actions</h2>
            <span>{{ $logs->total() }} entr{{ $logs->total() === 1 ? 'y' : 'ies' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>When</th><th>Person</th><th>Event</th><th>Description</th><th>Record</th><th>Browser ID</th><th>IP address</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    <tr>
                        <td class="whitespace-nowrap text-sm">{{ $log->created_at?->format('d M Y H:i') }}</td>
                        <td class="text-sm">
                            {{ $log->user?->name ?? 'System' }}
                            <span class="block text-xs text-neutral-500">{{ \App\Models\User::ROLES[$log->user?->role] ?? '—' }}</span>
                        </td>
                        <td><span class="inline-flex rounded-full bg-neutral-100 px-2 py-0.5 text-xs font-semibold">{{ $log->event }}</span></td>
                        <td class="text-sm">{{ $log->description ?: '—' }}</td>
                        <td class="text-xs text-neutral-500">
                            @if($log->auditable_type)
                                {{ class_basename($log->auditable_type) }} #{{ $log->auditable_id }}
                            @else
                                —
                            @endif
                        </td>
                        <td class="whitespace-nowrap text-xs">
                            @if($log->browser_id)
                                <a class="link font-mono" title="Filter audit entries by this browser" href="{{ route('audit.index', array_merge(request()->only('event', 'user_id', 'from', 'to', 'search'), ['browser_id' => $log->browser_id])) }}">{{ $log->browser_id }}</a>
                            @else
                                <span class="text-neutral-500">Not recorded</span>
                            @endif
                        </td>
                        <td class="text-xs text-neutral-500">{{ $log->ip_address ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><p class="empty">No audit entries match these filters.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $logs->links() }}</div>
    </section>
@endsection
