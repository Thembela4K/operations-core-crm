@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Payroll Deductions</h1>
            <p class="page-subtitle">Set the rules here once. Payroll calculates what to deduct when you save a draft.</p>
        </div>
        <a class="btn-secondary" href="{{ route('payroll.index') }}">Back to payroll</a>
    </div>

    <section class="panel mt-6">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 class="section-title">1. PAYE and ENPF</h2>
                <p class="page-subtitle">PAYE is income tax. ENPF is provident fund: only the employee share comes out of pay.</p>
            </div>
            <form method="GET" action="{{ route('payroll.deductibles') }}" class="flex items-end gap-2">
                <label><span class="label">View rates for payroll month</span><input class="input" name="month" type="month" value="{{ $month }}" required></label>
                <button type="submit" class="btn-secondary">View</button>
            </form>
        </div>
        @if($errors->any())
            <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-rose-700">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        <form id="statutory-rates" method="POST" action="{{ route('payroll.deductibles.update') }}" class="mt-5 space-y-5">
            @csrf
            <div class="grid gap-3 md:grid-cols-3">
                <label><span class="label">Apply these rates from</span><input class="input" type="month" name="effective_month" value="{{ old('effective_month', $month) }}" required></label>
                @foreach(['paye_scope' => 'Calculate PAYE for', 'enpf_scope' => 'Calculate ENPF for'] as $field => $label)
                    <label><span class="label">{{ $label }}</span>
                        <select class="input" name="{{ $field }}">
                            @foreach($scopes as $code => $scope)
                                <option value="{{ $code }}" @selected(old($field, $settings[$field]) === $code)>{{ $scope }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
            <p class="text-sm text-neutral-600">Rates apply from the selected month until the next saved change. Check which groups qualify before including external payees.</p>
            <div class="grid gap-3 md:grid-cols-3">
                <label><span class="label">ENPF employee share (%)</span><input class="input" type="number" min="0" max="100" step="0.01" name="enpf_rate" value="{{ old('enpf_rate', round($settings['enpf_rate'] * 100, 2)) }}" required></label>
                <label><span class="label">ENPF employer share (%)</span><input class="input" type="number" min="0" max="100" step="0.01" name="enpf_employer_rate" value="{{ old('enpf_employer_rate', round($settings['enpf_employer_rate'] * 100, 2)) }}" required></label>
                <label><span class="label">Custom ENPF earnings cap (E/month)</span><input class="input" type="number" min="0" step="0.01" name="enpf_earnings_cap" value="{{ old('enpf_earnings_cap', $settings['enpf_custom_cap']) }}" placeholder="Use the statutory cap"></label>
            </div>
            <p class="text-sm text-neutral-600">ENPF calculation for {{ $month }} uses up to <strong>E{{ number_format($settings['enpf_cap'], 2) }}</strong> of monthly earnings. Leave the custom cap blank to use the statutory amount for each month.</p>

            <details class="rounded border border-neutral-200 p-4" @if($errors->has('bands') || $errors->has('bands.*.rate') || $errors->has('bands.*.up_to')) open @endif>
                <summary class="cursor-pointer font-semibold">PAYE tax bands and annual rebate</summary>
                <p class="page-subtitle mt-2">Each rate applies only to the part of annual taxable pay in that band. The rebate reduces the calculated tax.</p>
                @php
                    $bands = $settings['bands'];
                    $top = array_pop($bands);
                    $bandRows = old('bands') ?? array_merge($bands, [['up_to' => null, 'rate' => null]], [$top]);
                    $recover = old('bands') !== null;
                @endphp
                <div class="mt-3 grid gap-3 md:grid-cols-2">
                    @foreach($bandRows as $i => $band)
                        @php($last = $loop->last)
                        <label><span class="label">{{ $last ? 'Top band' : (!$recover && $i === count($bands) ? 'Add a band (optional)' : 'Annual taxable pay up to (E)') }}</span>
                            @if($last)
                                <span class="block text-sm text-neutral-600">Above the last limit</span>
                                <input type="hidden" name="bands[{{ $i }}][up_to]" value="">
                            @else
                                <input class="input" type="number" min="0.01" step="0.01" name="bands[{{ $i }}][up_to]" value="{{ $band['up_to'] ?? '' }}">
                            @endif
                        </label>
                        <label><span class="label">{{ $last ? 'Top rate (%)' : 'Rate (%)' }}</span>
                            <input class="input" type="number" min="0" max="100" step="0.01" name="bands[{{ $i }}][rate]"
                                   value="{{ isset($band['rate']) ? ($recover ? $band['rate'] : round($band['rate'] * 100, 2)) : '' }}" @required($last)>
                        </label>
                    @endforeach
                </div>
                <label class="mt-4 block max-w-xs"><span class="label">Annual tax rebate (E)</span><input class="input" type="number" min="0" step="0.01" name="rebate" value="{{ old('rebate', $settings['rebate']) }}" required></label>
            </details>
            <div class="flex justify-end"><button class="btn-primary" type="submit">Save rates</button></div>
        </form>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">2. Recurring employee deductions</h2>
        <p class="page-subtitle">Use this for deductions that repeat, like a staff loan or union fee. Put one-off amounts on the payroll draft instead.</p>
        <div class="mt-4 overflow-x-auto">
            <table class="data-table">
                <thead><tr><th>Deduction</th><th>Amount per payroll</th><th>Applies to</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($rules as $rule)
                        <tr>
                            <td>{{ $rule->name }}</td>
                            <td>{{ $rule->basis === 'fixed' ? 'E'.number_format((float) $rule->value, 2) : rtrim(rtrim($rule->value, '0'), '.').'% of gross pay' }}</td>
                            <td>{{ match($rule->applies_to) {
                                'department' => $rule->department?->name ?? 'Department no longer available',
                                'employee' => $rule->user?->name ?? 'Employee no longer available',
                                default => 'All employees',
                            } }}</td>
                            <td>{{ $rule->is_active ? 'Active' : 'Stopped' }}</td>
                            <td class="text-right">
                                @if($rule->is_active)
                                    <form method="POST" action="{{ route('payroll.deductions.destroy', $rule) }}" onsubmit="return confirm('Stop this deduction for future draft saves?')">
                                        @csrf @method('DELETE') <button class="link text-rose-700" type="submit">Stop</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No recurring employee deductions yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <details class="mt-4 rounded border border-neutral-200 p-4" @if(old('name')) open @endif>
            <summary class="cursor-pointer font-semibold">Add a recurring deduction</summary>
            <form id="recurring-deduction" method="POST" action="{{ route('payroll.deductions.store') }}" class="mt-4 grid gap-3 md:grid-cols-3">
                @csrf
                <label><span class="label">Deduction name</span><input class="input" name="name" value="{{ old('name') }}" placeholder="e.g. Staff loan" required></label>
                <label><span class="label">How to calculate it</span><select class="input" name="basis">
                    @foreach($bases as $key => $label)<option value="{{ $key }}" @selected(old('basis', 'fixed') === $key)>{{ $label }}</option>@endforeach
                </select></label>
                <label><span class="label" data-value-label>Amount (E) or rate (%)</span><input class="input" type="number" min="0.01" step="0.01" name="value" value="{{ old('value') }}" required></label>
                <label><span class="label">Deduct from</span><select class="input" name="applies_to" required>
                    <option value="" disabled @selected(!old('applies_to'))>Choose who this applies to</option>
                    @foreach($targets as $key => $label)<option value="{{ $key }}" @selected(old('applies_to') === $key)>{{ $label }}</option>@endforeach
                </select></label>
                <label data-target="department"><span class="label">Choose department</span><select class="input" name="department_id">
                    <option value="">Choose a department</option>
                    @foreach($departments as $department)<option value="{{ $department->id }}" @selected(old('department_id') == $department->id)>{{ $department->name }}</option>@endforeach
                </select></label>
                <label data-target="employee"><span class="label">Choose employee</span><select class="input" name="user_id">
                    <option value="">Choose an employee</option>
                    @foreach($staff as $person)<option value="{{ $person->id }}" @selected(old('user_id') == $person->id)>{{ $person->name }}</option>@endforeach
                </select></label>
                <div class="flex justify-end md:col-span-3"><button class="btn-primary" type="submit">Add deduction</button></div>
            </form>
        </details>
    </section>

    <script>
        (() => {
            const form = document.querySelector('#recurring-deduction');
            const scope = form.elements.namedItem('applies_to');
            const basis = form.elements.namedItem('basis');
            const value = form.elements.namedItem('value');
            const refresh = () => {
                form.querySelectorAll('[data-target]').forEach(label => {
                    const selected = label.dataset.target === scope.value;
                    label.hidden = !selected;
                    label.querySelector('select').disabled = !selected;
                    label.querySelector('select').required = selected;
                });
                const fixed = basis.value === 'fixed';
                form.querySelector('[data-value-label]').textContent = fixed ? 'Amount (E)' : 'Percentage of gross pay (%)';
                if (fixed) value.removeAttribute('max'); else value.max = '100';
            };
            scope.addEventListener('change', refresh);
            basis.addEventListener('change', refresh);
            refresh();
        })();
    </script>
@endsection
