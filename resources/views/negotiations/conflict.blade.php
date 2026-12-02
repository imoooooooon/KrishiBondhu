{{--
    409 Conflict (rendered by App\Exceptions\NegotiationConflictException). F3 spec §16.
    The negotiation changed after this page was opened, the form was already used, or the item's terms changed,
    so nothing new was saved. $offer: the latest thread. $reason: what happened, in plain words.
--}}
<x-layouts.app :title="__('This offer has changed')" narrow>
    <x-ui.page-header :title="__('This offer has changed')">
        <x-slot:breadcrumbs><a href="{{ route('negotiations.index') }}">{{ __('My negotiations') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    <x-ui.alert tone="warning" role="alert" class="mb-6" :title="__('Nothing new was saved.')">{{ $reason }}</x-ui.alert>

    <div class="cluster">
        @can('view', $offer)
            <x-ui.button icon="arrow-right" :href="route('negotiations.show', $offer)">{{ __('Review the latest proposal') }}</x-ui.button>
        @endcan
        <x-ui.button variant="secondary" :href="route('negotiations.index')">{{ __('My negotiations') }}</x-ui.button>
    </div>
</x-layouts.app>
