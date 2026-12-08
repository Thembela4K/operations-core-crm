@php
    $rows = collect($chartRows);
    $sharedMax = (float) $rows
        ->flatMap(fn ($row) => array_values(array_intersect_key($row['values'], $chartSeries)))
        ->max();
    $grouped = count($chartSeries) > 1;
    $formatBarValue = ($chartCurrency ?? false)
        ? fn ($value) => 'E'.number_format($value, 2)
        : fn ($value) => number_format($value);
@endphp

<ul class="bar-stack {{ $grouped ? 'report-grouped-bars' : '' }}" role="list" aria-label="{{ $chartLabel }}">
    @foreach($rows as $row)
        <li class="{{ $grouped ? 'space-y-2' : '' }}">
            @if($grouped)
                <p class="chart-label wrap-anywhere">{{ $row['label'] }}</p>
            @endif
            @foreach($chartSeries as $key => $series)
                @php
                    $value = (float) ($row['values'][$key] ?? 0);
                    $width = $sharedMax > 0 ? max(0, $value) / $sharedMax * 100 : 0;
                @endphp
                <div class="bar-row">
                    <div class="bar-row-meta">
                        <span class="overflow-visible whitespace-normal wrap-anywhere">{{ $grouped ? $series['label'] : $row['label'] }}</span>
                        <strong class="shrink-0 whitespace-nowrap tabular-nums">{{ $formatBarValue($value) }}</strong>
                    </div>
                    <div class="bar-track" aria-hidden="true">
                        <i class="{{ $row['class'] ?? $series['class'] }}" style="width: {{ $width }}%"></i>
                    </div>
                </div>
            @endforeach
        </li>
    @endforeach
</ul>
