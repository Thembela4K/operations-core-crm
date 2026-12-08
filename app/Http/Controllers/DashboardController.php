<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\PublicHoliday;
use App\Services\AttendanceReminderService;
use App\Services\DashboardAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardAnalyticsService $analytics, AttendanceReminderService $attendance): View
    {
        $user = $request->user();
        $financeRange = $request->query('finance_range', '6m');

        $from = null;
        $to = null;

        if ($request->filled('finance_month')) {
            $month = \Illuminate\Support\CarbonImmutable::parse($request->string('finance_month')->toString().'-01');
            $from = $month->startOfMonth();
            $to = $month->endOfMonth();
        } elseif ($request->filled('finance_from') && $request->filled('finance_to')) {
            $from = \Illuminate\Support\CarbonImmutable::parse($request->string('finance_from')->toString());
            $to = \Illuminate\Support\CarbonImmutable::parse($request->string('finance_to')->toString());
        }
        $attendancePrompt = ! $attendance->hasArrivalToday($user)
            && ! $attendance->onApprovedLeave($user)
            && ! $attendance->alreadyPromptedToday($user);

        if ($attendancePrompt) {
            $attendance->markPrompted($user);
        }

        return view('dashboard', [
            ...$analytics->build($user, is_string($financeRange) ? $financeRange : '6m', $from, $to),
            'todayMeetings' => Meeting::query()->visibleTo($user)->upcomingForDashboard()->with('creator')->get(),
            'upcomingHolidays' => PublicHoliday::query()->where('is_active', true)
                ->where('holiday_date', '>=', today()->toDateString())->orderBy('holiday_date')->limit(3)->get(),
            'attendancePrompt' => $attendancePrompt,
            'sppraUrl' => $user->deadlinesArePersonalOnly() && $user->canAccessSppra() ? config('services.sppra.url') : null,
        ]);
    }
}
