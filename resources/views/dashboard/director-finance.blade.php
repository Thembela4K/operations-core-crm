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

    <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach($label as $key => $name)
            @php
                $delta = round($directorTrend['current'][$key] - $directorTrend['prior'][$key], 2);
            @endphp
            <div class="min-w-0 border-t border-neutral-200 pt-2 {{ $key === 'difference' ? 'col-span-2 sm:col-span-1' : '' }}">
                <dt class="flex items-center gap-2 text-sm font-semibold">
                    @if(isset($series[$key]))<i class="dashboard-line-key {{ $series[$key] }}" aria-hidden="true"></i>@endif
                    {{ $name }}
                </dt>
                <dd class="mt-1 break-words text-xl font-semibold tabular-nums">{{ $money($directorTrend['current'][$key]) }}</dd>
            </div>
        @endforeach
    </dl>

    @if($directorTrend['active'])
        @php
            // Expenses only: a clean bar per interval, sharing one axis.
            $barMax = max(1, collect($directorTrend['points'])->max('expenses'));
            $barTotal = collect($directorTrend['points'])->sum('expenses');
        @endphp
        <figure class="expense-bars mt-5" aria-label="Recorded expenses by interval">
            <div class="expense-bars__head">
                <span class="text-xs uppercase tracking-wide text-neutral-500">Recorded expenses</span>
                <span class="text-sm font-semibold tabular-nums">{{ $money($barTotal) }}</span>
            </div>
            <div class="expense-bars__plot">
                @foreach($directorTrend['points'] as $point)
                    @php
                        $height = $barMax > 0 ? max(1.5, $point['expenses'] / $barMax * 100) : 0;
                    @endphp
                    <div class="expense-bars__col">
                        <span class="expense-bars__value text-xs tabular-nums">{{ $point['expenses'] > 0 ? number_format($point['expenses'], 0) : '—' }}</span>
                        <div class="expense-bars__track">
                            <div class="expense-bars__bar" style="height: {{ $height }}%" title="{{ $point['range'] }}: {{ $money($point['expenses']) }}"></div>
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
        <summary class="link cursor-pointer text-sm">Exact values and how these figures are counted</summary>
        <p class="mt-2 text-sm text-neutral-600">
            Revenue is invoice payments recorded by payment date, including payments on older invoices. Draft and cancelled invoices are excluded.
            Recorded expenses include Recorded and Paid entries by expense date. An expense date can differ from when it was paid.
            Purchase records, payroll and requisitions are excluded as separate sources to avoid counting the same spending twice.
            The difference is revenue minus recorded expenses. Bank cash flow and profit require separate reporting.
        </p>
        <div class="dashboard-table mt-3" tabindex="0" role="region" aria-label="Exact director finance values">
            <table class="data-table">
                <thead><tr><th scope="col">Period</th>@foreach($label as $name)<th scope="col" class="text-right">{{ $name }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($directorTrend['points'] as $point)
                        <tr>
                            <th scope="row">{{ $point['range'] }}</th>
                            <td class="text-right tabular-nums">{{ $money($point['receipts']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($point['expenses']) }}</td>
                            <td class="text-right tabular-nums">{{ $money($point['receipts'] - $point['expenses']) }}</td>
                        </tr>
                    @endforeach
                    @foreach(['current' => 'Selected period', 'prior' => 'Previous period'] as $key => $name)
                        <tr><th scope="row">{{ $name }}</th>
                            @foreach($label as $metric => $description)<td class="text-right font-semibold tabular-nums">{{ $money($directorTrend[$key][$metric]) }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    <div class="mt-3 flex flex-wrap gap-x-4 gap-y-2 text-sm">
        <a class="link" href="{{ route('reports.index') }}">Open Company Reports</a>
        <a class="link" href="{{ route('expenses.index') }}">Open expense register</a>
    </div>
</section>
