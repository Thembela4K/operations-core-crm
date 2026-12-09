<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Services\AnalyticsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Three segmented analytics pages: finance, department workload, and the sales
 * and tender pipeline. Aggregates and drill-downs both respect record visibility.
 */
class AnalyticsController extends Controller
{
    public function finance(Request $request, AnalyticsService $analytics): View
    {
        [$from, $to] = $this->period($request);
        $this->authorizeAnalytics($request);

        return view('analytics.finance', [
            'data' => $analytics->finance($request->user(), $from, $to),
            'from' => $from,
            'to' => $to,
            'tab' => 'finance',
        ]);
    }

    public function workload(Request $request, AnalyticsService $analytics): View
    {
        [$from, $to] = $this->period($request);
        $this->authorizeAnalytics($request);

        $departmentId = $request->integer('department_id') ?: null;

        return view('analytics.workload', [
            'data' => $analytics->workload($request->user(), $from, $to, $departmentId),
            'from' => $from,
            'to' => $to,
            'departmentId' => $departmentId,
            'departments' => $this->departments($request->user()),
            'tab' => 'workload',
        ]);
    }

    public function pipeline(Request $request, AnalyticsService $analytics): View
    {
        [$from, $to] = $this->period($request);
        $this->authorizeAnalytics($request);

        return view('analytics.pipeline', [
            'data' => $analytics->pipeline($request->user(), $from, $to),
            'from' => $from,
            'to' => $to,
            'tab' => 'pipeline',
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(Request $request): array
    {
        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->string('from')->toString())
            : CarbonImmutable::today()->startOfMonth();
        $to = $request->filled('to')
            ? CarbonImmutable::parse($request->string('to')->toString())
            : CarbonImmutable::today();

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from->startOfDay(), $to->startOfDay()];
    }

    private function authorizeAnalytics(Request $request): void
    {
        if (! $request->user()->canViewReports()) {
            abort(403);
        }
    }

    private function departments($user)
    {
        return Department::query()
            ->when(! $user->seesAllDepartments(), fn ($query) => $query->whereKey($user->department_id))
            ->orderBy('name')
            ->get();
    }
}
