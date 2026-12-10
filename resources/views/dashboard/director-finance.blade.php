@php
    $money = fn ($value) => ($value < 0 ? '−' : '').'E'.number_format(abs($value), 2);
    $label = ['receipts' => 'Revenue', 'expenses' => 'Recorded expenses', 'difference' => 'Difference'];
    $series = ['receipts' => 'dashboard-line-receipts', 'expenses' => 'dashboard-line-expenses'];
    $offsetX = fn ($index) => $index * 100 / (count($directorTrend['points']) - 1);
    $offsetY = fn ($value) => ($directorTrend['upper'] - $value) * 100 / ($directorTrend['upper'] - $directorTrend['lower']);
    $curve = function (string $key) use ($directorTrend, $offsetX, $offsetY): string {
        $points = collect($directorTrend['points'])->values();

        if ($points->count() < 2) {
            return '';
        }

        $coords = $points->map(fn ($point, $index) => [$offsetX($index), $offsetY($point[$key])])->all();
        $path = 'M '.$coords[0][0].','.$coords[0][1];

        for ($i = 0; $i < count($coords) - 1; $i++) {
            [$x0, $y0] = $coords[$i];
            [$x1, $y1] = $coords[$i + 1];
            $mid = ($x0 + $x1) / 2;
            $path .= ' C '.$mid.','.$y0.' '.$mid.','.$y1.' '.$x1.','.$y1;
        }

        return $path;
    };
@endphp

<section class="panel chart-panel" aria-labelledby="director-finance-heading">
    <div class="panel-heading">
        <h2 class="section-title" id="director-finance-heading">Recorded expenses</h2>
        <span title="{{ $directorTrend['currentRange'] }} vs {{ $directorTrend['priorRange'] }}">{{ $directorTrend['bucket'] }}</span>
    </div>
    <form method="GET" action="{{ route('dashboard') }}" class="mt-4 flex flex-wrap items-end gap-3" aria-label="Director finance period">
        <label class="w-44">
            <span class="label">Specific month</span>
            <input class="input" type="month" name="finance_month"
                   value="{{ $directorTrend['range'] === 'custom' ? '' : ($directorTrend['range'] === '6m' ? '' : '') }}">
        </label>
        <label class="w-36">
            <span class="label">From</span>
            <input class="input" type="date" name="finance_from" value="{{ request('finance_from') }}">
        </label>
        <label class="w-36">
            <span class="label">To</span>
            <input class="input" type="date" name="finance_to" value="{{ request('finance_to') }}">
        </label>
        <button class="btn-secondary" type="submit">Apply</button>
    </form>

    @if($directorTrend['active'])
        @php
            // Expense bars, split by expense type and painted in warm tones.
            // Wide steps between neighbours so the slices read apart: deep
            // maroon, bright red, orange, amber, yellow, then dark brown.
            $warm = ['#7f1d1d', '#ef4444', '#f97316', '#fbbf24', '#fde047', '#78350f', '#ec4899', '#a16207'];
            $categories = $directorTrend['categories'] ?? [];
            $palette = [];
            foreach (array_values($categories) as $index => $category) {
                $palette[$category] = $warm[$index % count($warm)];
            }
            $stackMax = max(1, collect($directorTrend['points'])->max('expenses'));
            $barTotal = collect($directorTrend['points'])->sum('expenses');
        @endphp
        <figure class="expense-bars mt-5" aria-label="Recorded expenses by type and interval">
            <div class="expense-bars__head">
                <span class="text-xs uppercase tracking-wide text-neutral-500">Recorded expenses by type</span>
                <span class="text-sm font-semibold tabular-nums">{{ $money($barTotal) }}</span>
            </div>

            @if(! empty($categories))
                <ul class="expense-bars__legend mt-2">
                    @foreach($categories as $category)
                        <li><i style="background: {{ $palette[$category] }}"></i>{{ $category }}</li>
                    @endforeach
                </ul>
            @endif

            <div class="expense-bars__plot">
                @foreach($directorTrend['points'] as $point)
                    @php
                        $total = (float) $point['expenses'];
                        $height = $stackMax > 0 ? max($total > 0 ? 1.5 : 0, $total / $stackMax * 100) : 0;
                    @endphp
                    <div class="expense-bars__col">
                        <span class="expense-bars__value text-xs tabular-nums">{{ $total > 0 ? number_format($total, 0) : '—' }}</span>
                        <div class="expense-bars__track">
                            <div class="expense-bars__bar expense-bars__bar--stack" style="height: {{ $height }}%" title="{{ $point['range'] }}: {{ $money($total) }}">
                                @foreach($categories as $category)
                                    @php
                                        $amount = (float) ($point['by_category'][$category] ?? 0);
                                        $share = $total > 0 ? $amount / $total * 100 : 0;
                                    @endphp
                                    @if($amount > 0)
                                        <span class="expense-bars__slice"
                                              style="height: {{ $share }}%; background: {{ $palette[$category] }}"
                                              title="{{ $category }}: {{ $money($amount) }}"></span>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                        <span class="expense-bars__label text-xs text-neutral-600">
                            <span class="sm:hidden">{{ $point['shortLabel'] }}</span>
                            <span class="hidden sm:inline">{{ $point['label'] }}</span>
                        </span>
                    </div>
                @endforeach
            </div>
        </figure>
    @else
        <p class="empty mt-4">No recorded expenses in this period. Try another range or open the expense register.</p>
    @endif

    <details class="mt-3">
        <summary class="link cursor-pointer text-sm">Exact values and how they are counted</summary>
        <p class="mt-2 text-sm text-neutral-600">
            Recorded expenses are Recorded and Paid entries counted by expense date, which can differ from when they were paid.
            Purchase records, payroll and requisitions are separate sources and are excluded here so the same spending is not counted twice.
        </p>
        <div class="dashboard-table mt-3" tabindex="0" role="region" aria-label="Exact recorded expenses">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Period</th>
                        @foreach($directorTrend['categories'] as $category)
                            <th scope="col" class="text-right">{{ $category }}</th>
                        @endforeach
                        <th scope="col" class="text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($directorTrend['points'] as $point)
                        <tr>
                            <th scope="row">{{ $point['range'] }}</th>
                            @foreach($directorTrend['categories'] as $category)
                                <td class="text-right tabular-nums">{{ $money($point['by_category'][$category] ?? 0) }}</td>
                            @endforeach
                            <td class="text-right font-semibold tabular-nums">{{ $money($point['expenses']) }}</td>
                        </tr>
                    @endforeach
                    <tr>
                        <th scope="row">Selected period</th>
                        @foreach($directorTrend['categories'] as $category)
                            <td class="text-right tabular-nums">{{ $money(collect($directorTrend['points'])->sum(fn ($p) => $p['by_category'][$category] ?? 0)) }}</td>
                        @endforeach
                        <td class="text-right font-semibold tabular-nums">{{ $money($directorTrend['current']['expenses']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </details>
    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm">
        <a class="link" href="{{ route('reports.index') }}">Open Company Reports</a>
        <a class="link" href="{{ route('expenses.index') }}">Open expense register</a>
    </div>
</section>
