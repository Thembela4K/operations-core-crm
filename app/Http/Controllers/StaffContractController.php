<?php

namespace App\Http\Controllers;

use App\Models\StaffContract;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff contracts: start date, expiry and job description, maintained by the
 * business admin and directors.
 */
class StaffContractController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeContracts($request);

        $contracts = StaffContract::query()->with(['user.department', 'author'])->latest('started_on')->get();
        $staff = User::query()->where('is_active', true)->orderBy('name')->get();

        return view('staff_contracts.index', [
            'contracts' => $contracts,
            'staff' => $staff,
            'withoutContract' => $staff->reject(fn (User $person): bool => $contracts->contains('user_id', $person->id)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeContracts($request);

        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'category' => ['required', 'in:'.implode(',', array_keys(StaffContract::CATEGORIES))],
            'started_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:started_on'],
            'job_description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        // Standard terms fill the end date: 12 months full time, 6 trainee,
        // 3 intern. Data collectors are project based and stay blank.
        if (blank($data['ends_on'] ?? null)) {
            $defaultEnd = StaffContract::defaultEndFor($data['category'], \Carbon\CarbonImmutable::parse($data['started_on']));
            $data['ends_on'] = $defaultEnd?->toDateString();
        }

        StaffContract::query()->create($data + ['created_by' => $request->user()->id]);

        return back()->with('success', 'Contract recorded.');
    }

    public function update(Request $request, StaffContract $contract): RedirectResponse
    {
        $this->authorizeContracts($request);

        $data = $request->validate([
            'started_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:started_on'],
            'job_description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $contract->update($data);

        return back()->with('success', 'Contract updated.');
    }

    public function destroy(Request $request, StaffContract $contract): RedirectResponse
    {
        $this->authorizeContracts($request);
        $contract->delete();

        return back()->with('success', 'Contract removed.');
    }

    private function authorizeContracts(Request $request): void
    {
        $user = $request->user();

        if (! $user->isBusinessAdmin() && ! $user->hasRole(User::ROLE_DIRECTOR)) {
            abort(403, 'Only the business admin and directors manage staff contracts.');
        }
    }
}
