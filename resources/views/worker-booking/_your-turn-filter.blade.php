{{--
    "All" / "Your turn" tabs (F21), for My posted jobs and My applications. Plain links: no JavaScript needed.
    $route: the list's route name. $yourTurn: is the filter on. $yourTurnCount: applications waiting for this person.
--}}
<nav class="cluster booking-tabs" aria-label="{{ __('Filter the list') }}">
    <x-ui.chip :href="route($route)" :selected="! $yourTurn" icon="list">{{ __('All') }}</x-ui.chip>
    <x-ui.chip :href="route($route, ['filter' => 'your-turn'])" :selected="$yourTurn" icon="bell">
        {{ $yourTurnCount > 0 ? __('Your turn (:count)', ['count' => \App\Models\CropListing::localiseDigits((string) $yourTurnCount)]) : __('Your turn') }}
    </x-ui.chip>
</nav>
