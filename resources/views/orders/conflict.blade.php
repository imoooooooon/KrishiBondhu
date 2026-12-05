{{--
    409 Conflict (rendered by App\Exceptions\OrderConflictException). F5 spec §16.
    The order changed after this page was opened (for example the buyer cancelled while the seller started processing),
    so nothing was saved. $order: the latest order. $reason: what happened, in plain words.
--}}
<x-layouts.app :title="__('This order changed')" narrow>
    <x-ui.page-header :title="__('This order changed')" />

    <x-ui.alert tone="warning" role="alert" class="mb-6" :title="__('Nothing was saved.')">{{ $reason }}</x-ui.alert>
    <p class="t-callout mb-6">{{ __('Current status: :status', ['status' => $order->statusLabel()]) }}</p>

    <div class="cluster">
        <x-ui.button icon="arrow-right" :href="$order->urlFor(auth()->user())">{{ __('Open the order') }}</x-ui.button>
    </div>
</x-layouts.app>
