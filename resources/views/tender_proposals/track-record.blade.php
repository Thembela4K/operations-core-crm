@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Tender Track Record</h1>
            <p class="page-subtitle">Every submitted tender — won, lost, or still awaiting a decision.</p>
        </div>
        <a class="btn-secondary" href="{{ route('tender-proposals.index') }}">Tender proposals</a>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <section class="metric-card">
            <span>Submitted</span>
            <strong>{{ $totals['submitted'] }}</strong>
            <p class="metric-foot">Total in the record</p>
        </section>
        <section class="metric-card">
            <span>Won</span>
            <strong class="text-emerald-700">{{ $totals['won'] }}</strong>
            <p class="metric-foot">Value E{{ number_format($totals['won_value'], 2) }}</p>
        </section>
        <section class="metric-card">
            <span>Lost</span>
            <strong class="text-rose-700">{{ $totals['lost'] }}</strong>
            <p class="metric-foot">Not awarded</p>
        </section>
        <section class="metric-card">
            <span>Awaiting decision</span>
            <strong>{{ $totals['pending'] }}</strong>
            <p class="metric-foot">Outcome not recorded</p>
        </section>
        <section class="metric-card">
            <span>Win rate</span>
            <strong>{{ $totals['win_rate'] === null ? '—' : $totals['win_rate'].'%' }}</strong>
            <p class="metric-foot">Of decided tenders</p>
        </section>
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-4" method="GET">
        <label class="md:col-span-2">
            <span class="label">Search</span>
            <input class="input" name="search" value="{{ request('search') }}" placeholder="Reference or title">
        </label>
        <label>
            <span class="label">Outcome</span>
            <select class="input" name="outcome">
                <option value="">All submitted</option>
                <option value="Won" @selected($outcome === 'Won')>Won</option>
                <option value="Lost" @selected($outcome === 'Lost')>Lost</option>
                <option value="Pending" @selected($outcome === 'Pending')>Awaiting decision</option>
            </select>
        </label>
        <div class="flex items-end gap-2">
            <a class="btn-secondary" href="{{ route('tender-proposals.track-record') }}">Reset</a>
            <button class="btn-primary" type="submit">Apply</button>
        </div>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Submitted tenders</h2>
            <span>{{ $tenders->count() }} tender{{ $tenders->count() === 1 ? '' : 's' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Reference</th><th>Tender</th><th>Closing</th><th class="text-right">Budget</th>
                    <th>Status</th><th>Outcome</th><th>Decided</th><th class="text-right">Record outcome</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tenders as $tender)
                    <tr>
                        <td><a class="link" href="{{ route('tender-proposals.show', $tender) }}">{{ $tender->tender_reference }}</a></td>
                        <td>{{ $tender->title }}</td>
                        <td>{{ $tender->closing_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-right tabular-nums">{{ $tender->budget ? 'E'.number_format((float) $tender->budget, 2) : '—' }}</td>
                        <td>{{ $tender->status }}</td>
                        <td>
                            @if($tender->outcome === 'Won')
                                <span class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Won</span>
                            @elseif($tender->outcome === 'Lost')
                                <span class="inline-flex rounded-full bg-rose-100 px-2 py-0.5 text-xs font-semibold text-rose-800">Lost</span>
                            @else
                                <span class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">Awaiting</span>
                            @endif
                        </td>
                        <td>{{ $tender->outcome_date?->format('d M Y') ?? '—' }}</td>
                        <td class="text-right">
                            @if(auth()->user()->canCoordinateTenders())
                                <form class="flex flex-wrap justify-end gap-2" method="POST" action="{{ route('tender-proposals.outcome', $tender) }}">
                                    @csrf
                                    <input class="input w-36" type="date" name="outcome_date" value="{{ $tender->outcome_date?->toDateString() ?? now()->toDateString() }}">
                                    <button class="btn-secondary" name="outcome" value="Won" type="submit">Won</button>
                                    <button class="btn-secondary" name="outcome" value="Lost" type="submit">Lost</button>
                                </form>
                            @else
                                <span class="text-xs text-neutral-500">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><p class="empty">No submitted tenders recorded yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
