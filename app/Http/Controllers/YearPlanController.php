<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\YearPlan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Year plans: the objectives, subscriptions, tenders and licences the company is
 * tracking for a given year.
 */
class YearPlanController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $year = (int) ($request->input('year') ?: now()->year);

        // Everyone may contribute, but only Management reads the whole plan:
        // a staff member sees the items they added themselves.
        return view('year-plans.index', [
            'year' => $year,
            'canEdit' => $this->canEdit($user),
            'canViewAll' => $user->seesYearPlans(),
            'plans' => YearPlan::query()
                ->where('year', $year)
                ->when(! $user->seesYearPlans(), fn ($query) => $query->where('created_by', $user->id))
                ->orderBy('category')
                ->orderBy('target_date')
                ->get(),
            'categories' => YearPlan::CATEGORIES,
            'statuses' => YearPlan::STATUSES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->canEdit($request->user()), 403);
        $data = $this->validated($request);
        YearPlan::query()->create($data + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Year plan item added.');
    }

    public function update(Request $request, YearPlan $yearPlan): RedirectResponse
    {
        abort_unless($this->canEdit($request->user()), 403);
        $yearPlan->update($this->validated($request));

        return back()->with('success', 'Year plan item updated.');
    }

    public function destroy(Request $request, YearPlan $yearPlan): RedirectResponse
    {
        abort_unless($this->canEdit($request->user()), 403);
        $yearPlan->delete();

        return back()->with('success', 'Year plan item removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function canEdit(User $user): bool
    {
        // Everyone contributes items; Management and Business Development keep
        // them tidy. Viewing the plan itself is Management only.
        return $user->is_active && ! $user->isReadOnly();
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'category' => ['required', 'in:'.implode(',', YearPlan::CATEGORIES)],
            'title' => ['required', 'string', 'max:180'],
            'details' => ['nullable', 'string', 'max:2000'],
            'owner' => ['nullable', 'string', 'max:120'],
            'status' => ['required', 'in:'.implode(',', YearPlan::STATUSES)],
            'target_date' => ['nullable', 'date'],
        ]);

        $data['completed_at'] = $data['status'] === 'Done' ? now() : null;

        return $data;
    }
}
