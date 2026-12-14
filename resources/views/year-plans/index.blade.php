@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Year Plan {{ $year }}</h1>
            <p class="page-subtitle">{{ $canViewAll ? 'Yearly objectives, subscriptions, tenders and licences.' : 'Your contributions to the year plan. Management reads the whole plan.' }}</p>
        </div>
        <form method="GET" class="flex items-end gap-2">
            <label><span class="label">Year</span><input class="input w-32" type="number" name="year" value="{{ $year }}"></label>
            <button class="btn-secondary" type="submit">View</button>
        </form>
    </div>

    @php
        $groups = collect($categories)->mapWithKeys(fn ($c) => [$c => $plans->where('category', $c)]);
    @endphp

    @foreach($groups as $category => $rows)
        <section class="panel mt-6 overflow-x-auto">
            <div class="panel-heading">
                <h2 class="section-title">{{ $category }}</h2>
                <span>{{ $rows->count() }} item{{ $rows->count() === 1 ? '' : 's' }}</span>
            </div>
            <table class="data-table mt-3">
                <thead><tr><th>Title</th><th>Owner</th><th>Target</th><th>Status</th><th class="w-20"></th></tr></thead>
                <tbody>
                    @forelse($rows as $plan)
                        <tr>
                            <td>{{ $plan->title }}</td>
                            <td>{{ $plan->owner ?: '—' }}</td>
                            <td>{{ $plan->target_date?->format('d M Y') ?? '—' }}</td>
                            <td>{{ $plan->status }}</td>
                            <td class="text-right">
                                @if($canEdit)
                                <form method="POST" action="{{ route('year-plans.destroy', $plan) }}" onsubmit="return confirm('Remove this item?')">
                                    @csrf @method('DELETE')
                                    <button class="link" type="submit">Remove</button>
                                </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><p class="empty">Nothing planned in this category.</p></td></tr>
                    @endforelse
                </tbody>
            </table>

            @if($canEdit)
            <form class="mt-3 border-t border-neutral-200 pt-3" method="POST" action="{{ route('year-plans.store') }}">
                @csrf
                <input type="hidden" name="year" value="{{ $year }}">
                <input type="hidden" name="category" value="{{ $category }}">
                <div class="grid gap-2 md:grid-cols-5">
                    <input class="input" name="title" placeholder="Title" required>
                    <input class="input" name="owner" placeholder="Owner">
                    <input class="input" type="date" name="target_date">
                    <select class="input" name="status">
                        @foreach($statuses as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach
                    </select>
                    <button class="btn-secondary" type="submit">Add</button>
                </div>
            </form>
            @endif
        </section>
    @endforeach
@endsection
