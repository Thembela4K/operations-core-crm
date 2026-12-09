@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $approver ? 'Payslips' : 'My Payslips' }}</h1>
            <p class="page-subtitle">
                {{ $approver ? 'Requests from staff, and the approved slips you can print.' : 'Request a payslip for a finalised payroll month. The business reviews it before it can be printed.' }}
            </p>
        </div>
    </div>

    @if($approver)
        @php
            $pendingByRun = $requests->where('status', 'Requested')->groupBy('payroll_run_id');
        @endphp
        @foreach($pendingByRun as $runId => $group)
            <form method="POST" action="{{ route('payslips.approve-all') }}" class="panel mt-6 flex flex-wrap items-center justify-between gap-3 p-4">
                @csrf
                <input type="hidden" name="payroll_run_id" value="{{ $runId }}">
                <span class="text-sm">
                    <strong>{{ $group->first()->run?->monthLabel() }}</strong> —
                    {{ $group->count() }} payslip{{ $group->count() === 1 ? '' : 's' }} awaiting approval
                </span>
                <button class="btn-primary" type="submit">Approve all for this run</button>
            </form>
        @endforeach
    @endif

    <section class="panel mt-6 overflow-x-auto">
        <div class="panel-heading">
            <h2 class="section-title">{{ $approver ? 'Payslip approvals' : 'Requests and slips' }}</h2>
            <span>{{ $requests->count() }}</span>
        </div>
        <table class="data-table mt-4">
            <thead>
                <tr>
                    @if($approver)<th>Employee</th>@endif
                    <th>Payroll month</th><th>Requested</th><th>Status</th><th>Note</th><th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $payslip)
                    <tr>
                        @if($approver)
                            <td><strong>{{ $payslip->user?->name }}</strong><span class="block text-xs text-neutral-500">{{ $payslip->user?->department?->name ?? 'No department' }}</span></td>
                        @endif
                        <td>{{ $payslip->run?->monthLabel() }}</td>
                        <td>{{ $payslip->requested_at?->format('d M Y') ?? '—' }}</td>
                        <td>
                            @php
                                $tone = match ($payslip->status) {
                                    'Approved' => 'bg-emerald-100 text-emerald-800',
                                    'Rejected' => 'bg-rose-100 text-rose-800',
                                    default => 'bg-amber-100 text-amber-800',
                                };
                            @endphp
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $tone }}">{{ $payslip->status }}</span>
                            @if($payslip->decider)
                                <span class="block text-xs text-neutral-500">by {{ $payslip->decider->name }}</span>
                            @endif
                        </td>
                        <td class="text-sm">{{ $payslip->decision_note ?: ($payslip->employee_note ?: '—') }}</td>
                        <td class="text-right">
                            <div class="flex flex-wrap justify-end gap-3">
                                @if($approver && $payslip->status === 'Requested')
                                    <form method="POST" action="{{ route('payslips.approve', $payslip) }}">@csrf<button class="link" type="submit">Approve</button></form>
                                    <form method="POST" action="{{ route('payslips.reject', $payslip) }}">@csrf<button class="link text-rose-700" type="submit">Decline</button></form>
                                @endif
                                @if($payslip->isApproved())
                                    <a class="link" href="{{ route('payslips.print', $payslip) }}" target="_blank" rel="noopener">Print</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $approver ? 6 : 5 }}"><p class="empty">No payslip requests yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    @unless($approver)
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
