@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Payroll Deductibles</h1>
            <p class="page-subtitle">The rates used on every payslip: PAYE bands, the rebate, ENPF, and your own deductions.</p>
        </div>
        <a class="btn-secondary" href="{{ route('payroll.index') }}">Back to payroll</a>
    </div>

    <form class="panel mt-6" method="POST" action="{{ route('payroll.deductibles.update') }}">
        @csrf
        <h2 class="section-title">PAYE — annual bands</h2>
        <p class="page-subtitle">Each band applies to the slice of annual income up to that amount. Leave the last band open-ended.</p>
        <div class="mt-4 space-y-3">
            @foreach($bands as $i => $band)
                <div class="grid gap-3 md:grid-cols-[1fr_1fr_auto]">
                    <label><span class="label">Annual income up to</span>
                        <input class="input" type="number" step="0.01" name="bands[{{ $i }}][up_to]" value="{{ $band['up_to'] }}" placeholder="Above (open ended)">
                    </label>
                    <label><span class="label">Rate %</span>
                        <input class="input" type="number" step="0.01" name="bands[{{ $i }}][rate]" value="{{ round($band['rate'] * 100, 2) }}" required>
                    </label>
                    <div class="self-end text-xs text-neutral-500">Band {{ $i + 1 }}</div>
                </div>
            @endforeach
            <div class="grid gap-3 md:grid-cols-[1fr_1fr]">
                <label><span class="label">Add a band — up to</span><input class="input" type="number" step="0.01" name="bands[{{ count($bands) }}][up_to]" placeholder="e.g. 250000"></label>
                <label><span class="label">Rate %</span><input class="input" type="number" step="0.01" name="bands[{{ count($bands) }}][rate]" placeholder="e.g. 35"></label>
            </div>
        </div>

        <h2 class="section-title mt-8">Relief and pension</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <label><span class="label">Annual rebate (E)</span><input class="input" type="number" step="0.01" name="rebate" value="{{ $rebate }}" required></label>
            <label><span class="label">ENPF employee %</span><input class="input" type="number" step="0.01" name="enpf_rate" value="{{ round($enpfRate * 100, 2) }}" required></label>
            <label><span class="label">ENPF employer %</span><input class="input" type="number" step="0.01" name="enpf_employer_rate" value="{{ round($enpfEmployerRate * 100, 2) }}" required></label>
            <label><span class="label">ENPF earnings cap (E/month)</span><input class="input" type="number" step="0.01" name="enpf_earnings_cap" value="{{ $enpfCap }}" required></label>
        </div>

        <div class="mt-6 flex justify-end">
            <button class="btn-primary" type="submit">Save Rates</button>
        </div>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <h2 class="section-title">Other deductions</h2>
        <p class="page-subtitle">Percentage of gross or a fixed amount, for everyone, a department, or one person.</p>

        <table class="data-table mt-4">
            <thead><tr><th>Deduction</th><th>How much</th><th>Applies to</th><th>Active</th><th></th></tr></thead>
            <tbody>
                @forelse($rules as $rule)
                    <tr>
                        <td>{{ $rule->name }}</td>
                        <td>{{ $rule->basis === 'fixed' ? 'E'.number_format((float) $rule->value, 2) : $rule->value.'% of gross' }}</td>
                        <td>
                            @if($rule->applies_to === 'department'){{ $rule->department?->name ?? '—' }}
                            @elseif($rule->applies_to === 'employee'){{ $rule->user?->name ?? '—' }}
                            @else Everyone @endif
                        </td>
                        <td>{{ $rule->is_active ? 'Yes' : 'No' }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('payroll.deductions.destroy', $rule) }}" onsubmit="return confirm('Remove this deduction?')">
                                @csrf @method('DELETE')
                                <button class="link text-rose-700" type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><p class="empty">No extra deductions yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Add a deduction</h2>
        <form class="mt-4 grid gap-3 md:grid-cols-3" method="POST" action="{{ route('payroll.deductions.store') }}">
            @csrf
            <label><span class="label">Name</span><input class="input" name="name" placeholder="e.g. Staff loan, SSNIT, Union fee" required></label>
            <label><span class="label">Basis</span>
                <select class="input" name="basis">@foreach($bases as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            </label>
            <label><span class="label">Value</span><input class="input" type="number" step="0.01" name="value" placeholder="5 for 5%, or 250 for E250" required></label>
            <label><span class="label">Applies to</span>
                <select class="input" name="applies_to">@foreach($targets as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            </label>
            <label><span class="label">Department (if any)</span>
                <select class="input" name="department_id"><option value="">—</option>@foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach</select>
            </label>
            <label><span class="label">Employee (if any)</span>
                <select class="input" name="user_id"><option value="">—</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select>
            </label>
            <div class="md:col-span-3 flex justify-end"><button class="btn-secondary" type="submit">Add Deduction</button></div>
        </form>
    </section>
@endsection
