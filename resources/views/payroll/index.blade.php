@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Payroll</h1>
            <p class="page-subtitle">Monthly payroll with ENPF and Eswatini PAYE calculated per employee.</p>
        </div>
        <div class="flex flex-wrap items-end gap-2">
            @if(auth()->user()->canManagePayroll() && ! auth()->user()->isReadOnly())
                <a class="btn-secondary" href="{{ route('payroll.deductibles') }}">Deduction rules</a>
                <a class="btn-primary" href="{{ route('payroll.create') }}">New Payroll Run</a>
            @endif
        </div>
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Reference</th>
                    <th>Month</th>
                    <th>People</th>
                    <th class="text-right">Gross</th>
                    <th class="text-right">PAYE</th>
                    <th class="text-right">Net</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($runs as $run)
                    <tr>
                        <td><a class="link" href="{{ route('payroll.show', $run) }}">{{ $run->reference }}</a></td>
                        <td>{{ $run->monthLabel() }}
                            @if($run->awaitsApproval())
                                <span class="mt-1 block text-xs font-semibold text-amber-700">Awaiting MD approval</span>
                            @endif
                        </td>
                        <td>{{ $run->lines_count }}</td>
                        <td class="text-right">E{{ number_format((float) $run->gross_total, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $run->paye_total, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $run->net_total, 2) }}</td>
                        <td>{{ $run->status }}</td>
                        <td class="text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <a class="link" href="{{ route('finance-records.pdf', ['kind' => 'payroll', 'record' => $run->id]) }}">PDF</a>
                                <a class="link" href="{{ route('payroll.print', $run) }}" target="_blank" rel="noopener">Print</a>
                                @if(auth()->user()->canManagePayroll() && ! auth()->user()->isReadOnly())
                                    <form method="POST" action="{{ route('finance-records.forward', ['kind' => 'payroll', 'record' => $run->id]) }}">
                                        @csrf
                                        <button class="btn-secondary" type="submit">Forward to Managing Director</button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><p class="empty">No payroll runs yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $runs->links() }}</div>
    </section>
@endsection
