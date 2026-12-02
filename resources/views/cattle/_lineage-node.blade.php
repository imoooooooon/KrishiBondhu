{{--
    F8: one position in the family tree. $position: from LineageService::ancestors() (generation, path, state,
    cattle, details). The relationship is always written out ("Mother’s father"), never only shown by layout.
    A linked animal is in the same herd (the reader is owner-scoped), so its private thumbnail can be shown.
--}}
@php $animal = $position['cattle']; @endphp
<article class="card lineage-node lineage-node--{{ $position['state'] }}">
    <p class="t-overline lineage-node__path">{{ \App\Services\LineageService::pathLabel($position['path']) }}</p>
    @switch($position['state'])
        @case(\App\Models\Cattle::PARENT_LINKED)
            <div class="lineage-node__body">
                <img class="lineage-node__photo" src="{{ $animal->photoUrl('thumb') }}" width="{{ $animal->thumbnail_width }}" height="{{ $animal->thumbnail_height }}"
                    alt="" loading="lazy">
                <div class="stack stack-sm">
                    <a href="{{ route('cattle.show', $animal) }}" class="t-body-strong cattle-text">{{ $animal->title() }}</a>
                    <span class="t-caption cattle-id">{{ $animal->displayId() }}</span>
                    <span class="t-caption t-muted">{{ $animal->sexLabel() }} · {{ $animal->ageLabel() }}</span>
                    @if ($animal->isArchived())<span><x-ui.badge icon="clock">{{ __('Archived') }}</x-ui.badge></span>@endif
                </div>
            </div>
            @break
        @case(\App\Models\Cattle::PARENT_EXTERNAL)
            <x-ui.badge tone="earth" icon="external-link">{{ __('External reference') }}</x-ui.badge>
            <p class="cattle-text cattle-text--lines lineage-node__text">{{ $position['details'] }}</p>
            <p class="t-caption t-muted">{{ __('Not a herd record, so this branch ends here.') }}</p>
            @break
        @case('unavailable')
            <p class="t-muted">{{ __('Record unavailable') }}</p>
            <p class="t-caption t-muted">{{ __('This link cannot be shown. Check the parents of the animal before it.') }}</p>
            @break
        @default
            <p class="t-muted">{{ __('Not recorded') }}</p>
    @endswitch
</article>
