<?php

namespace App\Http\Controllers;

use App\Models\Meeting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Meetings live in the Week Plan. Anyone may call one, tag colleagues, and the
 * people involved see it on their dashboard for the day and the day before it.
 */
class MeetingController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('meetings.index', [
            'meetings' => Meeting::query()
                ->visibleTo($user)
                ->with(['attendees', 'creator'])
                ->orderByDesc('starts_at')
                ->paginate(15),
        ]);
    }

    public function create(Request $request): View
    {
        abort_if($request->user()->isReadOnly(), 403);

        return view('meetings.form', [
            'meeting' => new Meeting([
                'starts_at' => now()->addDay()->setTime(10, 0),
                'type' => 'Physical',
            ]),
            'staff' => $this->staffFor($request->user()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $meeting = Meeting::query()->create($data + ['created_by' => $request->user()->id]);
        $meeting->attendees()->sync($data['attendees'] ?? []);

        return redirect()->route('meetings.show', $meeting)->with('success', 'Meeting scheduled.');
    }

    public function show(Request $request, Meeting $meeting): View
    {
        $this->authorizeView($request, $meeting);

        return view('meetings.show', [
            'meeting' => $meeting->load(['attendees', 'creator']),
            'canEdit' => ! $request->user()->isReadOnly() && ($request->user()->id === $meeting->created_by || $request->user()->isBusinessAdmin()),
        ]);
    }

    public function edit(Request $request, Meeting $meeting): View
    {
        $this->authorizeEdit($request, $meeting);

        return view('meetings.form', [
            'meeting' => $meeting,
            'staff' => $this->staffFor($request->user()),
        ]);
    }

    public function update(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->authorizeEdit($request, $meeting);

        $data = $this->validated($request);
        $meeting->update($data);
        $meeting->attendees()->sync($data['attendees'] ?? []);

        return redirect()->route('meetings.show', $meeting)->with('success', 'Meeting updated.');
    }

    public function destroy(Request $request, Meeting $meeting): RedirectResponse
    {
        $this->authorizeEdit($request, $meeting);
        $meeting->delete();

        return redirect()->route('meetings.index')->with('success', 'Meeting cancelled.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'agenda' => ['nullable', 'string', 'max:3000'],
            'stakeholders' => ['nullable', 'string', 'max:3000'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'type' => ['required', 'in:Physical,Virtual'],
            'location' => ['nullable', 'string', 'max:180'],
            'meeting_link' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'attendees' => ['nullable', 'array'],
            'attendees.*' => ['integer', 'exists:users,id'],
        ]);

        $data['starts_at'] = Carbon::parse($data['starts_at']);
        $data['ends_at'] = isset($data['ends_at']) ? Carbon::parse($data['ends_at']) : null;

        return $data;
    }

    private function staffFor(User $user)
    {
        return User::query()->where('is_active', true)->whereKeyNot($user->id)->orderBy('name')->get();
    }

    private function authorizeView(Request $request, Meeting $meeting): void
    {
        $user = $request->user();

        if ($meeting->created_by === $user->id
            || $meeting->attendees()->whereKey($user->id)->exists()
            || $user->isBusinessAdmin()) {
            return;
        }

        abort(403);
    }

    private function authorizeEdit(Request $request, Meeting $meeting): void
    {
        if (! $request->user()->isReadOnly() && ($request->user()->id === $meeting->created_by || $request->user()->isBusinessAdmin())) {
            return;
        }

        abort(403);
    }
}
