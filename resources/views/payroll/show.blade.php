@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $run->reference }} — {{ $run->monthLabel() }}</h1>
            <p class="page-subtitle">
                {{ $run->lines->count() }} people | {{ $run->status }}
                @if($run->approver) | approved by {{ $run->approver->name }} on {{ $run->approved_at?->format('d M Y') }} @endif
                @if($run->preparer) | prepared by {{ $run->preparer->name }} @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn-secondary" href="{{ route('payroll.print', $run) }}" target="_blank" rel="noopener">Print Payroll</a>
            <a class="btn-secondary" href="{{ route('finance-records.pdf', ['kind' => 'payroll', 'record' => $run->id]) }}">Download PDF</a>
            @if(auth()->user()->canManagePayroll() && ! auth()->user()->isReadOnly())
                <form method="POST" action="{{ route('finance-records.forward', ['kind' => 'payroll', 'record' => $run->id]) }}">
                    @csrf
                    <button class="btn-secondary" type="submit">Forward to Managing Director</button>
                </form>
            @endif
            @if($run->isDraft() && ! auth()->user()->isReadOnly())
                <a class="btn-secondary" href="{{ route('payroll.edit', $run) }}">Edit</a>
                <form method="POST" action="{{ route('payroll.finalise', $run) }}">
                    @csrf
                    <button class="btn-primary" type="submit">Submit for approval</button>
                </form>
            @endif
            @if($run->awaitsApproval() && auth()->user()->isManagingDirector())
                <form method="POST" action="{{ route('payroll.approve', $run) }}"
                      onsubmit="return confirm('Approve this payroll and issue the payslips?')">
                    @csrf
                    <button class="btn-primary" type="submit">Approve payroll</button>
                </form>
            @endif
            <a class="btn-secondary" href="{{ route('payroll.index') }}">All runs</a>
        </div>
    </div>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Employee</th>
                    <th>Position</th>
                    <th class="text-right">Gross</th>
                    <th class="text-right">Employee ENPF</th>
                    <th class="text-right">Employer ENPF</th>
                    <th class="text-right">Taxable</th>
                    <th class="text-right">PAYE</th>
                    <th class="text-right">Other</th>
                    <th class="text-right">Net</th>
                </tr>
            </thead>
            <tbody>
                @foreach($run->lines as $line)
                    <tr>
                        <td>{{ $line->position }}</td>
                        <td>
                            {{ $line->employee_name }}
                            @if($line->is_external)
                                <span class="ml-1 rounded bg-neutral-100 px-1.5 py-0.5 text-xs text-neutral-600">External</span>
                            @endif
                        </td>
                        <td>{{ $line->job_title ?: '—' }}</td>
                        <td class="text-right">E{{ number_format((float) $line->gross, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $line->enpf, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $line->employer_enpf, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $line->taxable, 2) }}</td>
                        <td class="text-right">E{{ number_format((float) $line->paye, 2) }}</td>
                        <td class="text-right">
                            E{{ number_format((float) $line->other_deductions, 2) }}
                            @foreach($line->automatic_deductions ?? [] as $deduction)
                                <span class="block text-xs text-neutral-600">{{ $deduction['name'] }}: E{{ number_format($deduction['amount'], 2) }}</span>
                            @endforeach
                            @if((float) $line->manual_deductions > 0)
                                <span class="block text-xs text-neutral-600">One-off: E{{ number_format((float) $line->manual_deductions, 2) }}</span>
                            @endif
                        </td>
                        <td class="text-right"><strong>E{{ number_format((float) $line->net, 2) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="font-semibold">
                    <td colspan="3">Totals</td>
                    <td class="text-right">E{{ number_format((float) $run->gross_total, 2) }}</td>
                    <td class="text-right">E{{ number_format((float) $run->enpf_total, 2) }}</td>
                    <td class="text-right">E{{ number_format((float) $run->employer_enpf_total, 2) }}</td>
                    <td></td>
                    <td class="text-right">E{{ number_format((float) $run->paye_total, 2) }}</td>
                    <td class="text-right">E{{ number_format((float) $run->deductions_total, 2) }}</td>
                    <td class="text-right">E{{ number_format((float) $run->net_total, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>

    @if($run->status === \App\Models\PayrollRun::STATUS_FINALISED)
        <section id="payroll-obligations" class="panel mt-6 space-y-4">
            <h2 class="section-title">Payroll obligations</h2>
            <p class="text-sm text-neutral-600">Enter confirmed due dates and record completed settlements with a payment reference. ENPF includes employee and employer contributions.</p>
            @foreach($run->obligationAmounts() as $kind => $amount)
                @continue($amount <= 0)
                @php($obligation = $run->obligations->firstWhere('kind', $kind))
                <div class="rounded border p-3">
                    <h3 class="font-semibold">{{ \App\Models\PayrollObligation::LABELS[$kind] }} · E{{ number_format($amount, 2) }}</h3>
                    <p class="text-sm">Due {{ $obligation?->due_on?->format('d M Y') ?? 'date pending' }}. {{ $obligation?->settled_on ? 'Settled '.$obligation->settled_on->format('d M Y').' · '.$obligation->settlement_reference : 'Outstanding' }}</p>
                    @if(auth()->user()->role === \App\Models\User::ROLE_DIRECTOR)
                        <form class="mt-2 grid gap-2 md:grid-cols-4 md:items-end" method="POST" action="{{ route('payroll.obligations.update', [$run, $kind]) }}">
                            @csrf
                            @method('PUT')
                            <label><span class="label">Due date</span><input class="input" type="date" name="due_on" value="{{ $obligation?->due_on?->toDateString() }}"></label>
                            <label><span class="label">Settlement date</span><input class="input" type="date" name="settled_on" max="{{ today()->toDateString() }}" value="{{ $obligation?->settled_on?->toDateString() }}"></label>
                            <label><span class="label">Settlement reference</span><input class="input" name="settlement_reference" maxlength="120" value="{{ $obligation?->settlement_reference }}"></label>
                            <button class="btn-secondary" type="submit">Save {{ \App\Models\PayrollObligation::LABELS[$kind] }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    @if($run->notes)
        <section class="panel mt-6">
            <h2 class="section-title">Notes</h2>
            <p class="mt-2 text-sm whitespace-pre-line">{{ $run->notes }}</p>
        </section>
    @endif

    <p class="mt-4 text-xs text-neutral-500">
        Figures shown were saved for this payroll month. The employer ENPF share does not reduce take-home pay.
    </p>
@endsection
