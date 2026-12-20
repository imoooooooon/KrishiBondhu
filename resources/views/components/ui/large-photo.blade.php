{{--
    The large photo on a detail page. In low-data mode (F24) it loads the small copy and adds a link to the full photo.
    <x-ui.large-photo :src="$cattle->photoUrl('display')" :small-src="$cattle->photoUrl('thumb')" alt="..." width="1600" height="900" />
    Without small-src (the guidance photos keep no small copy), low-data mode shows only the link, and nothing is downloaded.
    Other attributes go to the <img>. Keep the full photo's width and height: they reserve the same space for both sizes.
--}}
@props(['src', 'smallSrc' => null])
@php $lowData = (bool) auth()->user()?->low_data_mode; @endphp
@if (! $lowData)
    <img src="{{ $src }}" {{ $attributes }}>
@else
    @if ($smallSrc)<img src="{{ $smallSrc }}" {{ $attributes }}>@endif
    <p class="mt-2">
        <x-ui.button size="sm" variant="secondary" icon="image" :href="$src" data-full-photo>{{ $smallSrc ? __('Show the full photo') : __('Show the photo') }}</x-ui.button>
    </p>
@endif
