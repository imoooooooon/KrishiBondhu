{{--
    Family tree (route cattle.family-tree, owner only). F8. Controller: LineageController@show.
    Order (spec §8): animal and KB ID → editor (?edit=parents) → Parents → Grandparents → Great-grandparents → Calves.
    Each generation lists the mother's side first, then the father's; on a phone they simply stack. Every card says its
    relationship in words, so the tree reads correctly without styles or JavaScript.
    $generations: positions grouped by generation (1–3). $calves: paginated direct calves.
--}}
@php
    $archived = $cattle->isArchived();
    $headings = [1 => __('Parents'), 2 => __('Grandparents'), 3 => __('Great-grandparents')];
    $notes = session('lineage_notes', []);
@endphp
<x-layouts.app :title="__('Family tree').' · '.$cattle->title()">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/cattle.css').'?v='.@filemtime(public_path('css/cattle.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="__('Family tree')" :eyebrow="$cattle->title()" class="cattle-text">
            <x-slot:breadcrumbs>
                <a href="{{ route('cattle.index') }}">{{ __('My cattle') }}</a>
                <x-ui.icon name="chevron-right" size="14" />
                <a href="{{ route('cattle.show', $cattle) }}" class="cattle-text">{{ $cattle->title() }}</a>
            </x-slot:breadcrumbs>
            <x-slot:actions>
                @unless ($archived || $editing)
                    <x-ui.button size="md" icon="pencil" :href="route('cattle.family-tree', [$cattle, 'edit' => 'parents']).'#parent-editor'">{{ __('Edit parents') }}</x-ui.button>
                @endunless
                <x-ui.button size="md" variant="secondary" icon="arrow-left" :href="route('cattle.show', $cattle)">{{ __('Back to profile') }}</x-ui.button>
            </x-slot:actions>
        </x-ui.page-header>

        <p class="cluster mb-6 cattle-id-line">
            <span class="t-callout t-muted">{{ __('KB ID') }}</span>
            <code class="cattle-id">{{ $cattle->displayId() }}</code>
            <span class="t-callout t-muted">· {{ $cattle->sexLabel() }} · {{ $cattle->ageLabel() }}</span>
            @if ($archived)<x-ui.badge icon="clock">{{ __('Archived') }}</x-ui.badge>@endif
        </p>

        @foreach ($notes as $note)
            <x-ui.alert tone="warning" class="mb-4">{{ $note }}</x-ui.alert>
        @endforeach
        @error('cattle')<x-ui.alert tone="danger" role="alert" class="mb-4">{{ $message }}</x-ui.alert>@enderror
        @if ($archived)
            <x-ui.alert tone="warning" class="mb-6" :title="__('Archived')">{{ __('You can read this family tree. Restore the animal in its profile to change its parents.') }}</x-ui.alert>
        @endif

        @if ($editing)
            <div class="mb-8">@include('cattle._parent-editor')</div>
        @endif

        <p class="t-caption t-muted mb-6">{{ __('Recorded by you. This is your own record of the parents, not a verified pedigree.') }}</p>

        @foreach ($headings as $generation => $heading)
            @php $positions = $generations->get($generation, collect()); @endphp
            @if ($generation === 1 || $positions->isNotEmpty())
                <section class="cattle-section lineage-generation" aria-labelledby="generation-{{ $generation }}">
                    <h2 class="t-title-2" id="generation-{{ $generation }}">{{ $heading }}</h2>
                    <div class="lineage-sides">
                        @foreach (['mother' => __('Mother’s side'), 'father' => __('Father’s side')] as $side => $sideLabel)
                            @php $onSide = $positions->where('side', $side); @endphp
                            @if ($onSide->isNotEmpty())
                                <div class="lineage-side">
                                    @if ($generation > 1)<h3 class="t-callout t-muted lineage-side__title">{{ $sideLabel }}</h3>@endif
                                    <ul class="cattle-list lineage-list">
                                        @foreach ($onSide as $position)
                                            <li>@include('cattle._lineage-node')</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        @endforeach
                    </div>
                    @if ($generation === 1 && $positions->every(fn ($p) => $p['state'] === \App\Models\Cattle::PARENT_UNKNOWN) && ! $archived && ! $editing)
                        <p class="t-callout">{{ __('No parents are recorded yet.') }}
                            <a href="{{ route('cattle.family-tree', [$cattle, 'edit' => 'parents']) }}#parent-editor">{{ __('Record a parent') }}</a></p>
                    @endif
                </section>
            @endif
        @endforeach

        <section class="cattle-section" id="calves" aria-labelledby="calves-title">
            <h2 class="t-title-2" id="calves-title">{{ __('Recorded calves') }}</h2>
            @if ($calves->isEmpty())
                <p class="t-callout t-muted">{{ __('No linked calves. A calf appears here when this animal is chosen as its mother or father.') }}</p>
            @else
                <div class="list-group">
                    @foreach ($calves as $calf)
                        <x-ui.list-row icon="cow-head" :href="route('cattle.show', $calf)" :title="$calf->title()"
                            :subtitle="$calf->displayId().' · '.$calf->sexLabel().' · '.$calf->ageLabel().' · '.($calf->mother_id === $cattle->id ? __('this animal is its mother') : __('this animal is its father'))">
                            @if ($calf->isArchived())<x-ui.badge icon="clock">{{ __('Archived') }}</x-ui.badge>@endif
                        </x-ui.list-row>
                    @endforeach
                </div>
                {{ $calves->fragment('calves')->links('partials.pagination') }}
            @endif
        </section>

        <div class="cluster mt-8">
            <x-ui.button variant="secondary" icon="arrow-left" :href="route('cattle.show', $cattle)">{{ __('Back to profile') }}</x-ui.button>
        </div>
    </div>

    <x-slot:scripts><script src="{{ asset('js/cattle.js').'?v='.@filemtime(public_path('js/cattle.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
