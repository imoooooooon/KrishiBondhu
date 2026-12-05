{{--
    My groups (route worker.groups.index). F21. Controller: WorkerGroupController@index.
    Invitations waiting for an answer first, then groups I lead, then groups I am a member of.
--}}
<x-layouts.app :title="__('My groups')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <x-ui.page-header :title="__('My groups')" :subtitle="__('A group leader can apply for a job for several workers. Workers join a group only by accepting an invitation.')">
        <x-slot:breadcrumbs><a href="{{ route('worker.applications.index') }}">{{ __('My applications') }}</a></x-slot:breadcrumbs>
        <x-slot:actions><x-ui.button size="md" icon="plus" :href="route('worker.groups.create')">{{ __('Create a group') }}</x-ui.button></x-slot:actions>
    </x-ui.page-header>

    <div class="stack stack-lg">
        @if ($invitations->isNotEmpty())
            <section class="stack">
                <h2 class="t-title-3">{{ __('Invitations') }}</h2>
                <div class="list-group">
                    @foreach ($invitations as $membership)
                        <x-ui.list-row icon="bell" :href="route('worker.groups.show', $membership->group)" :title="$membership->group->name"
                            :subtitle="__('Invited by :leader', ['leader' => $membership->group->leader->name])">
                            <x-ui.badge tone="warning">{{ __('Waiting for your answer') }}</x-ui.badge>
                        </x-ui.list-row>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="stack">
            <h2 class="t-title-3">{{ __('Groups I lead') }}</h2>
            @if ($led->isEmpty())
                <x-ui.empty-state icon="users" :title="__('You do not lead a group')" :description="__('Create a group, invite workers, and apply for jobs together.')" />
            @else
                <div class="list-group">
                    @foreach ($led as $group)
                        <x-ui.list-row icon="users" :href="route('worker.groups.show', $group)" :title="$group->name"
                            :subtitle="trans_choice('{0} No members yet|{1} :count member|[2,*] :count members', $group->active_memberships_count, ['count' => $group->active_memberships_count])" />
                    @endforeach
                </div>
            @endif
        </section>

        @if ($joined->isNotEmpty())
            <section class="stack">
                <h2 class="t-title-3">{{ __('Groups I am in') }}</h2>
                <div class="list-group">
                    @foreach ($joined as $membership)
                        <x-ui.list-row icon="users" :href="route('worker.groups.show', $membership->group)" :title="$membership->group->name"
                            :subtitle="__('Leader: :leader', ['leader' => $membership->group->leader->name])" />
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</x-layouts.app>
