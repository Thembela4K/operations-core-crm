@php
    /* $series: [ ['label' => 'Revenue', 'color' => 'blue', 'values' => [..]], ... ]
       $labels: bucket labels. Values are converted to SVG coordinates. */
    $allValues = collect($series)->flatMap(fn ($s) => $s['values'])->push(0);
    $rawMax = (float) $allValues->max();
    // Round the top of the axis so the gridlines read as real money.
    $magnitude = $rawMax > 0 ? 10 ** floor(log10($rawMax)) : 1;
    $max = max(1, ceil($rawMax / ($magnitude / 2)) * ($magnitude / 2));
    $count = max(1, count($labels) - 1);
    $pointsFor = function (array $values) use ($count, $max): array {
        return collect($values)->values()->map(fn ($value, $index) => [
            'x' => $count === 0 ? 0 : $index * 100 / $count,
            'y' => 100 - ((float) $value / $max * 100),
        ])->all();
    };
    $pathFor = function (array $values) use ($pointsFor): string {
        $points = $pointsFor($values);
        if (count($points) < 2) {
            return '';
        }
        $path = 'M '.round($points[0]['x'], 2).','.round($points[0]['y'], 2);
        for ($i = 0; $i < count($points) - 1; $i++) {
            $mid = ($points[$i]['x'] + $points[$i + 1]['x']) / 2;
            $path .= ' C '.round($mid, 2).','.round($points[$i]['y'], 2).' '.round($mid, 2).','.round($points[$i + 1]['y'], 2).' '.round($points[$i + 1]['x'], 2).','.round($points[$i + 1]['y'], 2);
        }
        return $path;
    };
@endphp

<figure class="analytics-chart{{ ($single ?? false) ? ' analytics-chart--single' : '' }}" aria-label="{{ $title ?? 'Trend chart' }}">
    <div class="analytics-chart__legend">
        @foreach($series as $line)
            <span class="analytics-legend"><i class="analytics-key analytics-key--{{ $line['color'] }}"></i>{{ $line['label'] }}</span>
        @endforeach
    </div>

    <div class="analytics-chart__body">
        <div class="analytics-chart__yaxis" aria-hidden="true">
            @foreach([1, 0.75, 0.5, 0.25, 0] as $tick)
                <span>{{ $max * $tick >= 1000 ? 'E'.number_format($max * $tick / 1000, 1).'k' : 'E'.number_format($max * $tick, 0) }}</span>
            @endforeach
        </div>
        <div class="analytics-chart__plot">
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" role="img">
            @foreach([0, 25, 50, 75, 100] as $grid)
                <line class="analytics-grid" x1="0" x2="100" y1="{{ $grid }}" y2="{{ $grid }}" vector-effect="non-scaling-stroke" />
            @endforeach
            @foreach($series as $line)
                <path class="analytics-line analytics-line--{{ $line['color'] }}" d="{{ $pathFor($line['values']) }}" vector-effect="non-scaling-stroke" fill="none" />
                @foreach($pointsFor($line['values']) as $index => $point)
                    <circle class="analytics-dot analytics-dot--{{ $line['color'] }}" cx="{{ round($point['x'], 2) }}" cy="{{ round($point['y'], 2) }}" r="1.1" vector-effect="non-scaling-stroke">
                        <title>{{ $line['label'] }} · {{ $labels[$index] ?? '' }}: E{{ number_format((float) $line['values'][$index], 2) }}</title>
                    </circle>
                @endforeach
            @endforeach
        </svg>
        </div>
    </div>

    <div class="analytics-chart__axis">
        @foreach($labels as $label)
            <span>{{ $label }}</span>
        @endforeach
    </div>

    <table class="visually-hidden">
        <caption>{{ $title ?? 'Chart data' }}</caption>
        <thead><tr><th>Bucket</th>@foreach($series as $line)<th>{{ $line['label'] }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach($labels as $index => $label)
                <tr><td>{{ $label }}</td>@foreach($series as $line)<td>{{ number_format((float) ($line['values'][$index] ?? 0), 2) }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
</figure>
