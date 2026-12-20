{{--
    My bookings (route bookings.index). F21. Controller: BookingController@index.
    Bookings I am part of: as the farmer, the applicant or group leader, or a booked worker.
--}}
<x-layouts.app :title="__('My bookings')">
    <div class="container">
        <x-ui.page-header :title="__('My bookings')" :subtitle="__('Confirmed bookings with their agreed wage.')">
            <x-slot:breadcrumbs><a href="{{ route('jobs.index') }}">{{ __('Farm jobs') }}</a></x-slot:breadcrumbs>
        </x-ui.page-header>

        @if ($bookings->isEmpty())
            <x-ui.empty-state icon="badge-check" :title="__('No bookings yet')" :description="__('A booking appears here when a farmer confirms an application with an agreed wage.')" />
        @else
            <div class="list-group">
                @foreach ($bookings as $booking)
                    <x-ui.list-row icon="badge-check" :href="route('bookings.show', $booking)" :title="$booking->job->title"
                        :subtitle="$booking->reference().' · '.$booking->work_date->translatedFormat('j M Y').' · '.trans_choice('{1} :count worker|[2,*] :count workers', $booking->headcount, ['count' => $booking->headcount])">
                        <x-ui.badge :tone="$booking->statusTone()">{{ $booking->statusLabel() }}</x-ui.badge>
                    </x-ui.list-row>
                @endforeach
            </div>

            {{ $bookings->links('partials.pagination') }}
        @endif
    </div>
</x-layouts.app>
