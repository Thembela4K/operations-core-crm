@extends('layouts.app')

@section('content')
    @php
        $awaitingQuotationApproval = (int) ($salesQuotationStatusCounts['Submitted for Approval'] ?? 0);
        $awaitingTotal = $pendingRequisitionApprovals + $awaitingQuotationApproval;
        $deadlineMax = max(1, $deadlineBands->max() ?? 0);
        $deadlineColors = ['Overdue' => 'bg-rose-700', 'Today' => 'bg-amber-600', 'Next 5 Days' => 'bg-[#087aa5]'];
        $departmentRows = $departmentWorkload->take(5);
    @endphp

    <div class="dashboard-header">
        <div>
            <h1 class="page-title">Director Overview</h1>
            <p class="page-subtitle">The decisions waiting on you, the money that matters, and where the work stands.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="cat-clock">
                <span class="cat-clock__time" id="cat-clock">{{ now()->format('H:i:s') }}</span>
                <span class="cat-clock__date" id="cat-date">{{ now()->format('l, j F Y') }}</span>
            </div>
            @if($sppraUrl)
                <a class="btn-primary" href="{{ $sppraUrl }}" target="_blank" rel="noopener noreferrer">SPPRA Tender Site</a>
            @endif
        </div>
    </div>

    {{-- 3. Today's meetings --}}
    @if($todayMeetings->isNotEmpty() || $upcomingHolidays->isNotEmpty())
        <section class="panel mt-6">
            <div class="panel-heading">
                <h2 class="section-title">Upcoming Meetings and Public Holidays</h2>
                <span>{{ $todayMeetings->count() }} meeting{{ $todayMeetings->count() === 1 ? '' : 's' }}</span>
            </div>

            @if($todayMeetings->isNotEmpty())
                <ul class="mt-3 space-y-2">
                    @foreach($todayMeetings as $meeting)
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-neutral-200 px-3 py-2 text-sm">
                            <span>
                                <strong>{{ $meeting->starts_at?->format('D d M, H:i') }}</strong>
                                @if($meeting->ends_at) &ndash; {{ $meeting->ends_at->format('H:i') }} @endif
                                {{ $meeting->title }}
                                <span class="text-neutral-500">| {{ $meeting->type }}</span>
                                @if($meeting->location)
                                    <span class="text-neutral-500">| {{ $meeting->location }}</span>
                                @elseif($meeting->meeting_link)
                                    <span class="text-neutral-500">| Online</span>
                                @endif
                            </span>
                            <a class="link" href="{{ route('meetings.show', $meeting) }}">Open</a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if($upcomingHolidays->isNotEmpty())
                <div class="mt-4 border-t border-neutral-200 pt-3">
                    <p class="text-xs uppercase tracking-wide text-neutral-500">Public holidays</p>
                    <ul class="mt-2 space-y-1 text-sm">
                        @foreach($upcomingHolidays as $holiday)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span>
                                    <strong>{{ $holiday->holiday_date?->format('D d M Y') }}</strong>
                                    {{ $holiday->name }}
                                </span>
                                <span class="text-xs text-neutral-500">
                                    {{ $holiday->holiday_date?->isToday() ? 'Today' : 'in '.max(1, (int) now()->startOfDay()->diffInDays($holiday->holiday_date->copy()->startOfDay())).' days' }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    {{-- 1. What needs a decision --}}
    <section class="panel mt-6">
        <div class="panel-heading">
            <h2 class="section-title">Waiting On You</h2>
            <span>{{ $awaitingTotal }} decision{{ $awaitingTotal === 1 ? '' : 's' }}</span>
        </div>

        @if($awaitingTotal === 0)
            <p class="mt-4 text-sm text-neutral-600">Nothing is waiting for a decision. The queues are clear.</p>
        @else
            <div class="mt-4 grid gap-3 md:grid-cols-3">
                <a class="rounded border border-neutral-200 px-4 py-3 text-sm hover:border-[#087aa5]" href="{{ route('approvals.index') }}">
                    <span class="block text-xs uppercase tracking-wide text-neutral-500">Requisitions</span>
                    <strong class="mt-1 block text-2xl text-neutral-900">{{ $pendingRequisitionApprovals }}</strong>
                    <span class="text-xs text-neutral-500">submitted, awaiting approval</span>
                </a>
                <a class="rounded border border-neutral-200 px-4 py-3 text-sm hover:border-[#087aa5]" href="{{ route('approvals.index') }}">
                    <span class="block text-xs uppercase tracking-wide text-neutral-500">From the IT desk</span>
                    <strong class="mt-1 block text-2xl text-neutral-900">{{ $itRequisitionsAwaiting }}</strong>
                    <span class="text-xs text-neutral-500">IT needs money approved</span>
                </a>
                <a class="rounded border border-neutral-200 px-4 py-3 text-sm hover:border-[#087aa5]" href="{{ route('sales-quotations.index') }}">
                    <span class="block text-xs uppercase tracking-wide text-neutral-500">Sales quotations</span>
                    <strong class="mt-1 block text-2xl text-neutral-900">{{ $awaitingQuotationApproval }}</strong>
                    <span class="text-xs text-neutral-500">submitted for approval</span>
                </a>
            </div>
        @endif
    </section>

    {{-- 2. Grouped summary: money, operations, team, service --}}
    {{-- Analytical view: income streams, expense mix, monthly trend --}}
    @if(! empty($analytics))
        <form class="panel mt-6 flex flex-wrap items-end gap-3" method="GET">
            <label class="w-44"><span class="label">From</span>
                <input class="input" type="date" name="from" value="{{ $analyticsFrom->format('Y-m-d') }}">
            </label>
            <label class="w-44"><span class="label">To</span>
                <input class="input" type="date" name="to" value="{{ $analyticsTo->format('Y-m-d') }}">
            </label>
            <label class="w-44"><span class="label">Month</span>
                <input class="input" type="month" name="month" value="{{ $analytics['month']['value'] }}">
            </label>
            <button class="btn-secondary" type="submit">Apply</button>
            <span class="ml-auto text-sm text-neutral-600">
                Invoiced <strong>E{{ number_format($analytics['invoiced'], 2) }}</strong> ·
                
                Spent <strong>E{{ number_format($analytics['spent'], 2) }}</strong> ·
                Pipeline <strong>E{{ number_format($analytics['pipeline'], 2) }}</strong>
            </span>
        </form>

        @php
            $palette = ['#087aa5', '#0f766e', '#f59e0b', '#dc2626', '#7c3aed', '#64748b', '#0ea5e9'];
            $donut = function ($data) use ($palette) {
                $total = max(0.01, collect($data)->sum());
                $stops = [];
                $at = 0;
                foreach (collect($data)->values() as $i => $value) {
                    $next = $at + ($value / $total) * 100;
                    $stops[] = $palette[$i % count($palette)].' '.$at.'% '.$next.'%';
                    $at = $next;
                }
                return 'conic-gradient('.implode(', ', $stops).')';
            };
            $trendMax = max(1, collect($analytics['trend'])->max(fn ($m) => max($m['income'], $m['expenses'])));
        @endphp

        <div class="mt-6 grid gap-6 xl:grid-cols-3">
            <section class="panel">
                <h2 class="section-title">Income vs Expenses — {{ $analytics['month']['label'] }}</h2>
                @php
                    $mIncome = $analytics['month']['income'];
                    $mExpense = $analytics['month']['expenses'];
                    $mTotal = max(0.01, $mIncome + $mExpense);
                    $incomePct = round($mIncome / $mTotal * 100, 1);
                @endphp
                <div class="mt-4 flex items-center gap-5">
                    <div class="relative h-36 w-36 shrink-0 rounded-full"
                         style="background: conic-gradient(#087aa5 0 {{ $incomePct }}%, #dc2626 {{ $incomePct }}% 100%)">
                        <div class="absolute inset-[22%] rounded-full bg-white"></div>
                    </div>
                    <ul class="space-y-1 text-sm">
                        <li><span class="inline-block h-2 w-2 rounded-full bg-[#087aa5]"></span> Income — E{{ number_format($mIncome, 2) }}</li>
                        <li><span class="inline-block h-2 w-2 rounded-full bg-[#dc2626]"></span> Expenses — E{{ number_format($mExpense, 2) }}</li>
                        <li class="pt-1 font-semibold">Difference — E{{ number_format($mIncome - $mExpense, 2) }}</li>
                    </ul>
                </div>
            </section>

            <section class="panel">
                <h2 class="section-title">Expense Detail — {{ $analytics['month']['label'] }}</h2>
                <p class="page-subtitle">{{ $analytics['month']['count'] }} recorded expenses this month</p>
                <ul class="mt-3 space-y-2 text-sm">
                    @forelse($analytics['month']['mix']->take(7) as $category => $value)
                        @php($share = $mExpense > 0 ? round($value / $mExpense * 100) : 0)
                        <li>
                            <div class="flex items-center justify-between">
                                <span>{{ $category }}</span>
                                <strong>E{{ number_format($value, 2) }}</strong>
                            </div>
                            <div class="mt-1 h-1.5 w-full rounded bg-neutral-100">
                                <div class="h-1.5 rounded bg-[#dc2626]" style="width: {{ max(2, $share) }}%"></div>
                            </div>
                        </li>
                    @empty
                        <li class="text-neutral-500">No expenses recorded this month.</li>
                    @endforelse
                </ul>
            </section>

            <section class="panel">
                <h2 class="section-title">Income vs Expenses</h2>
                <div class="mt-6 flex h-40 items-end justify-between gap-3">
                    @foreach($analytics['trend'] as $month)
                        <div class="flex flex-1 flex-col items-center gap-1">
                            <div class="flex h-32 w-full items-end justify-center gap-1">
                                <div class="w-2/5 rounded-t bg-[#087aa5]" style="height: {{ max(2, ($month['income'] / $trendMax) * 100) }}%" title="Income E{{ number_format($month['income'], 2) }}"></div>
                                <div class="w-2/5 rounded-t bg-[#dc2626]" style="height: {{ max(2, ($month['expenses'] / $trendMax) * 100) }}%" title="Expenses E{{ number_format($month['expenses'], 2) }}"></div>
                            </div>
                            <span class="text-xs text-neutral-500">{{ $month['label'] }}</span>
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-neutral-500">
                    <span class="inline-block h-2 w-2 rounded-full bg-[#087aa5]"></span> Income ·
                    <span class="inline-block h-2 w-2 rounded-full bg-[#dc2626]"></span> Expenses
                </p>
            </section>
        </div>
    @endif
    <div class="mt-6 grid gap-6 xl:grid-cols-2">

        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Operations</h2>
                <span>{{ $tenderCount + $quotationCount }} opportunities</span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-4">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Open requisitions</dt>
                    <dd class="text-xl font-semibold">{{ $openRequisitions }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Open tenders</dt>
                    <dd class="text-xl font-semibold">{{ $openTenders }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Open quotation requests</dt>
                    <dd class="text-xl font-semibold">{{ $openQuotations }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Submissions</dt>
                    <dd class="text-xl font-semibold">{{ $submissionCount }}</dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-neutral-500">
                {{ $clientCount }} clients | {{ $supplierCount }} suppliers | {{ $documentCount }} documents
            </p>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Team</h2>
                <span>Workload and delivery</span>
            </div>
            <dl class="mt-4 grid grid-cols-2 gap-4">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Open tasks</dt>
                    <dd class="text-xl font-semibold">{{ $openTaskCount }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Overdue tasks</dt>
                    <dd class="text-xl font-semibold {{ $overdueTaskCount > 0 ? 'text-rose-700' : '' }}">{{ $overdueTaskCount }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Open assignments</dt>
                    <dd class="text-xl font-semibold">{{ $openAssignments }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-neutral-500">Overdue assignments</dt>
                    <dd class="text-xl font-semibold {{ $overdueAssignments > 0 ? 'text-rose-700' : '' }}">{{ $overdueAssignments }}</dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-neutral-500">
                {{ $attendanceHours }} attendance hours recorded | {{ $unreadCrmNotifications }} unread alerts
            </p>
        </section>
    </div>


    {{-- 4. Deadlines and workload, summarised side by side --}}
    <div class="mt-6 grid gap-6 xl:grid-cols-2">
        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Deadlines</h2>
                <span>{{ $deadlineBands->sum() }} in the next {{ \App\Services\ReminderService::DASHBOARD_WINDOW_DAYS }} days</span>
            </div>

            <div class="mt-4 grid grid-cols-3 gap-3">
                @foreach($deadlineBands as $label => $count)
                    <div class="rounded border border-neutral-200 px-3 py-2">
                        <span class="block text-xs uppercase tracking-wide text-neutral-500">{{ $label }}</span>
                        <strong class="text-lg">{{ $count }}</strong>
                        <div class="mt-2 h-1.5 w-full overflow-hidden rounded bg-neutral-100">
                            <div class="h-1.5 {{ $deadlineColors[$label] }}" style="width: {{ max(6, ($count / $deadlineMax) * 100) }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>

            <ul class="mt-4 divide-y divide-neutral-100">
                @forelse($upcomingItems->take(5) as $item)
                    <li class="py-2 text-sm">
                        <strong>{{ $item['title'] }}</strong>
                        <span class="block text-xs text-neutral-500">
                            {{ $item['type'] }} | {{ $item['due'] ?? '' }}
                            @if(($item['days_left'] ?? 0) < 0)
                                | <span class="font-semibold text-rose-700">overdue</span>
                            @endif
                        </span>
                    </li>
                @empty
                    <li class="py-2 text-sm text-neutral-600">No deadlines in the window.</li>
                @endforelse
            </ul>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <h2 class="section-title">Department Workload</h2>
                <span>Top {{ $departmentRows->count() }}</span>
            </div>

            <div class="mt-4 space-y-3">
                @forelse($departmentRows as $row)
                    <div>
                        <div class="flex items-center justify-between text-sm">
                            <span>{{ $row['department'] }}</span>
                            <strong>{{ $row['count'] }}</strong>
                        </div>
                        <div class="mt-1 h-2 w-full overflow-hidden rounded bg-neutral-100">
                            <div class="h-2 bg-[#087aa5]" style="width: {{ max(4, ($row['count'] / $maxDepartmentWorkload) * 100) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="empty">No active workload.</p>
                @endforelse
            </div>

            @if($overdueFollowUps > 0)
                <p class="mt-4 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                    {{ $overdueFollowUps }} client follow-up{{ $overdueFollowUps === 1 ? '' : 's' }} overdue.
                </p>
            @endif
        </section>
    </div>

    <script>
        (function () {
            var clock = document.getElementById('cat-clock');
            var dateLine = document.getElementById('cat-date');
            if (!clock || !dateLine) return;

            var timeFormat = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Africa/Johannesburg',
                hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false
            });
            var dateFormat = new Intl.DateTimeFormat('en-GB', {
                timeZone: 'Africa/Johannesburg',
                weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
            });

            function tick() {
                var now = new Date();
                clock.textContent = timeFormat.format(now);
                dateLine.textContent = dateFormat.format(now);
            }

            tick();
            setInterval(tick, 1000);
        })();
    </script>
@endsection
