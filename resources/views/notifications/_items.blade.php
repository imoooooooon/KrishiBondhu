<div class="list-group">
    @forelse ($updates as $update)
        <form method="POST" action="{{ route('notifications.read', $update->id) }}" class="alert-entry">
            @csrf
            @method('PATCH')
            <button type="submit" name="open" value="1" class="alert-entry__open">
                @if ($update->unread())
                    <x-ui.badge tone="info">{{ __('job_activity.unread') }}</x-ui.badge>
                @endif
                <strong>{{ __('job_activity.'.$update->data['event']) }}</strong>
                <span class="t-muted t-callout">{{ $update->data['context'] }} · {{ $update->created_at->diffForHumans() }}</span>
            </button>
            @if (! $preview && $update->unread())
                <x-ui.button type="submit" variant="tertiary" size="md" icon="check">{{ __('job_activity.read') }}</x-ui.button>
            @endif
        </form>
    @empty
        <x-ui.list-row icon="bell" :title="__('job_activity.empty')" />
    @endforelse
</div>
