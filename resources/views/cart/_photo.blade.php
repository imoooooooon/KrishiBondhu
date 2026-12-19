{{-- A small photo of one cart line, or an icon when there is none. A hidden item's photo is private, so it shows the icon. --}}
@php
    $item = $line->item();
    $photo = $item->isOpenForOffers() ? ($item instanceof \App\Models\CropListing ? $item->coverPhoto?->url('thumb') : $item->photoUrl('thumb')) : null;
@endphp
<span class="cart-photo">
    @if ($photo)<img src="{{ $photo }}" alt="" width="64" height="64" loading="lazy">@else<x-ui.icon :name="$line->catalog() === \App\Models\Order::CATALOG_CROP ? 'wheat' : 'package'" />@endif
</span>
