@php
    $money = fn ($value) => ($value < 0 ? '−' : '').'E'.number_format(abs($value), 2);
    $label = ['receipts' => 'Cash collected', 'expenses' => 'Recorded expenses', 'difference' => 'Difference'];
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
        <h2 class="section-title" id="director-finance-heading">Cash collected vs recorded expenses</h2>
        <span title="{{ $directorTrend['currentRange'] }} vs {{ $directorTrend['priorRange'] }}">{{ $directorTrend['bucket'] }}</span>
    </div>
    <form method="GET" action="{{ route('dashboard') }}" class="mt-4 flex flex-wrap gap-2" aria-label="Director finance period">
        @foreach($directorTrend['options'] as $value => $option)
            <button class="{{ $directorTrend['range'] === $value ? 'btn-primary' : 'btn-secondary' }}" type="submit"
                    name="finance_range" value="{{ $value }}" aria-pressed="{{ $directorTrend['range'] === $value ? 'true' : 'false' }}">{{ $option }}</button>
        @endforeach
    </form>

    <dl class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
        @foreach($label as $key => $name)
            @php($delta = round($directorTrend['current'][$key] - $directorTrend['prior'][$key], 2))
            <div class="min-w-0 border-t border-neutral-200 pt-2 {{ $key === 'difference' ? 'col-span-2 sm:col-span-1' : '' }}">
                <dt class="flex items-center gap-2 text-sm font-semibold">
                    @if(isset($series[$key]))<i class="dashboard-line-key {{ $series[$key] }}" aria-hidden="true"></i>@endif
                    {{ $name }}
                </dt>
                <dd class="mt-1 break-words text-xl font-semibold tabular-nums">{{ $money($directorTrend['current'][$key]) }}</dd>
                <dd class="text-xs text-neutral-600">
                    @if(! $directorTrend['hasPriorRecords'])
                        No recorded activity in the previous period
                    @elseif($delta === 0.0)
                        {{ $directorTrend['current'][$key] == 0 ? 'E0.00 in both periods' : 'Same as previous period' }}
                    @else
                        {{ $delta > 0 ? 'Up' : 'Down' }} {{ $money(abs($delta)) }} from {{ $money($directorTrend['prior'][$key]) }}
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>

    @if($directorTrend['active'])
        <figure class="dashboard-line-chart mt-5" aria-label="Line chart comparing cash collected and recorded expenses">
            <div class="dashboard-line-axis text-xs tabular-nums text-neutral-600" aria-hidden="true">
                @foreach([0, .25, .5, .75, 1] as $tick)
                    @php($amount = $directorTrend['upper'] - ($directorTrend['upper'] - $directorTrend['lower']) * $tick)
                    <span style="top:{{ $tick * 100 }}%">{{ number_format($amount, abs($amount - round($amount)) > .001 ? 2 : 0) }}</span>
                @endforeach
            </div>
            <div class="dashboard-line-plot" aria-hidden="true">
                <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                    @if($directorTrend['lower'] < 0 && $directorTrend['upper'] > 0)
                        <line class="dashboard-zero-line" x1="0" x2="100" y1="{{ $offsetY(0) }}" y2="{{ $offsetY(0) }}" vector-effect="non-scaling-stroke" />
                    @endif
                    @foreach($series as $key => $color)
                        <path class="{{ $color }}" fill="none" vector-effect="non-scaling-stroke" stroke-linejoin="round" stroke-linecap="round"
                              d="{{ $curve($key) }}" />
                    @endforeach
                </svg>
                @foreach($directorTrend['points'] as $index => $point)
                    @foreach($series as $key => $color)
                        <span class="dashboard-line-point {{ $color }}" style="left:{{ $offsetX($index) }}%;top:{{ $offsetY($point[$key]) }}%"></span>
                    @endforeach
                    <span class="dashboard-line-date text-xs text-neutral-600" style="left:{{ $offsetX($index) }}%">
                        @if($directorTrend['range'] !== '12m' || $index % 3 === 0 || $loop->last)
                            <span class="sm:hidden">{{ $point['shortLabel'] }}</span>
                        @endif
                        <span class="hidden sm:inline">{{ $point['label'] }}</span>
                    </span>
                @endforeach
            </div>
        </figure>
        <p class="mt-4 text-sm text-neutral-600">
            @if($directorTrend['undercovered'])
                Recorded expenses exceeded collections in {{ $directorTrend['undercovered'] }} of {{ count($directorTrend['points']) }} intervals.
            @else
                Collections met or exceeded recorded expenses in every interval.
            @endif
        </p>
    @else
        <p class="empty mt-4">No collected cash or recorded expenses in this period. Try another range or open the finance registers.</p>
    @endif

    <p class="mt-2 text-sm text-neutral-600">
        Invoiced sales were <strong>{{ $money($directorTrend['current']['billed']) }}</strong> by issue date
        @if($directorTrend['hasPriorRecords'])
            (previously {{ $money($directorTrend['prior']['billed']) }})
        @endif
    </p>
    <details class="mt-3">
        <summary class="link cursor-pointer text-sm">Exact values and how these figures are counted</summary>
        <p class="mt-2 text-sm text-neutral-600">
            Cash collected uses invoice payments by payment date, including collections on older invoices. Draft and cancelled invoices are excluded.
            Recorded expenses include Recorded and Paid entries by expense date. An expense date can differ from when it was paid.
            Purchase records, payroll and requisitions are excluded as separate sources to avoid counting the same spending twice.
            The difference is cash collected minus recorded expenses. Bank cash flow and profit require separate reporting.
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
