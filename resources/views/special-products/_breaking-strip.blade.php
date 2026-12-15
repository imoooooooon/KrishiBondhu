{{--
    "Special products right now" (issue #71): breaking special products as cards, on the market prices page and the
    crop marketplace. $specials: breaking SpecialProducts with market (may be empty: then nothing is shown).
--}}
@if (($specials ?? collect())->isNotEmpty())
    <section class="stack stack-sm mb-6" aria-labelledby="specials-title">
        <h2 class="t-title-3" id="specials-title">{{ __('Special products right now') }}</h2>
        <p class="t-callout t-muted">{{ __('Unusual products contributors saw at markets in the last :days days. Their prices are not normal market prices.', ['days' => \App\Models\SpecialProduct::BREAKING_DAYS]) }}</p>
        @include('special-products._cards')
    </section>
@endif
