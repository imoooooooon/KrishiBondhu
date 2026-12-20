<x-ui.icon-button icon="bell" :label="__('Notifications')" :badge="$badge" class="alerts-trigger" popovertarget="job-alerts" />
<x-ui.icon-button icon="bell" :label="__('Notifications')" :badge="$badge" class="alerts-fallback" :href="route('notifications.index')" />
<section popover id="job-alerts" class="alerts-panel" aria-labelledby="alerts-heading">
    <div class="cluster cluster--between mb-4">
        <h2 id="alerts-heading" class="t-title-3">{{ __('Notifications') }}</h2>
        @if ($badge)
            @include('notifications._read-all')
        @endif
    </div>
    @include('notifications._items', ['preview' => true])
    <div class="stack stack-sm mt-4">
        <x-ui.button size="md" :href="route('notifications.index')">{{ __('job_activity.all') }}</x-ui.button>
        <x-ui.button size="md" variant="secondary" :href="route('reminders.index')">{{ __('Follow-up Reminders') }}</x-ui.button>
    </div>
</section>
