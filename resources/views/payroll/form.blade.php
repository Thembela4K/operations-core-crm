@extends('layouts.app')

@section('content')
    @php
        $existing = $lines ?? collect();
        $byUser = $existing->whereNotNull('user_id')->keyBy('user_id');
        $externals = $existing->where('is_external', true)->values();
        $externalCount = max(3, $externals->count());
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">{{ $run->exists ? 'Edit Payroll' : 'New Payroll Run' }}</h1>
            <p class="page-subtitle">{{ $run->reference ?? '' }} — ENPF 5% (capped E215/month) and PAYE on the ERS bands.</p>
        </div>
        <a class="btn-secondary" href="{{ route('payroll.index') }}">Back to payroll</a>
    </div>

    <form class="panel mt-6 space-y-6" method="POST"
          action="{{ $run->exists ? route('payroll.update', $run) : route('payroll.store') }}">
        @csrf
        @if($run->exists)
            @method('PUT')
        @endif

        <div class="grid gap-4 md:grid-cols-3">
            <label>
                <span class="label">Month</span>
                <input class="input" type="month" name="period_month"
                       value="{{ old('period_month', optional($run->period_month)->format('Y-m') ?: now()->format('Y-m')) }}" required>
            </label>
            <label class="md:col-span-2">
                <span class="label">Notes</span>
                <input class="input" name="notes" value="{{ old('notes', $run->notes) }}" placeholder="Anything to record for this run">
            </label>
        </div>

        <div>
            <h2 class="section-title">Company Employees</h2>
            <p class="page-subtitle">Enter the gross amount for whoever is being paid this month. Leave blank to exclude.</p>

            <div class="mt-4 overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th class="w-36">Gross (E)</th>
                            <th class="w-36">Other deductions</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                            @php($line = $byUser->get($user->id))
                            <tr>
                                <td>
                                    <strong>{{ $user->name }}</strong>
                                    <span class="block text-xs text-neutral-500">
                                        {{ \App\Models\User::ROLES[$user->role] ?? $user->role }}
                                        @if($user->department) | {{ $user->department->name }} @endif
                                    </span>
                                </td>
                                <td><input class="input" type="number" step="0.01" min="0" data-gross
                                           name="employees[{{ $user->id }}][gross]"
                                           value="{{ old("employees.{$user->id}.gross", $line->gross ?? '') }}"></td>
                                <td><input class="input" type="number" step="0.01" min="0"
                                           name="employees[{{ $user->id }}][other_deductions]"
                                           value="{{ old("employees.{$user->id}.other_deductions", $line->other_deductions ?? '') }}"></td>
                                <td><input class="input" name="employees[{{ $user->id }}][notes]"
                                           value="{{ old("employees.{$user->id}.notes", $line->notes ?? '') }}"></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <h2 class="section-title">People Outside the Company</h2>
            <p class="page-subtitle">Contractors, casual labour or anyone not on the staff list.</p>

            <div class="mt-4 space-y-3">
                @for($i = 0; $i < $externalCount; $i++)
                    @php($ext = $externals->get($i))
                    <div class="grid gap-3 md:grid-cols-[1.3fr_1fr_0.8fr_0.9fr_1fr]">
                        <select class="input" name="external[{{ $i }}][payee_id]">
                            <option value="">New person…</option>
                            @foreach($payees as $payee)
                                <option value="{{ $payee->id }}" @selected($ext && $ext->employee_name === $payee->name)>{{ $payee->name }}{{ $payee->position ? " — {$payee->position}" : '' }}</option>
                            @endforeach
                        </select>
                        <input class="input" name="external[{{ $i }}][name]" placeholder="Name (new person)" value="{{ old("external.{$i}.name", $ext->employee_name ?? '') }}">
                        <input class="input" name="external[{{ $i }}][position]" placeholder="Position" value="{{ old("external.{$i}.position", $ext->job_title ?? 'External') }}">
                        <input class="input" type="number" step="0.01" min="0" data-gross name="external[{{ $i }}][gross]" placeholder="Gross" value="{{ old("external.{$i}.gross", $ext->gross ?? '') }}">
                        <input class="input" name="external[{{ $i }}][notes]" placeholder="Notes" value="{{ old("external.{$i}.notes", $ext->notes ?? '') }}">
                    </div>
                @endfor
            </div>
            <p class="mt-2 text-xs text-neutral-500">Choose a saved person, or type a new name — it is remembered for next month.</p>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-neutral-200 pt-4">
            <p class="text-sm text-neutral-700">Gross total entered: <strong>E<span data-gross-total>0.00</span></strong>
                <span class="text-xs text-neutral-500">(PAYE and net are calculated when you save)</span></p>
            <div class="flex gap-3">
                <a class="btn-secondary" href="{{ route('payroll.index') }}">Cancel</a>
                <button class="btn-primary" type="submit">{{ $run->exists ? 'Save Changes' : 'Draft Payroll' }}</button>
            </div>
        </div>
    </form>

    <script>
        (function () {
            var inputs = document.querySelectorAll('[data-gross]');
            var out = document.querySelector('[data-gross-total]');
            function recalc() {
                var total = 0;
                inputs.forEach(function (i) { total += parseFloat(i.value) || 0; });
                out.textContent = total.toFixed(2);
            }
            inputs.forEach(function (i) { i.addEventListener('input', recalc); });
            recalc();
        })();
    </script>
@endsection
