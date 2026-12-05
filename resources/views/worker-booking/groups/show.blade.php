{{--
    One worker group (route worker.groups.show). F21. Controller: WorkerGroupController@show.
    Leader: invite by mobile number, remove members, rename, delete. Invited worker: accept or decline.
    Member: leave. Removing someone never changes applications already sent (they keep their roster copy).
--}}
@use('App\Models\WorkerGroupMember')
<x-layouts.app :title="$group->name" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="$group->name" :subtitle="__('Leader: :leader', ['leader' => $group->leader->name])" class="job-text">
        <x-slot:breadcrumbs><a href="{{ route('worker.groups.index') }}">{{ __('My groups') }}</a></x-slot:breadcrumbs>
        @if ($isLeader)
            <x-slot:actions><x-ui.button size="md" variant="secondary" icon="pencil" :href="route('worker.groups.edit', $group)">{{ __('Rename') }}</x-ui.button></x-slot:actions>
        @endif
    </x-ui.page-header>

    @include('worker-booking._errors')

    <div class="stack stack-lg">
        @if ($myMembership && ! $myMembership->isActive())
            <x-ui.card class="stack">
                <x-slot:title>{{ __('You are invited to this group') }}</x-slot:title>
                <p>{{ __('If you accept, :leader can put you on the roster when applying for jobs and negotiate the wage for the group.', ['leader' => $group->leader->name]) }}</p>
                <div class="cluster">
                    <form method="POST" action="{{ route('worker.groups.membership.update', $group) }}">
                        @csrf
                        @method('PATCH')
                        <x-ui.button type="submit" size="md" icon="check">{{ __('Accept invitation') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('worker.groups.members.destroy', [$group, $myMembership]) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" size="md" variant="secondary" icon="x">{{ __('Decline') }}</x-ui.button>
                    </form>
                </div>
            </x-ui.card>
        @endif

        <x-ui.card class="stack">
            <x-slot:title>{{ __('Members') }}</x-slot:title>
            @if ($group->memberships->isEmpty())
                <p class="t-muted">{{ __('No one is invited yet.') }}</p>
            @else
                <div class="list-group">
                    @foreach ($group->memberships as $membership)
                        <x-ui.list-row icon="user" :title="$membership->worker->name"
                            :subtitle="$isLeader ? $membership->worker->phone : null">
                            @if ($membership->isActive())
                                <x-ui.badge tone="success" icon="circle-check">{{ __('Member') }}</x-ui.badge>
                            @else
                                <x-ui.badge tone="warning" icon="clock">{{ __('Invited') }}</x-ui.badge>
                            @endif
                            @if ($isLeader)
                                <form method="POST" action="{{ route('worker.groups.members.destroy', [$group, $membership]) }}"
                                    data-confirm="{{ __('Remove :name from the group?', ['name' => $membership->worker->name]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.button type="submit" size="sm" variant="tertiary" icon="x">{{ __('Remove') }}</x-ui.button>
                                </form>
                            @endif
                        </x-ui.list-row>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        @if ($isLeader)
            <x-ui.card class="stack">
                <x-slot:title>{{ __('Invite a worker') }}</x-slot:title>
                <form method="POST" action="{{ route('worker.groups.members.store', $group) }}" class="stack">
                    @csrf
                    <x-ui.field name="phone" type="tel" :label="__('Mobile number')" inputmode="tel" autocomplete="off" required
                        :hint="__('The number the worker uses to sign in to Krishi Bondhu. They must accept before they can be on a roster.')" />
                    <div><x-ui.button type="submit" size="md" icon="plus">{{ __('Send invitation') }}</x-ui.button></div>
                </form>
            </x-ui.card>

            <form method="POST" action="{{ route('worker.groups.destroy', $group) }}"
                data-confirm="{{ __('Delete this group? Applications already sent are not changed.') }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" size="md" variant="danger" icon="x">{{ __('Delete group') }}</x-ui.button>
            </form>
        @elseif ($myMembership && $myMembership->isActive())
            <form method="POST" action="{{ route('worker.groups.members.destroy', [$group, $myMembership]) }}"
                data-confirm="{{ __('Leave this group? Applications already sent are not changed.') }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" size="md" variant="danger" icon="log-out">{{ __('Leave group') }}</x-ui.button>
            </form>
        @endif
    </div>

    <x-slot:scripts><script src="{{ asset('js/farm-jobs.js') }}" defer></script></x-slot:scripts>
</x-layouts.app>
