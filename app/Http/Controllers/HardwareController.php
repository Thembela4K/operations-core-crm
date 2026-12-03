<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\HardwareItem;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The company's computers and equipment, checked department by department by IT.
 */
class HardwareController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorizeIt($request);

        return view('hardware.index', [
            'items' => HardwareItem::query()
                ->with(['department', 'assignee'])
                ->when($request->filled('department_id'), fn ($q) => $q->where('department_id', $request->integer('department_id')))
                ->when($request->filled('condition'), fn ($q) => $q->where('condition', $request->string('condition')))
                ->orderBy('department_id')
                ->orderBy('asset_tag')
                ->paginate(20)
                ->withQueryString(),
            'departments' => Department::query()->orderBy('name')->get(),
            'conditions' => HardwareItem::CONDITIONS,
            'types' => HardwareItem::TYPES,
            'statuses' => HardwareItem::STATUSES,
            'staff' => User::query()->where('is_active', true)->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeIt($request);
        HardwareItem::query()->create($this->validated($request));

        return back()->with('success', 'Equipment added.');
    }

    public function update(Request $request, HardwareItem $hardware): RedirectResponse
    {
        $this->authorizeIt($request);
        $hardware->update($this->validated($request));

        return back()->with('success', 'Equipment updated.');
    }

    public function destroy(Request $request, HardwareItem $hardware): RedirectResponse
    {
        $this->authorizeIt($request);
        $hardware->delete();

        return back()->with('success', 'Equipment removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'asset_tag' => ['required', 'string', 'max:60'],
            'type' => ['required', 'in:'.implode(',', HardwareItem::TYPES)],
            'brand' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'serial_number' => ['nullable', 'string', 'max:80'],
            'department_id' => ['required', 'exists:departments,id'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'condition' => ['required', 'in:'.implode(',', HardwareItem::CONDITIONS)],
            'status' => ['required', 'in:'.implode(',', HardwareItem::STATUSES)],
            'purchase_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]) + ['last_checked_at' => now(), 'checked_by' => $request->user()->id];
    }

    private function authorizeIt(Request $request): void
    {
        if (! $request->user()->isItOfficer() && ! $request->user()->isBusinessAdmin()) {
            abort(403);
        }
    }
}
