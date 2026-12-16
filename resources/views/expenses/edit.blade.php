@extends('layouts.app')

@section('content')
    <h1 class="page-title">{{ $financiallyLocked ? 'Expense & Receipts' : 'Edit Expense' }}</h1>
    @if($financiallyLocked)
        <section class="panel mt-6">
            <h2 class="section-title">{{ $expense->expense_number }} — {{ $expense->payee }}</h2>
            <p class="mt-2">{{ $expense->status }} · E{{ number_format((float) $expense->total_amount, 2) }}</p>
            <p class="page-subtitle mt-2">This expense is locked to preserve the financial record. Existing receipts are listed below.</p>
            <a class="link mt-3 inline-block" href="{{ route('expenses.index') }}">Back to expenses</a>
        </section>
    @else
    <form class="panel mt-6" method="POST" action="{{ route('expenses.update', $expense) }}">
        @csrf
        @method('PUT')
        @include('expenses.form')
        <div class="mt-6 flex justify-end gap-3">
            <a class="btn-secondary" href="{{ route('expenses.index') }}">Cancel</a>
            <button class="btn-primary" type="submit">Save Expense</button>
        </div>
    </form>
    @endif

    <section class="panel mt-6">
        <h2 class="section-title">Receipt Documents</h2>
        @if(auth()->user()->isManagingDirector() || auth()->user()->canManageFinance())
        <form class="mt-4 grid gap-3 md:grid-cols-[1fr_auto]" method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="module" value="expense">
            <input type="hidden" name="record_id" value="{{ $expense->id }}">
            <input type="hidden" name="category" value="{{ \App\Models\Document::CATEGORY_EXPENSE_RECEIPT }}">
            <input class="input" type="file" name="document" required>
            <button class="btn-secondary" type="submit">Upload Receipt</button>
        </form>
        @endif
        @if(auth()->user()->canViewReports() || auth()->user()->canManageFinance())
        <div class="mt-4">
            @include('documents.preview-card', ['documents' => $expense->documents->where('category', '!=', \App\Models\Document::CATEGORY_FINANCE_RECORD)])
        </div>
        @endif
    </section>
@endsection
