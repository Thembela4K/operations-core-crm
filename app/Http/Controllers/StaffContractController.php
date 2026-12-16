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


    /**
     * The renewal form. Both dates are entered by the person renewing; nothing
     * is calculated from the category. The start is suggested as the day after
     * the current term ends, and can be changed.
     */
    public function renewForm(Request $request, StaffContract $contract): View
    {
        $this->authorizeContracts($request);
        abort_if($request->user()->isReadOnly(), 403);

        return view('staff_contracts.renew', [
            'contract' => $contract->load('user.department'),
            'suggestedStart' => ($contract->ends_on?->copy()->addDay() ?? now()->startOfDay())->toDateString(),
            'categories' => array_keys(StaffContract::CATEGORIES),
        ]);
    }

    /**
     * Save the renewal with the dates that were actually typed.
     */
    public function renew(Request $request, StaffContract $contract): RedirectResponse
    {
        $this->authorizeContracts($request);

        $data = $request->validate([
            'category' => ['required', 'in:'.implode(',', array_keys(StaffContract::CATEGORIES))],
            'started_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after:started_on'],
            'job_description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        StaffContract::query()->create($data + [
            'user_id' => $contract->user_id,
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('staff-contracts.index')->with('success', 'Contract renewed from '.$data['started_on'].'.');
    }

    private function authorizeContracts(Request $request): void
    {
        $user = $request->user();

        if (! $user->hasRole(User::ROLE_HR, User::ROLE_OFFICE_ADMIN, User::ROLE_DIRECTOR, User::ROLE_MANAGING_DIRECTOR)) {
            abort(403, 'Human Resources and Management manage staff contracts.');
        }
    }
}
