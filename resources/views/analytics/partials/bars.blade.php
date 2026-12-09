{{-- $rows: [ ['label' => 'Draft', 'count' => 3, 'value' => 1200], ... ] --}}
@php($maxCount = max(1, collect($rows)->max('count')))
<div class="analytics-bars" role="table" aria-label="{{ $title ?? 'Stage breakdown' }}">
    @foreach($rows as $row)
        <div class="analytics-bar-row" role="row">
            <span class="analytics-bar-label" role="cell">{{ $row['label'] }}</span>
            <span class="analytics-bar-track" role="cell">
                <span class="analytics-bar-fill analytics-bar-fill--{{ $tone ?? 'blue' }}" style="width: {{ max(2, round(($row['count'] / $maxCount) * 100, 1)) }}%">
                    <title>{{ $row['label'] }}: {{ $row['count'] }} record(s), {{ isset($row['value']) ? 'E'.number_format((float) $row['value'], 2) : '' }}</title>
                </span>
            </span>
            <span class="analytics-bar-value" role="cell">
                {{ number_format($row['count']) }}
                @isset($row['value'])
                    <small>E{{ number_format((float) $row['value'], 2) }}</small>
                @endisset
            </span>
        </div>
    @endforeach
</div>
