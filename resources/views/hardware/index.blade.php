@extends('layouts.app')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="page-title">Company Equipment</h1>
            <p class="page-subtitle">Computers and hardware by department — condition, status and last check.</p>
        </div>
    </div>

    <form class="panel mt-6 flex flex-wrap items-end gap-3" method="GET">
        <label class="w-52"><span class="label">Department</span>
            <select class="input" name="department_id">
                <option value="">All departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected((int) request('department_id') === $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="w-44"><span class="label">Condition</span>
            <select class="input" name="condition">
                <option value="">Any</option>
                @foreach($conditions as $condition)
                    <option value="{{ $condition }}" @selected(request('condition') === $condition)>{{ $condition }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn-secondary" type="submit">Filter</button>
    </form>

    <section class="panel mt-6 overflow-x-auto">
        <table class="data-table">
            <thead>
                <tr><th>Asset</th><th>Type</th><th>Department</th><th>Assigned</th><th>Condition</th><th>Status</th><th>Last check</th><th class="w-16"></th></tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr>
                        <td><strong>{{ $item->asset_tag }}</strong><span class="block text-xs text-neutral-500">{{ trim(($item->brand ?? '').' '.($item->model ?? '')) ?: '—' }}</span></td>
                        <td>{{ $item->type }}</td>
                        <td>{{ $item->department?->name ?? '—' }}</td>
                        <td>{{ $item->assignee?->name ?? '—' }}</td>
                        <td class="{{ in_array($item->condition, ['Faulty', 'Damaged'], true) ? 'font-semibold text-red-700' : '' }}">{{ $item->condition }}</td>
                        <td>{{ $item->status }}</td>
                        <td>{{ $item->last_checked_at?->format('d M Y') ?? '—' }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('hardware.destroy', $item) }}" onsubmit="return confirm('Remove this equipment?')">
                                @csrf @method('DELETE')
                                <button class="link" type="submit">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><p class="empty">No equipment recorded yet.</p></td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="p-4">{{ $items->links() }}</div>
    </section>

    <section class="panel mt-6">
        <h2 class="section-title">Add Equipment</h2>
        <form class="mt-3" method="POST" action="{{ route('hardware.store') }}">
            @csrf
            <div class="grid gap-2 md:grid-cols-4">
                <input class="input" name="asset_tag" placeholder="Asset tag" required>
                <select class="input" name="type">
                    @foreach($types as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach
                </select>
                <input class="input" name="brand" placeholder="Brand">
                <input class="input" name="model" placeholder="Model">
                <input class="input" name="serial_number" placeholder="Serial number">
                <select class="input" name="department_id" required>
                    @foreach($departments as $department)<option value="{{ $department->id }}">{{ $department->name }}</option>@endforeach
                </select>
                <select class="input" name="assigned_to">
                    <option value="">Unassigned</option>
                    @foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach
                </select>
                <select class="input" name="condition">
                    @foreach($conditions as $condition)<option value="{{ $condition }}">{{ $condition }}</option>@endforeach
                </select>
                <select class="input" name="status">
                    @foreach($statuses as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach
                </select>
                <input class="input" type="date" name="purchase_date">
                <input class="input" name="notes" placeholder="Notes">
                <button class="btn-secondary" type="submit">Add Equipment</button>
            </div>
        </form>
    </section>
@endsection
