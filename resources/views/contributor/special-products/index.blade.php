{{--
    "My special products" (route contributor.special-products.index, market price contributor role). Issue #71.
    Controller: Contributor\SpecialProductController@index. Only this contributor's own, latest first. Each can be
    corrected or withdrawn for SpecialProduct::CORRECTION_DAYS days. Withdrawn ones are hidden (kept in the database).
--}}
<x-layouts.app :title="__('My special products')">
    <div class="container">
        <x-ui.page-header :title="__('My special products')" :subtitle="__('Unusual products you saw at markets. Each is breaking news on the home page for :days days.', ['days' => \App\Models\SpecialProduct::BREAKING_DAYS])">
            <x-slot:breadcrumbs>
                <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('contributor.prices.index') }}">{{ __('My market prices') }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" icon="plus" :href="route('contributor.special-products.create')">{{ __('Record a special product') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($specials->isEmpty())
            <x-ui.empty-state icon="star" :title="__('You have not recorded any special products')" :description="__('A 30 kg hilsa, camel meat, a giant pumpkin: record the next unusual thing you see at a market.')">
                <x-ui.button size="md" icon="plus" :href="route('contributor.special-products.create')">{{ __('Record a special product') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <div class="table-wrap">
                <table class="table">
                    <caption class="visually-hidden">{{ __('Special products you recorded') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Day seen') }}</th>
                            <th scope="col">{{ __('Headline') }}</th>
                            <th scope="col">{{ __('Market') }}</th>
                            <th scope="col" class="num">{{ __('Price') }}</th>
                            <th scope="col"><span class="visually-hidden">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($specials as $special)
                            <tr>
                                <td class="t-num">
                                    {{ $special->seenOnForDisplay() }}
                                    @if ($special->isBreaking())<br><x-ui.badge tone="danger" icon="star">{{ __('Breaking') }}</x-ui.badge>@endif
                                </td>
                                <td>
                                    <a href="{{ route('special-products.show', $special) }}">{{ $special->title }}</a>
                                    <span class="t-caption t-muted"><br>{{ $special->product_name }}</span>
                                </td>
                                <td>{{ $special->market->label() }}</td>
                                <td class="num"><x-ui.price :amount="$special->unit_price" :unit="$special->unitLabel()" /></td>
                                <td>
                                    @if ($special->canStillChange())
                                        <x-ui.button size="sm" variant="tertiary" icon="pencil" :href="route('contributor.special-products.edit', $special)">{{ __('Edit') }}<span class="visually-hidden"> {{ $special->title }}</span></x-ui.button>
                                    @else
                                        <span class="t-caption t-muted">{{ __('Locked (history)') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $specials->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
