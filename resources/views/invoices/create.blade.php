@extends('layouts.app')

@section('content')
    <h1 class="page-title">New Invoice</h1>
    <p class="page-subtitle">Create an invoice without a quotation or job card.</p>
    @unless(auth()->user()->canManageFinance())
        <p class="mt-2 text-sm text-neutral-500">Save a draft here. Front desk issues it and records payments.</p>
    @endunless
    <form class="panel mt-6" method="POST" action="{{ route('invoices.store') }}">
        @csrf
        @include('invoices.form')
        <div class="mt-6 flex justify-end gap-3">
            <a class="btn-secondary" href="{{ route('invoices.index') }}">Cancel</a>
            <button class="btn-primary" type="submit">Save Invoice</button>
        </div>
    </form>
@endsection
