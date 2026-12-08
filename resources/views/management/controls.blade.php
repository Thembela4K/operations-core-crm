@extends('layouts.app')

@section('content')
    @php
        $roleLabels = \App\Models\User::ROLES;
        $totalUsers = max(1, (int) $staff);
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Management Controls</h1>
            <p class="page-subtitle">Who approves, who may act, and the rates the business runs on.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a class="btn-secondary" href="{{ route('users.index') }}">Users</a>
            <a class="btn-secondary" href="{{ route('departments.index') }}">Departments</a>
            <a class="btn-secondary" href="{{ route('payroll.deductibles') }}">Payroll Rates</a>
        </div>
    </div>

    {{-- KPI cards --}}
    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach([
            ['label' => 'Active staff', 'value' => $staff, 'note' => $departments->count().' departments'],
            ['label' => 'Documents filed', 'value' => $documents, 'note' => 'Company and record attachments'],
            ['label' => 'Deduction rules', 'value' => $deductions->count(), 'note' => 'Active payroll deductions'],
            ['label' => 'Packs forwarded', 'value' => $forwards->count(), 'note' => 'Recent month-end forwards'],
        ] as $card)
            <section class="metric-card">
                <span>{{ $card['label'] }}</span>
                <strong>{{ $card['value'] }}</strong>
                <p class="metric-foot">{{ $card['note'] }}</p>
            </section>
        @endforeach
    </div>

    {{-- Who holds authority --}}
    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Authority Matrix</h2>
            <span>Effective permissions by role</span>
        </div>
        <div class="mt-4 overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Capability</th>
                        @foreach($roles as $role)
                            <th class="text-center">{{ $roleLabels[$role] ?? $role }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($matrix as $capability => $byRole)
                        <tr>
                            <td>{{ $capability }}</td>
                            @foreach($roles as $role)
                                <td class="text-center">
                                    @if($byRole[$role])
                                        <span class="inline-grid h-6 w-6 place-items-center rounded-full bg-emerald-100 text-emerald-700">✓</span>
                                    @else
                                        <span class="inline-grid h-6 w-6 place-items-center rounded-full bg-neutral-100 text-neutral-400">—</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        {{-- Staff mix --}}
        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Staff by Role</h2>
                <span>{{ $staff }} active</span>
            </div>
            <div class="mt-4 space-y-3">
                @foreach($roles as $role)
                    @php($count = (int) ($counts[$role] ?? 0))
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span>{{ $roleLabels[$role] ?? $role }}</span>
                            <strong>{{ $count }}</strong>
                        </div>
                        <div class="mt-1 h-2 overflow-hidden rounded-full bg-neutral-200">
                            <div class="h-full rounded-full bg-[#087aa5]" style="width: {{ round(($count / $totalUsers) * 100) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Payroll rates --}}
        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Payroll Rates in Force</h2>
                <a class="link" href="{{ route('payroll.deductibles') }}">Adjust</a>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-4">
                <div><dt class="label">Annual rebate</dt><dd class="text-lg font-semibold">E{{ number_format($rebate, 2) }}</dd></div>
                <div><dt class="label">ENPF (employee)</dt><dd class="text-lg font-semibold">{{ round($enpfRate * 100, 2) }}%</dd></div>
                <div><dt class="label">ENPF earnings cap</dt><dd class="text-lg font-semibold">E{{ number_format($enpfCap, 2) }}</dd></div>
                <div><dt class="label">PAYE bands</dt><dd class="text-lg font-semibold">{{ count($bands) }}</dd></div>
            </dl>
            <div class="mt-4 space-y-1 text-sm">
                @foreach($bands as $band)
                    <div class="flex justify-between border-t border-neutral-100 py-1">
                        <span>{{ $band['up_to'] === null ? 'Above previous band' : 'Up to E'.number_format((float) $band['up_to'], 0) }}</span>
                        <strong>{{ round($band['rate'] * 100, 2) }}%</strong>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Module access --}}
        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Module Access</h2>
                <span>{{ $modules->count() }} modules</span>
            </div>
            <div class="mt-4 space-y-2 text-sm">
                @foreach($modules as $module)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-neutral-100 py-1.5">
                        <strong class="capitalize">{{ $module['module'] }}</strong>
                        <span class="text-right text-xs text-neutral-600">
                            {{ collect($module['allowed'])->map(fn ($r) => $roleLabels[$r] ?? $r)->implode(', ') }}
                        </span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Holidays and forwards --}}
        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Calendar &amp; Forwards</h2>
                <a class="link" href="{{ route('leave.index') }}">Leave</a>
            </div>
            <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-neutral-500">Upcoming public holidays</h3>
            <ul class="mt-2 space-y-1 text-sm">
                @forelse($holidays as $holiday)
                    <li class="flex justify-between"><span>{{ $holiday->name }}</span><span class="text-neutral-500">{{ $holiday->holiday_date?->format('d M Y') }}</span></li>
                @empty
                    <li class="text-neutral-500">None registered.</li>
                @endforelse
            </ul>

            <h3 class="mt-4 text-xs font-semibold uppercase tracking-wide text-neutral-500">Recent forwards to the Managing Director</h3>
            <ul class="mt-2 space-y-1 text-sm">
                @forelse($forwards as $forward)
                    <li class="flex justify-between gap-2">
                        <span class="truncate">{{ $forward->label }}</span>
                        <span class="shrink-0 text-neutral-500">{{ $forward->forwarded_at?->format('d M H:i') }}</span>
                    </li>
                @empty
                    <li class="text-neutral-500">Nothing forwarded yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
