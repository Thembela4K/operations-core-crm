@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Renew contract — {{ $contract->user?->name }}</h1>
            <p class="page-subtitle">
                {{ $contract->category }} · currently runs {{ $contract->started_on?->format('d M Y') }} to {{ $contract->ends_on?->format('d M Y') ?? 'open ended' }}.
                Enter the new dates for the renewal.
            </p>
        </div>
        <a class="btn-secondary" href="{{ route('staff-contracts.index') }}">Back to contracts</a>
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-2" method="POST" action="{{ route('staff-contracts.renew', $contract) }}">
        @csrf
        <label>
            <span class="label">Category</span>
            <select class="input" name="category" required>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(old('category', $contract->category) === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="label">Reference / note</span>
            <input class="input" name="notes" value="{{ old('notes', 'Renewal of contract #'.$contract->id) }}" maxlength="255">
        </label>
        <label>
            <span class="label">New start date</span>
            <input class="input" type="date" name="started_on" value="{{ old('started_on', $suggestedStart) }}" required>
        </label>
        <label>
            <span class="label">New end date (leave blank for open ended)</span>
            <input class="input" type="date" name="ends_on" value="{{ old('ends_on') }}">
        </label>
        <label class="md:col-span-2">
            <span class="label">Job description</span>
            <textarea class="input min-h-24" name="job_description">{{ old('job_description', $contract->job_description) }}</textarea>
        </label>
        <div class="md:col-span-2 flex justify-end gap-2">
            <a class="btn-secondary" href="{{ route('staff-contracts.index') }}">Cancel</a>
            <button class="btn-primary" type="submit">Save Renewal</button>
        </div>
    </form>
@endsection
