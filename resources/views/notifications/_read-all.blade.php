<form method="POST" action="{{ route('notifications.read-all') }}">
    @csrf
    <x-ui.button type="submit" size="md" variant="tertiary" icon="check">{{ __('job_activity.read_all') }}</x-ui.button>
</form>
