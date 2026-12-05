{{-- F12: the "Markets that trade" filter found no market. $group is the product group code. --}}
<x-ui.empty-state icon="store" :title="__('No market with :group prices', ['group' => \App\Models\MarketPrice::groupLabels()[$group]])"
    :description="__('No market has :group prices recorded in the last 30 days. A market may still trade them: prices appear here once a market price contributor records them.', ['group' => \App\Models\MarketPrice::groupLabels()[$group]])">
    <x-ui.button size="md" variant="secondary" :href="request()->fullUrlWithoutQuery(['group'])">{{ __('Show all markets') }}</x-ui.button>
</x-ui.empty-state>
