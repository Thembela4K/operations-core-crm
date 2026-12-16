@if($todayMeetings->isNotEmpty() || $upcomingHolidays->isNotEmpty())
    <section class="panel chart-panel dashboard-calendar" aria-labelledby="dashboard-calendar">
        <div class="panel-heading">
            <h2 class="section-title" id="dashboard-calendar">Upcoming Meetings and Public Holidays</h2>
            <a class="link text-sm" href="{{ route('meetings.index') }}">Open meetings</a>
        </div>
        <ul class="mt-3 divide-y divide-neutral-100">
            @foreach($todayMeetings as $meeting)
                <li>
                    <a class="list-row" href="{{ route('meetings.show', $meeting) }}">
                        <span><strong>{{ $meeting->title }}</strong><small>{{ $meeting->starts_at?->format('D d M, H:i') }} · {{ $meeting->location ?: $meeting->type }}</small></span>
                        <em>Meeting</em>
                    </a>
                </li>
            @endforeach
            @foreach($upcomingHolidays as $holiday)
                <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                    <span>{{ $holiday->name }}</span>
                    <time datetime="{{ $holiday->holiday_date->format('Y-m-d') }}" class="text-xs text-neutral-600">{{ $holiday->holiday_date->format('D d M') }}</time>
                </li>
            @endforeach
        </ul>
    </section>
@endif
