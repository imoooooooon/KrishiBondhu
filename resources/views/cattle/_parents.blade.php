{{--
    F8: an animal's two parent slots, each in one of three states (spec §7): linked to a herd profile,
    an external reference (the farmer's own text, e.g. a semen ID), or not recorded.
    $cattle: the animal. $parents: ['mother' => ?Cattle, 'father' => ?Cattle] from LineageService::parentsOf().
--}}
<dl class="cattle-facts">
    @foreach (['mother' => __('Mother (dam)'), 'father' => __('Father (sire)')] as $slot => $label)
        @php $state = $cattle->parentState($slot); $parent = $parents[$slot] ?? null; @endphp
        <div>
            <dt>{{ $label }}</dt>
            <dd>
                @if ($state === \App\Models\Cattle::PARENT_LINKED && $parent)
                    <a href="{{ route('cattle.show', $parent) }}" class="cattle-text">{{ $parent->title() }}</a>
                    <span class="t-caption t-muted cattle-facts__note">
                        <span class="cattle-id">{{ $parent->displayId() }}</span>
                        @if ($parent->isArchived()) · <x-ui.badge icon="clock">{{ __('Archived') }}</x-ui.badge>@endif
                    </span>
                @elseif ($state === \App\Models\Cattle::PARENT_LINKED)
                    <span class="t-muted">{{ __('Record unavailable') }}</span>
                @elseif ($state === \App\Models\Cattle::PARENT_EXTERNAL)
                    <span class="cattle-text cattle-text--lines">{{ $cattle->externalParentText($slot) }}</span>
                    <span class="t-caption t-muted cattle-facts__note">{{ __('External reference, not a linked herd record') }}</span>
                @else
                    <span class="t-muted">{{ __('Not recorded') }}</span>
                @endif
            </dd>
        </div>
    @endforeach
</dl>
