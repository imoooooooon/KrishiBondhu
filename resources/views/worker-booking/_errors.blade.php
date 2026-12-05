{{--
    Error summary for F21 forms. Rule failures from WorkerBookingService (a stale offer, a full job, a duplicate
    application ...) are not tied to one field, so every message is listed here. $title: what did not happen.
--}}
@if ($errors->any())
    <x-ui.alert tone="danger" role="alert" class="mb-6" :title="$title ?? __('Nothing was saved.')">
        <ul class="booking-errors">
            @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
        </ul>
    </x-ui.alert>
@endif
