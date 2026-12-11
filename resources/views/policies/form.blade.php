@extends('layouts.app')

@section('content')
    <h1 class="page-title">{{ $policy->exists ? 'Edit policy' : 'New policy' }}</h1>
    <p class="page-subtitle">Human Resources and Management maintain the policy library.</p>

    <form class="panel mt-6 grid gap-3 md:grid-cols-2" method="POST"
          action="{{ $policy->exists ? route('policies.update', $policy) : route('policies.store') }}">
        @csrf
        @if($policy->exists) @method('PUT') @endif

        <label class="md:col-span-2">
            <span class="label">Title</span>
            <input class="input" name="title" value="{{ old('title', $policy->title) }}" required maxlength="200">
        </label>
        <label>
            <span class="label">Reference</span>
            <input class="input" name="reference" value="{{ old('reference', $policy->reference) }}" maxlength="60" placeholder="e.g. HR-POL-004">
        </label>
        <label>
            <span class="label">Category</span>
            <select class="input" name="category" required>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(old('category', $policy->category) === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label class="md:col-span-2">
            <span class="label">Policy text</span>
            <textarea class="input min-h-56" name="body" required maxlength="20000">{{ old('body', $policy->body) }}</textarea>
        </label>
        <label>
            <span class="label">Status</span>
            <select class="input" name="status" required>
                @foreach(\App\Models\Policy::STATUSES as $status)
                    <option value="{{ $status }}" @selected(old('status', $policy->status) === $status)>{{ $status }}</option>
                @endforeach
            </select>
        </label>
        <div class="md:col-span-2 flex justify-end">
            <button class="btn-primary" type="submit">Save Policy</button>
        </div>
    </form>
@endsection
