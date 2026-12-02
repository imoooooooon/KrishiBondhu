{{--
    409 Conflict (rendered by App\Exceptions\BulkRequestConflictException). F2 spec §16.
    The request changed after this page was opened (a new offer, a close, a selection, expiry or a changed lot),
    so nothing was saved. $bulkRequest: the latest request. $reason: what happened, in plain words.
--}}
<x-layouts.app :title="__('This request changed')" narrow>
    <x-ui.page-header :title="__('This request changed')">
        <x-slot:breadcrumbs><a href="{{ route('bulk-requests.index') }}">{{ __('Bulk requests') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    <x-ui.alert tone="warning" role="alert" class="mb-6" :title="__('Nothing was saved.')">{{ $reason }}</x-ui.alert>

    <div class="cluster">
        @can('view', $bulkRequest)
            <x-ui.button icon="arrow-right" :href="route('bulk-requests.show', $bulkRequest)">{{ __('Open the latest version') }}</x-ui.button>
        @endcan
        <x-ui.button variant="secondary" :href="route('bulk-requests.index')">{{ __('Back to bulk requests') }}</x-ui.button>
    </div>
</x-layouts.app>
