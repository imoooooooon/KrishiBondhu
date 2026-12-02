{{-- F3: a negotiation's state as text and icon, never colour alone, from the viewer's side. $offer, $viewer. --}}
@switch($offer->effectiveStatus())
    @case(\App\Models\PriceOffer::STATUS_AGREED)
        <x-ui.badge tone="success" icon="circle-check">{{ __('Agreed') }}</x-ui.badge>
        @break
    @case(\App\Models\PriceOffer::STATUS_DECLINED)
        <x-ui.badge icon="x">{{ __('Declined') }}</x-ui.badge>
        @break
    @case(\App\Models\PriceOffer::STATUS_WITHDRAWN)
        <x-ui.badge icon="arrow-left">{{ __('Withdrawn') }}</x-ui.badge>
        @break
    @case(\App\Models\PriceOffer::STATUS_UNAVAILABLE)
        <x-ui.badge tone="warning" icon="triangle-alert">{{ __('Unavailable') }}</x-ui.badge>
        @break
    @default
        @if ($offer->isTurnOf($viewer))
            <x-ui.badge tone="info" icon="bell">{{ __('Your turn') }}</x-ui.badge>
        @else
            <x-ui.badge icon="clock">{{ $offer->statusLabel($viewer) }}</x-ui.badge>
        @endif
@endswitch
