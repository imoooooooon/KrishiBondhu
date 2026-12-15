{{--
    My complaints (route complaints.index). F22. Controller: ComplaintController@index.
    Only the complaints this person wrote, newest first. Nobody else's, even about their own job or group.
--}}
<x-layouts.app :title="__('My complaints')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/farm-jobs.css') }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('My complaints')" :subtitle="__('Problems you reported about a farm job or booking, and the administrators’ answers.')">
            <x-slot:breadcrumbs><a href="{{ route('jobs.index') }}">{{ __('Farm jobs') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>
                <x-ui.button size="md" variant="secondary" icon="badge-check" :href="route('bookings.index')">{{ __('My bookings') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($complaints->isEmpty())
            <x-ui.empty-state icon="message-square-warning" :title="__('You have not reported a problem')"
                :description="__('To report one, open the job, application or booking it is about and choose “Report a problem”.')">
                <x-ui.button size="md" variant="secondary" icon="badge-check" :href="route('bookings.index')">{{ __('My bookings') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            <div class="list-group">
                @foreach ($complaints as $complaint)
                    <x-ui.list-row icon="message-square-warning" :href="route('complaints.show', $complaint)"
                        :title="$complaint->subject"
                        :subtitle="$complaint->reference().' · '.$complaint->contextLabel().' · '.$complaint->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j M Y')">
                        @include('complaints._status')
                    </x-ui.list-row>
                @endforeach
            </div>

            {{ $complaints->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
