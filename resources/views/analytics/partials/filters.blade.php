<form method="GET" class="analytics-filters" aria-label="Analytics period">
    <label>
        <span class="label">From</span>
        <input class="input" type="date" name="from" value="{{ $from->toDateString() }}">
    </label>
    <label>
        <span class="label">To</span>
        <input class="input" type="date" name="to" value="{{ $to->toDateString() }}">
    </label>
    @isset($departments)
        <label>
            <span class="label">Department</span>
            <select class="input" name="department_id">
                <option value="">All departments</option>
                @foreach($departments as $department)
                    <option value="{{ $department->id }}" @selected(($departmentId ?? 0) === $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
        </label>
    @endisset
    <button class="btn-secondary" type="submit">Apply</button>
</form>
