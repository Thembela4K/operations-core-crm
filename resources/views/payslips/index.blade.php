@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">My Payslips</h1>
            <p class="page-subtitle">Ask for a payslip and it opens straight away. Only you can see your own slips.</p>
        </div>
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">Your payslips</h2>
            <span>{{ $requests->count() }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    <th>Payroll month</th><th>Requested</th><th>Issued</th><th>Note</th><th class="text-right">Download</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $payslip)
                    <tr>
                        <td>{{ $payslip->run?->monthLabel() }}</td>
                        <td>{{ $payslip->requested_at?->format('d M Y') ?? '—' }}</td>
                        <td>{{ $payslip->decided_at?->format('d M Y') ?? '—' }}</td>
                        <td class="text-sm">{{ $payslip->employee_note ?: '—' }}</td>
                        <td class="text-right">
                            <a class="link" href="{{ route('payslips.print', $payslip) }}" target="_blank" rel="noopener">Download PDF</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><p class="empty">No payslips yet. Ask for one below.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @unless(auth()->user()->isReadOnly())
    <section class="panel mt-6">
        <h2 class="section-title">Request a payslip</h2>
            @if($available->isEmpty())
                <p class="analytics-note">No finalised payroll months are available to request.</p>
            @else
                <form class="mt-4 grid gap-3 md:grid-cols-3" method="POST" action="{{ route('payslips.store') }}">
                    @csrf
                    <label>
                        <span class="label">Payroll month</span>
                        <select class="input" name="payroll_run_id" required>
                            @foreach($available as $run)
                                <option value="{{ $run->id }}">{{ $run->monthLabel() }} — {{ $run->reference }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="md:col-span-2"><span class="label">Reason (optional)</span><input class="input" name="employee_note" placeholder="e.g. bank loan application"></label>
                <div class="md:col-span-3 flex justify-end"><button class="btn-primary" type="submit">Request Payslip</button></div>
            </form>
        @endif
    </section>
    @endunless
@endsection
