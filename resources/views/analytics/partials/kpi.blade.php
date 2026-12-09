{{-- $label, $value, $note, $tone (blue|cyan|orange|green), $exact --}}
<section class="analytics-kpi analytics-kpi--{{ $tone ?? 'blue' }}">
    <span class="analytics-kpi__label">{{ $label }}</span>
    <strong class="analytics-kpi__value">{{ $value }}</strong>
    @if(! empty($note))
        <span class="analytics-kpi__note">{{ $note }}</span>
    @endif
</section>
