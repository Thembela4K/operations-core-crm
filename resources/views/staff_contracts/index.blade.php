@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Staff Contracts</h1>
            <p class="page-subtitle">When each person started, when the contract runs out, and what the job covers.</p>
        </div>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <section class="metric-card">
            <span>Contracts on file</span>
            <strong>{{ $contracts->count() }}</strong>
            <p class="metric-foot">{{ $staff->count() }} active staff</p>
        </section>
        <section class="metric-card">
            <span>Expiring within 60 days</span>
            <strong>{{ $contracts->filter(fn ($c) => $c->statusLabel() === 'Expiring soon')->count() }}</strong>
            <p class="metric-foot">Needs a renewal decision</p>
        </section>
        <section class="metric-card">
            <span>Staff without a contract</span>
            <strong>{{ $withoutContract->count() }}</strong>
            <p class="metric-foot">Not yet recorded</p>
        </section>
    </div>

    @php
        $renewals = $contracts->filter(fn ($c) => $c->isWithinRenewalWindow() || $c->hasExpired())->sortBy(fn ($c) => $c->daysRemaining());
    @endphp

    @if($renewals->isNotEmpty())
        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Renewals due</h2>
                <span>60-day window and already expired</span>
            </div>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach($renewals as $contract)
                    <li class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 pb-2">
                        <span class="min-w-0">
                            <strong class="block truncate">{{ $contract->user?->name }}</strong>
                            <small class="text-xs text-neutral-500">Ends {{ $contract->ends_on?->format('d M Y') }}</small>
                        </span>
                        <span class="flex shrink-0 items-center gap-3">
                            <span class="text-xs font-semibold {{ $contract->hasExpired() ? 'text-rose-700' : 'text-amber-700' }}">
                                {{ $contract->hasExpired() ? abs($contract->daysRemaining()).' days ago' : $contract->daysRemaining().' days left' }}
                            </span>
                            <form method="POST" action="{{ route('staff-contracts.renew', $contract) }}"
                                  onsubmit="return confirm('Renew {{ $contract->user?->name }}'s contract?')">
                                @csrf
                                <button class="btn-secondary" type="submit">Renew</button>
                            </form>
                        </span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Contracts</h2>
            <span>{{ $contracts->count() }} record{{ $contracts->count() === 1 ? '' : 's' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Staff</th><th>Category</th><th>Started</th><th>Runs out</th><th>Timeline</th><th>Status</th>
                    <th>Job description</th><th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($contracts as $contract)
                    <tr>
                        <td>
                            <strong>{{ $contract->user?->name }}</strong>
                            <span class="block text-xs text-neutral-500">{{ $contract->user?->department?->name ?? 'No department' }}</span>
                        </td>
                        <td>
                            <span class="inline-flex rounded-full bg-neutral-100 px-2 py-0.5 text-xs font-semibold text-neutral-700">{{ $contract->category }}</span>
                            <span class="mt-1 block text-xs text-neutral-500">{{ $contract->defaultMonths() ? $contract->defaultMonths().' months' : 'Project based' }}</span>
                        </td>
                        <td>{{ $contract->started_on?->format('d M Y') }}</td>
                        <td>{{ $contract->ends_on?->format('d M Y') ?? 'Open ended' }}</td>
                        <td class="min-w-56">
                            @if($contract->isOpenEnded())
                                <div class="contract-timeline contract-timeline--open"><span class="contract-timeline__fill" style="width: 100%"></span></div>
                                <span class="mt-1 block text-xs text-neutral-500">No end date</span>
                            @else
                                <div class="contract-timeline contract-timeline--{{ $contract->timelineTone() }}">
                                    <span class="contract-timeline__fill" style="width: {{ $contract->progressPercent() }}%"></span>
                                    <span class="contract-timeline__marker" style="left: {{ $contract->progressPercent() }}%" title="{{ $contract->progressPercent() }}% elapsed"></span>
                                </div>
                                <span class="mt-1 flex justify-between text-xs text-neutral-500">
                                    <span>{{ $contract->progressPercent() }}% elapsed</span>
                                    <span>{{ $contract->isWithinRenewalWindow() ? '60-day window' : '' }}</span>
                                </span>
                            @endif
                        </td>
                        <td>
                            @php
                                $label = $contract->statusLabel();
                                $tone = match ($label) {
                                    'Expired' => 'bg-rose-100 text-rose-800',
                                    'Expiring soon' => 'bg-amber-100 text-amber-800',
                                    'Open ended' => 'bg-neutral-100 text-neutral-700',
                                    default => 'bg-emerald-100 text-emerald-800',
                                };
                            @endphp
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ $label }}</span>
                            @if(! $contract->isOpenEnded())
                                <span class="block text-xs text-neutral-500">{{ $contract->daysRemaining() }} days</span>
                            @endif
                        </td>
                        <td class="max-w-md">
                            <details>
                                <summary class="cursor-pointer text-sm text-neutral-600">{{ Str::limit($contract->job_description ?: 'No description', 60) }}</summary>
                                <p class="mt-2 whitespace-pre-line text-sm">{{ $contract->job_description ?: 'No description recorded.' }}</p>
                            </details>
                        </td>
                        <td class="text-right">
                            <div class="flex justify-end gap-3">
                                <form method="POST" action="{{ route('staff-contracts.renew', $contract) }}"
                                      onsubmit="return confirm('Renew this contract for another {{ $contract->defaultMonths() ?? 'project' }} term?')">
                                    @csrf
                                    <button class="link" type="submit">Renew</button>
                                </form>
                                <form method="POST" action="{{ route('staff-contracts.destroy', $contract) }}" onsubmit="return confirm('Remove this contract record?')">
                                    @csrf @method('DELETE')
                                    <button class="link text-rose-700" type="submit">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><p class="empty">No contracts recorded yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Record a contract</h2>
        <form class="mt-4 grid gap-3 md:grid-cols-2" method="POST" action="{{ route('staff-contracts.store') }}">
            @csrf
            <label>
                <span class="label">Staff member</span>
                <select class="input" name="user_id" required>
                    @foreach($staff as $person)
                        <option value="{{ $person->id }}">{{ $person->name }} — {{ \App\Models\User::ROLES[$person->role] ?? $person->role }}</option>
                    @endforeach
                </select>
            </label>
            <label>
                <span class="label">Category</span>
                <select class="input" name="category" required>
                    @foreach(\App\Models\StaffContract::CATEGORIES as $category => $months)
                        <option value="{{ $category }}" @selected(old('category') === $category)>
                            {{ $category }}{{ $months ? ' — '.$months.' months' : ' — project based' }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label><span class="label">Started on</span><input class="input" type="date" name="started_on" value="{{ old('started_on') }}" required></label>
            <label><span class="label">Runs out (blank uses the category term)</span><input class="input" type="date" name="ends_on" value="{{ old('ends_on') }}"></label>
            <label><span class="label">Reference / note</span><input class="input" name="notes" value="{{ old('notes') }}" placeholder="e.g. renewal 2027"></label>
            <label class="md:col-span-2">
                <span class="label">Job description</span>
                <textarea class="input min-h-24" name="job_description" placeholder="Responsibilities, reporting line, scope">{{ old('job_description') }}</textarea>
            </label>
            <div class="md:col-span-2 flex justify-end">
                <button class="btn-primary" type="submit">Save Contract</button>
            </div>
        </form>
    </section>

    @if($withoutContract->isNotEmpty())
        <section class="panel mt-6">
            <h2 class="section-title">Staff without a contract</h2>
            <ul class="mt-3 flex flex-wrap gap-2 text-sm">
                @foreach($withoutContract as $person)
                    <li class="rounded-full border border-neutral-200 px-3 py-1">{{ $person->name }}</li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
