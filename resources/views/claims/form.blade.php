@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">New claim</h1>
            <p class="page-subtitle">Claim back money you spent on company work.</p>
        </div>
        <a class="btn-secondary" href="{{ route('claims.index') }}">Back to claims</a>
    </div>

    <form class="panel mt-6 grid gap-3 md:grid-cols-2" method="POST" action="{{ route('claims.store') }}">
        @csrf
        <label class="md:col-span-2">
            <span class="label">What was it for</span>
            <input class="input" name="title" value="{{ old('title') }}" required maxlength="200" placeholder="e.g. Fuel to Manzini site">
        </label>
        <label>
            <span class="label">Category</span>
            <select class="input" name="category" required>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label>
            <span class="label">Amount claimed (E)</span>
            <input class="input" type="number" step="0.01" min="0.01" name="amount" value="{{ old('amount') }}" required>
        </label>
        <label class="md:col-span-2">
            <span class="label">Details (optional)</span>
            <textarea class="input min-h-24" name="description" maxlength="2000" placeholder="Date of spend, route, receipt reference">{{ old('description') }}</textarea>
        </label>
        <div class="md:col-span-2 flex justify-end gap-2">
            <a class="btn-secondary" href="{{ route('claims.index') }}">Cancel</a>
            <button class="btn-primary" type="submit">Submit Claim</button>
        </div>
    </form>
@endsection
