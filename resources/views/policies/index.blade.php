@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Policies</h1>
            <p class="page-subtitle">Company policies. Everyone reads and acknowledges; Human Resources and Management maintain the library.</p>
        </div>
        @if($canManage)
            <a class="btn-primary" href="{{ route('policies.create') }}">New Policy</a>
        @endif
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Policy library</h2>
            <span>{{ $policies->count() }} polic{{ $policies->count() === 1 ? 'y' : 'ies' }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr><th>Policy</th><th>Category</th><th>Status</th><th>Acknowledged</th><th class="text-right">Open</th></tr>
            </thead>
            <tbody>
                @forelse($policies as $policy)
                    <tr>
                        <td>
                            <a class="link" href="{{ route('policies.show', $policy) }}">{{ $policy->title }}</a>
                            <span class="block text-xs text-neutral-500">{{ $policy->reference ?: 'No reference' }} · updated {{ $policy->updated_at?->format('d M Y') }}</span>
                        </td>
                        <td>{{ $policy->category }}</td>
                        <td>
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $policy->isPublished() ? 'bg-emerald-100 text-emerald-800' : 'bg-neutral-100 text-neutral-700' }}">
                                {{ $policy->status }}
                            </span>
                        </td>
                        <td class="text-sm">
                            {{ $policy->acknowledgements->count() }} staff
                            @if($policy->acknowledgedBy(auth()->user()))
                                <span class="block text-xs text-emerald-700">You have acknowledged</span>
                            @elseif($policy->isPublished())
                                <span class="block text-xs text-amber-700">Awaiting your acknowledgement</span>
                            @endif
                        </td>
                        <td class="text-right"><a class="link" href="{{ route('policies.show', $policy) }}">Open</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><p class="empty">No policies published yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
@endsection
