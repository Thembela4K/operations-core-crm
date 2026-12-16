@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Claims</h1>
            <p class="page-subtitle">Money spent out of pocket on company work — submitted by staff, approved by Business Administration and marked paid.</p>
        </div>
        @unless(auth()->user()->isReadOnly())
            <a class="btn-primary" href="{{ route('claims.create') }}">New Claim</a>
        @endunless
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-3" method="GET">
        <label class="md:col-span-2"><span class="label">Search</span><input class="input" name="search" value="{{ request('search') }}" placeholder="Claim number, title or description"></label>
        <label>
            <span class="label">Status</span>
            <select class="input" name="status">
                <option value="">All</option>
                @foreach($statuses as $status)
                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </label>
        <div class="md:col-span-3 flex justify-end"><button class="btn-secondary" type="submit">Filter</button></div>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">{{ $manager ? 'All claims' : 'My claims' }}</h2>
            <span>{{ $claims->total() }} claim{{ $claims->total() === 1 ? '' : 's' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Claim</th>@if($manager)<th>Staff</th>@endif<th>Category</th><th>Submitted</th><th class="text-right">Amount</th><th>Status</th><th class="text-right">Open</th>
                </tr>
            </thead>
            <tbody>
                @forelse($claims as $claim)
                    <tr>
                        <td>
                            <a class="link" href="{{ route('claims.show', $claim) }}">{{ $claim->claim_number }}</a>
                            <span class="block text-sm text-neutral-600">{{ $claim->title }}</span>
                        </td>
                        @if($manager)
                            <td>{{ $claim->user?->name }}<span class="block text-xs text-neutral-500">{{ $claim->user?->department?->name ?? '—' }}</span></td>
                        @endif
                        <td>{{ $claim->category }}</td>
                        <td>{{ $claim->submitted_at?->format('d M Y') ?? '—' }}</td>
                        <td class="text-right tabular-nums">E{{ number_format((float) $claim->amount, 2) }}</td>
                        <td>
                            @php
                                $tone = match ($claim->status) {
                                    'Approved', 'Paid' => 'bg-emerald-100 text-emerald-800',
                                    'Rejected' => 'bg-rose-100 text-rose-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ $claim->status }}</span>
                        </td>
                        <td class="text-right"><a class="link" href="{{ route('claims.show', $claim) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $manager ? 7 : 6 }}"><p class="empty">No claims yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $claims->links() }}</div>
    </section>
@endsection
