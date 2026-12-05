{{--
    409 Conflict (rendered by App\Exceptions\SpecialProductConflictException). Issue #71.
    The special product changed after this contributor opened the page, so nothing was saved.
    $special: the latest saved SpecialProduct. $submitted: the text fields sent (empty for a withdrawal).
--}}
<x-layouts.app :title="__('This special product changed')">
    <div class="container">
        <x-ui.page-header :title="__('This special product changed after you opened it')">
            <x-slot:breadcrumbs><a href="{{ route('contributor.special-products.index') }}">{{ __('My special products') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        <x-ui.alert tone="warning" role="alert" class="mb-6" :title="__('Your change was not saved.')">
            {{ __('It was changed in another tab or on another phone. Compare the two below, then open the latest page and try again.') }}
        </x-ui.alert>

        <div class="grid-2">
            <x-ui.card class="stack stack-sm">
                <h2 class="t-title-3">{{ __('Latest saved version') }}</h2>
                <p>{{ $special->title }}</p>
                <p>{{ $special->product_name }} — <x-ui.price :amount="$special->unit_price" :unit="$special->unitLabel()" /></p>
                @if ($special->story)<p class="t-callout">{{ $special->story }}</p>@endif
            </x-ui.card>
            <x-ui.card tone="surface" class="stack stack-sm">
                <h2 class="t-title-3">{{ __('What you sent') }}</h2>
                @if ($submitted === [])
                    <p class="t-callout t-muted">{{ __('You pressed Withdraw on an old copy of the page. No text was sent.') }}</p>
                @else
                    @if (is_scalar($submitted['title'] ?? null))<p>{{ $submitted['title'] }}</p>@endif
                    @if (is_scalar($submitted['product_name'] ?? null))<p>{{ $submitted['product_name'] }}</p>@endif
                    @if (is_scalar($submitted['unit_price'] ?? null))<p>{{ __('Price') }}: ৳ {{ $submitted['unit_price'] }}</p>@endif
                    @if (is_scalar($submitted['story'] ?? null) && $submitted['story'] !== '')<p class="t-callout">{{ $submitted['story'] }}</p>@endif
                @endif
            </x-ui.card>
        </div>

        <div class="cluster mt-8">
            @if ($special->canStillChange())
                <x-ui.button icon="pencil" :href="route('contributor.special-products.edit', $special)">{{ __('Open the latest version') }}</x-ui.button>
            @endif
            <x-ui.button variant="secondary" :href="route('contributor.special-products.index')">{{ __('Back to my special products') }}</x-ui.button>
        </div>
    </div>
</x-layouts.app>
