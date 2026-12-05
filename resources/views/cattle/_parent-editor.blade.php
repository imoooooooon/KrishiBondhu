{{--
    F8: change the parents of $cattle (spec §8 "Parent editor"). Both slots are sent together, each with one action:
    keep, link (choose from the list OR type a KB ID), external (own text) or clear. Works without JavaScript: only
    the fields of the chosen action are used, and the page says so. Errors are shown at their slot and summarised above.
    $candidates: ['mother' => Collection, 'father' => Collection] from LineageService::candidatesFor().
--}}
@php
    $slots = ['mother' => __('Mother (dam)'), 'father' => __('Father (sire)')];
    $optionLabel = fn (\App\Models\Cattle $c) => $c->title().' · '.$c->displayId().' · '.$c->ageLabel().($c->isArchived() ? ' · '.__('Archived') : '');
@endphp
<section class="card stack lineage-editor" id="parent-editor" tabindex="-1" aria-labelledby="editor-title">
    <div>
        <h2 class="t-title-2" id="editor-title">{{ __('Edit parents') }}</h2>
        <p class="t-callout t-muted">{{ __('For :animal (:id). Choose what to do with each parent, then save both together.', ['animal' => $cattle->title(), 'id' => $cattle->displayId()]) }}</p>
    </div>

    @if ($errors->any())
        <x-ui.alert tone="danger" role="alert" tabindex="-1" data-error-summary
            :title="trans_choice('Please fix :count problem.|Please fix :count problems.', count($errors->all()), ['count' => count($errors->all())])">
            <ul class="cattle-list">
                @foreach ($errors->getMessages() as $key => $messages)
                    @php $anchor = str_starts_with($key, 'father') ? 'father-slot' : (str_starts_with($key, 'mother') ? 'mother-slot' : 'parent-editor'); @endphp
                    @foreach (array_unique($messages) as $message)<li><a href="#{{ $anchor }}">{{ $message }}</a></li>@endforeach
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('cattle.parents.update', $cattle) }}" class="stack stack-lg" data-cattle-form>
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $cattle->version) }}">

        @foreach ($slots as $slot => $label)
            @php
                $state = $cattle->parentState($slot);
                $current = $parents[$slot] ?? null;
                $external = $cattle->externalParentText($slot);
                $action = old($slot.'_action', 'keep');
                $slotError = $errors->first($slot) ?: $errors->first($slot.'_action');
            @endphp
            <fieldset class="fieldset lineage-slot" id="{{ $slot }}-slot" tabindex="-1" @if ($slotError) aria-describedby="{{ $slot }}-slot-error" @endif>
                <legend class="t-title-3">{{ $label }}</legend>

                <p class="t-callout lineage-slot__current">
                    <span class="t-muted">{{ __('Saved now:') }}</span>
                    @if ($state === \App\Models\Cattle::PARENT_LINKED)
                        <strong class="cattle-text">{{ $current?->title() ?? __('Record unavailable') }}</strong>
                        @if ($current)<span class="cattle-id t-caption">{{ $current->displayId() }}</span>@endif
                    @elseif ($state === \App\Models\Cattle::PARENT_EXTERNAL)
                        <span>{{ __('External reference') }}:</span> <strong class="cattle-text cattle-text--lines">“{{ $external }}”</strong>
                    @else
                        <strong>{{ __('Not recorded') }}</strong>
                    @endif
                </p>

                @if ($slotError)
                    <p class="field__error" id="{{ $slot }}-slot-error"><x-ui.icon name="circle-alert" size="16" />{{ $slotError }}</p>
                @endif

                <div class="check-grid">
                    <x-ui.checkbox type="radio" :name="$slot.'_action'" value="keep" :label="__('Keep as it is')" :checked="$action === 'keep'" />
                    <x-ui.checkbox type="radio" :name="$slot.'_action'" value="link" :label="__('Choose from my herd')" :checked="$action === 'link'" />
                    <x-ui.checkbox type="radio" :name="$slot.'_action'" value="external" :label="__('Enter external details')" :checked="$action === 'external'" />
                    <x-ui.checkbox type="radio" :name="$slot.'_action'" value="clear" :label="__('Clear (not recorded)')" :checked="$action === 'clear'" />
                </div>
                <p class="field__hint">{{ __('Only the part for the option you chose is used.') }}</p>

                <div class="lineage-slot__part">
                    <p class="t-callout t-body-strong">{{ __('Choose from my herd') }}</p>
                    @if ($candidates[$slot]->isEmpty())
                        <p class="t-callout t-muted">{{ $slot === 'mother'
                            ? __('You have no other animal recorded as female. Register it first, or correct its sex in its profile.')
                            : __('You have no other animal recorded as male. Register it first, or correct its sex in its profile.') }}</p>
                    @else
                        <x-ui.select :name="$slot.'_id'" :id="'field-'.$slot.'_id'" :label="$slot === 'mother' ? __('Female animals in your herd') : __('Male animals in your herd')"
                            :options="$candidates[$slot]->mapWithKeys(fn ($c) => [$c->id => $optionLabel($c)])->all()"
                            :value="old($slot.'_id', $state === \App\Models\Cattle::PARENT_LINKED ? (string) $cattle->{$slot.'_id'} : '')"
                            :placeholder="__('Choose an animal')" />
                    @endif
                    <x-ui.field :name="$slot.'_kb_id'" :label="__('Or type its KB ID')" autocomplete="off" maxlength="40"
                        :hint="__('Leave empty if you chose from the list. Use one or the other.')" />
                    @if ($state === \App\Models\Cattle::PARENT_EXTERNAL)
                        <p class="t-caption t-muted">{{ __('Saving a link replaces the external reference “:text”.', ['text' => \Illuminate\Support\Str::limit($external, 80)]) }}</p>
                    @endif
                </div>

                <div class="lineage-slot__part">
                    <x-ui.textarea :name="$slot.'_details'" :label="__('Enter external details')" rows="2" maxlength="300"
                        :value="$external" :hint="__('A name, tag or semen reference for a parent that is not in your herd. At most 300 characters.')" />
                    @if ($state === \App\Models\Cattle::PARENT_LINKED && $current)
                        <p class="t-caption t-muted">{{ __('Saving external details removes the link to :animal. The animal itself is not changed.', ['animal' => $current->title()]) }}</p>
                    @endif
                </div>

                @if ($state !== \App\Models\Cattle::PARENT_UNKNOWN)
                    <p class="t-caption t-muted">{{ __('Clear removes this parent from the record. No animal is deleted.') }}</p>
                @endif
            </fieldset>
        @endforeach

        <x-ui.alert tone="info">{{ __('A mother must be recorded as female and a father as male. When both birth dates are exact, the parent must be born first. An animal cannot be the parent of one of its own ancestors.') }}</x-ui.alert>

        <div class="cluster">
            <x-ui.button type="submit" icon="check" data-submit-once>{{ __('Save parents') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('cattle.family-tree', $cattle)">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
</section>
