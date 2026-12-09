{{--
    One figure that needs attention on a dashboard: icon, number, label, a short caption, and where to act.
    <x-ui.metric-card icon="hand-coins" :value="3" :label="__('Negotiations waiting for you')"
        :caption="__('Nothing is waiting for your answer.')" :href="route('negotiations.index')" tone="accent" />
    tone: neutral (default) · accent · harvest · earth. A zero value is shown quietly. The value is shown in
    Bangla digits on Bangla pages. Cards in a row stretch to share it, so one card or four both fill the row.
--}}
@props(['icon', 'value', 'label', 'caption' => null, 'href' => null, 'tone' => 'neutral'])
@php
    $tag = $href ? 'a' : 'div';
    $number = is_numeric($value) ? \App\Models\CropListing::localiseDigits((string) $value) : $value;
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['metric', 'metric--'.$tone => $tone !== 'neutral']) }}>
    <span class="metric__icon"><x-ui.icon :name="$icon" /></span>
    <span class="metric__body">
        <span class="metric__value @if ((string) $value === '0') metric__value--quiet @endif">{{ $number }}</span>
        <span class="metric__label">{{ $label }}</span>
        @if ($caption)<span class="metric__caption">{{ $caption }}</span>@endif
    </span>
    @if ($href)<x-ui.icon name="arrow-right" size="18" class="metric__more" />@endif
</{{ $tag }}>
