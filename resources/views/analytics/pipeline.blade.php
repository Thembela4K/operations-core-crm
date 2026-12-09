@extends('layouts.app')

@section('content')
    <div class="analytics-page">
        <header class="analytics-head">
            <div>
                <h1 class="page-title">Sales &amp; tender pipeline</h1>
                <p class="page-subtitle">What might land next, and what needs chasing now.</p>
            </div>
            @include('analytics.partials.filters')
        </header>

        <div class="analytics-kpis">
            @include('analytics.partials.kpi', ['label' => 'Open quoted value', 'value' => 'E'.number_format($data['openQuotedValue'], 2), 'note' => 'Sales quotations not yet won or lost · includes VAT', 'tone' => 'blue'])
            @include('analytics.partials.kpi', ['label' => 'Open tender budget', 'value' => 'E'.number_format($data['openTenderBudget'], 2), 'note' => 'Tender budgets, separate lane', 'tone' => 'cyan'])
            @include('analytics.partials.kpi', ['label' => 'Accepted quotations', 'value' => 'E'.number_format($data['won'], 2), 'note' => 'Accepted or converted', 'tone' => 'green'])
            @include('analytics.partials.kpi', ['label' => 'Closing in 14 days', 'value' => number_format($data['closingSoon']->count()), 'note' => 'Tenders with a closing date', 'tone' => 'orange'])
        </div>

        <div class="analytics-grid">
            <section class="panel analytics-panel analytics-panel--hero">
                <div class="panel-heading">
                    <h2 class="section-title">Sales quotations by stage</h2>
                    <span>Count and quoted value</span>
                </div>
                @include('analytics.partials.bars', ['title' => 'Sales quotations by stage', 'rows' => $data['quotationStages'], 'tone' => 'blue'])
                <p class="analytics-note">Open, withdrawn and lost stages are listed separately. Declined, rejected and expired quotations: E{{ number_format($data['lost'], 2) }}.</p>

                <h2 class="section-title mt-6">Tenders by stage</h2>
                <p class="analytics-note">Tender budget is not quoted value, and is never added to the quotation figures above.</p>
                @include('analytics.partials.bars', ['title' => 'Tenders by stage', 'rows' => $data['tenderStages'], 'tone' => 'cyan'])
            </section>

            <aside class="panel analytics-panel">
                <div class="panel-heading">
                    <h2 class="section-title">Chase list</h2>
                </div>

                <h3 class="analytics-subhead">Tender closing soon</h3>
                <ul class="analytics-list">
                    @forelse($data['closingSoon'] as $tender)
                        <li>
                            <span class="min-w-0">
                                <a class="link block truncate" href="{{ route('tender-proposals.show', $tender) }}">{{ $tender->title }}</a>
                                <small>Closes {{ $tender->closing_date?->format('d M Y') }}</small>
                            </span>
                        </li>
                    @empty
                        <li class="analytics-empty">No tenders closing in the next 14 days.</li>
                    @endforelse
                </ul>

                <h3 class="analytics-subhead">Awaiting approval</h3>
                <ul class="analytics-list">
                    @forelse($data['awaitingApproval'] as $quotation)
                        <li>
                            <span class="min-w-0">
                                <a class="link block truncate" href="{{ route('sales-quotations.show', $quotation) }}">{{ $quotation->quotation_number }}</a>
                                <small>{{ $quotation->client?->name }} · E{{ number_format((float) $quotation->total, 2) }}</small>
                            </span>
                        </li>
                    @empty
                        <li class="analytics-empty">Nothing awaiting approval.</li>
                    @endforelse
                </ul>

                <h3 class="analytics-subhead">Awaiting customer response</h3>
                <ul class="analytics-list">
                    @forelse($data['awaitingResponse'] as $quotation)
                        <li>
                            <span class="min-w-0">
                                <a class="link block truncate" href="{{ route('sales-quotations.show', $quotation) }}">{{ $quotation->quotation_number }}</a>
                                <small>{{ $quotation->client?->name }} · sent {{ $quotation->sent_at?->format('d M') ?? '—' }}</small>
                            </span>
                        </li>
                    @empty
                        <li class="analytics-empty">Nothing sent awaiting an answer.</li>
                    @endforelse
                </ul>
            </aside>
        </div>
    </div>
@endsection
