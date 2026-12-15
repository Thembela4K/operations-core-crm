<?php

namespace App\Http\Controllers;

use App\Models\Claim;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Staff expense claims: an employee claims money they spent out of pocket, and
 * Business Administration approves it and marks it paid.
 */
class ClaimController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $manager = $this->canDecide($user);

        $claims = Claim::query()
            ->with(['user.department', 'decider'])
            ->when(! $manager, fn ($query) => $query->where('user_id', $user->id))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = $request->string('search')->toString();
                $query->where(function ($inner) use ($search): void {
                    $inner->where('claim_number', 'like', "%{$search}%")
                        ->orWhere('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest('submitted_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('claims.index', [
            'claims' => $claims,
            'manager' => $manager,
            'statuses' => Claim::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        return view('claims.form', [
            'claim' => new Claim(['category' => 'Travel']),
            'categories' => Claim::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'in:'.implode(',', Claim::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999999.99'],
        ]);

        Claim::query()->create($data + [
            'claim_number' => $this->nextNumber(),
            'user_id' => $request->user()->id,
            'department_id' => $request->user()->department_id,
            'status' => Claim::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        return redirect()->route('claims.index')->with('success', 'Claim submitted.');
    }

    public function show(Request $request, Claim $claim): View
    {
        abort_unless($claim->user_id === $request->user()->id || $this->canDecide($request->user()), 403);

        return view('claims.show', [
            'claim' => $claim->load(['user.department', 'decider', 'documents.uploader']),
            'manager' => $this->canDecide($request->user()),
        ]);
    }

    public function approve(Request $request, Claim $claim): RedirectResponse
    {
        abort_unless($this->canDecide($request->user()), 403);
        abort_unless($claim->status === Claim::STATUS_SUBMITTED, 403);

        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);

        $claim->update([
            'status' => Claim::STATUS_APPROVED,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        return back()->with('success', 'Claim approved.');
    }

    public function reject(Request $request, Claim $claim): RedirectResponse
    {
        abort_unless($this->canDecide($request->user()), 403);
        abort_unless($claim->status === Claim::STATUS_SUBMITTED, 403);

        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);

        $claim->update([
            'status' => Claim::STATUS_REJECTED,
            'decided_by' => $request->user()->id,
            'decided_at' => now(),
            'decision_note' => $data['decision_note'] ?? null,
        ]);

        return back()->with('success', 'Claim declined.');
    }

    public function markPaid(Request $request, Claim $claim): RedirectResponse
    {
        abort_unless($this->canDecide($request->user()), 403);
        abort_unless($claim->status === Claim::STATUS_APPROVED, 403);

        $claim->update(['status' => Claim::STATUS_PAID, 'paid_at' => now()]);

        return back()->with('success', 'Claim marked paid.');
    }

    /** Business Administration (HR, Finance, Office Administrator) and Management. */
    private function canDecide(User $user): bool
    {
        return $user->canManageExpenses() || $user->isHr() || $user->hasRole(User::ROLE_MANAGING_DIRECTOR);
    }

    private function nextNumber(): string
    {
        $prefix = 'CLM-'.now()->format('Y').'-';
        $last = Claim::query()->where('claim_number', 'like', $prefix.'%')->orderByDesc('id')->value('claim_number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }
}
