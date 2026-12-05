{{--
    A row of special product cards (issue #71), used on the market prices page and a market's page.
    $specials: SpecialProducts with market. Each card links to the special product's public page.
    The contributor's name is never shown.
--}}
<div class="grid">
    @foreach ($specials as $special)
        <x-ui.media-card :href="route('special-products.show', $special)" :title="$special->title"
            :image="$special->photoUrl('thumb')" :image-alt="$special->product_name" icon="star"
            :badge="$special->isBreaking() ? __('Breaking') : null" badge-tone="danger">
            <x-slot:meta>
                <span>{{ $special->product_name }}</span>
                <span>{{ $special->market->displayName() }}</span>
                <span>{{ $special->seenOnForDisplay() }}</span>
            </x-slot:meta>
            <x-slot:footer><x-ui.price :amount="$special->unit_price" :unit="$special->unitLabel()" /></x-slot:footer>
        </x-ui.media-card>
    @endforeach
</div>
