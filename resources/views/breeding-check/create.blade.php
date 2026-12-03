{{--
    Breeding check (routes breeding-check.create GET, breeding-check.store POST). F9 ("BreedingCheckPage").
    Controller: BreedingCheckController. The farmer chooses one of their active cows and a sire: one of their recorded
    bulls, or an external bull or semen reference. The result (after POST) appears above the same, still filled-in form,
    so "Change sire" is simply choosing again. Nothing is saved and no service is recorded here (that is F7).
    Reading order (spec §8): pair → headline → relationship evidence → missing records → what this check is not.
    Works without JavaScript: one ordinary form, the radio buttons choose which sire field is used.
    $isFarmer false: an account without the Farmer role (for example an insemination agent) gets an explanation only.
--}}
@php
    $result = $result ?? null;
    $selected = $selected ?? [];
    $mode = (string) old('sire_mode', $selected['sire_mode'] ?? \App\Services\BreedingCheckService::SIRE_LINKED);
    $label = fn ($animal) => $animal->title().' · '.$animal->displayId().($animal->isArchived() ? ' · '.__('Archived') : '');
@endphp
<x-layouts.app :title="__('Breeding check')" narrow>
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/cattle.css').'?v='.@filemtime(public_path('css/cattle.css')) }}"></x-slot:head>

    <x-ui.page-header :title="__('Breeding check')" :subtitle="__('Before a service, compare the recorded families of a cow and a bull through three generations.')">
        <x-slot:breadcrumbs><a href="{{ route('cattle.index') }}">{{ __('My cattle') }}</a></x-slot:breadcrumbs>
    </x-ui.page-header>

    @unless ($isFarmer)
        <x-ui.empty-state icon="shield-check" :title="__('Breeding checks are for a farmer’s own herd')"
            :description="__('Insemination agents will see this check inside the service form of a cow a farmer shared with them. Recording services is not built yet.')" />
    @else
        @if ($result)
            {{-- The result. Text and icon, never colour alone; a relationship and missing records can both show. --}}
            <section class="card stack breeding-result breeding-result--{{ $summary['tone'] }}" id="result" tabindex="-1" aria-labelledby="result-title">
                <p class="t-callout t-muted">{{ __('Cow') }}: <span class="cattle-text">{{ $cow->title() }}</span> ({{ $cow->displayId() }}) ·
                    {{ __('Sire') }}: <span class="cattle-text">{{ $sire instanceof \App\Models\Cattle ? $sire->title().' ('.$sire->displayId().')' : $sire.' ('.__('external').')' }}</span></p>
                <h2 class="t-title-2" id="result-title">
                    <x-ui.icon :name="$summary['tone'] === 'success' ? 'circle-check' : 'triangle-alert'" />
                    {{ $summary['headline'] }}
                </h2>

                @if ($summary['relationship'] !== [])
                    <div class="stack stack-sm">
                        <h3 class="t-body-strong">{{ __('Recorded relationship') }}</h3>
                        <ul class="breeding-list">@foreach ($summary['relationship'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                    </div>
                @endif

                @if ($summary['missing'] !== [])
                    <div class="stack stack-sm">
                        <h3 class="t-body-strong"><x-ui.icon name="circle-help" size="18" /> {{ __('Some family records are missing') }}</h3>
                        <p class="t-callout">{{ __('Available records do not cover both families through three generations.') }}</p>
                        <ul class="breeding-list">@foreach ($summary['missing'] as $line)<li>{{ $line }}</li>@endforeach</ul>
                        <p class="t-caption t-muted">{{ __('You can add missing parents on each animal’s family tree page, then check again.') }}</p>
                    </div>
                @endif

                @if ($result['complete'] && ! $result['related'])
                    <p class="t-callout">{{ __('Both families are recorded through three generations and no animal appears in both. Relationships further back, or not recorded in the app, are not checked.') }}</p>
                @endif

                <p class="t-caption t-muted">{{ $summary['note'] }}</p>
                <p class="t-caption t-muted">{{ __('Nothing was saved. Recording the service comes with insemination records; that form will run this same check again before saving.') }}</p>
                <div class="cluster">
                    <x-ui.button variant="secondary" icon="arrow-left" href="#check-form">{{ __('Change sire') }}</x-ui.button>
                    <x-ui.button variant="tertiary" icon="network" :href="route('cattle.family-tree', $cow)">{{ __('The cow’s family tree') }}</x-ui.button>
                </div>
            </section>
        @endif

        @if ($cows->isEmpty())
            <x-ui.empty-state icon="cow-head" :title="__('No active cows to check')" :description="__('Register a female animal in My cattle first. Archived animals cannot be chosen as the cow.')">
                <x-ui.button size="md" icon="plus" :href="route('cattle.create')">{{ __('Register cattle') }}</x-ui.button>
            </x-ui.empty-state>
        @else
            @if ($errors->any())
                <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary class="mb-6" :title="__('The check did not run.')">
                    <ul class="breeding-list">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                </x-ui.alert>
            @endif

            <form method="POST" action="{{ route('breeding-check.store') }}#result" id="check-form" class="card stack" novalidate>
                @csrf
                <x-ui.select name="cow_id" :label="__('Cow')" :options="$cows->mapWithKeys(fn ($c) => [$c->id => $label($c)])->all()"
                    :value="$selected['cow_id'] ?? null" :placeholder="__('Choose a cow')" />

                <fieldset class="fieldset">
                    <legend class="field__label">{{ __('Proposed sire') }}</legend>
                    <x-ui.checkbox type="radio" name="sire_mode" value="linked" :label="__('Recorded bull in my herd')" :checked="$mode === 'linked'" />
                    <div class="breeding-sire-field">
                        @if ($bulls->isEmpty())
                            <p class="t-callout t-muted">{{ __('You have no recorded bulls. Use an external bull or semen reference.') }}</p>
                        @else
                            <x-ui.select name="sire_id" :label="__('Bull')" :options="$bulls->mapWithKeys(fn ($b) => [$b->id => $label($b)])->all()"
                                :value="$selected['sire_id'] ?? null" :placeholder="__('Choose a bull')" />
                        @endif
                    </div>
                    <x-ui.checkbox type="radio" name="sire_mode" value="external" :label="__('External bull or semen reference')" :checked="$mode === 'external'" />
                    <div class="breeding-sire-field">
                        <x-ui.field name="sire_reference" :label="__('Bull name or semen reference')" :value="$selected['sire_reference'] ?? null" maxlength="120" autocomplete="off"
                            :hint="__('For example a semen batch from an AI centre. It is kept as text: the app cannot see this bull’s family.')" />
                    </div>
                </fieldset>

                <p class="t-caption t-muted">{{ __('The check reads up to three generations: parents, grandparents and great-grandparents of both animals, as linked in their family trees.') }}</p>
                <x-ui.button type="submit" icon="shield-check">{{ __('Check family records') }}</x-ui.button>
            </form>
        @endif
    @endunless

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
