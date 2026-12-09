{{-- The page itself, shared by the three layouts. data-flash lets a popup carry the message to the page it returns to. --}}
@if (session('status'))
    <div class="container {{ $narrow ? 'container--narrow' : '' }} mb-6" data-flash>
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    </div>
@endif
@if ($narrow)
    <div class="container container--narrow">{{ $slot }}</div>
@else
    {{ $slot }}
@endif
