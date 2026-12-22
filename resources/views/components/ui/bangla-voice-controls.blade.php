<div hidden data-price-voice
    @if (request()->routeIs('farmer.jobs.create'))
        data-job-form="{{ route('farmer.jobs.store') }}"
    @endif
    data-transcribe="{{ route('voice.transcribe') }}"
    data-csrf="{{ csrf_token() }}"
    data-search="{{ route('market-prices.index') }}"
    data-products="{{ json_encode($products, JSON_UNESCAPED_UNICODE) }}"
    data-readings="{{ json_encode($readings, JSON_UNESCAPED_UNICODE) }}"
    data-messages="{{ json_encode(__('voice'), JSON_UNESCAPED_UNICODE) }}">
    <x-ui.icon-button class="voice-launch" data-launch data-movable icon="mic-sprout" :label="__('voice.title')" aria-haspopup="dialog" />
    <dialog class="voice-panel" aria-labelledby="voice-title">
        <div class="stack">
            <div class="cluster">
                <h2 class="t-body" id="voice-title">{{ __('voice.title') }}</h2>
                <x-ui.icon-button data-close icon="x" :label="__('voice.close')" />
            </div>
            <div class="voice-question">
                <span class="voice-symbol" hidden><x-ui.icon name="mic" :size="30" /></span>
                <p role="status" aria-atomic="true"></p>
                <p data-heard lang="bn" class="voice-heard" hidden></p>
                <p data-example class="t-callout" lang="bn">বলুন, “আলুর দাম কত?” অথবা নিচের যেকোনো একটি সেবার নাম বলুন।</p>
            </div>
            <div class="cluster voice-tools">
                <x-ui.button data-stop variant="secondary">{{ __('voice.stop') }}</x-ui.button>
                <x-ui.button data-done hidden icon="check">{{ __('voice.done') }}</x-ui.button>
                <x-ui.button data-listen icon="mic">{{ __('voice.listen') }}</x-ui.button>
                <x-ui.button data-prices variant="secondary" icon="volume-2">{{ __('voice.prices') }}</x-ui.button>
                <x-ui.button data-prompt variant="tertiary" icon="volume-2">{{ __('voice.prompt') }}</x-ui.button>
            </div>
            @if (request()->routeIs('farmer.jobs.create'))
                <section data-guide hidden class="stack stack-sm" lang="bn">
                    <p data-progress class="t-caption t-muted"></p>
                    <p id="voice-question-label" data-question class="t-body-strong" aria-live="polite"></p>
                    <div data-answer></div>
                    <div data-review class="voice-results" hidden></div>
                    <div class="cluster">
                        <x-ui.button data-next size="md" icon-after="arrow-right">পরবর্তী</x-ui.button>
                        <x-ui.button data-back size="md" variant="secondary" icon="arrow-left">আগের প্রশ্ন</x-ui.button>
                        <x-ui.button data-apply hidden icon="check">নিশ্চিত করে ফর্মে বসান</x-ui.button>
                    </div>
                </section>
            @endif
            <div data-command hidden class="stack stack-sm">
                <label class="field__label" for="voice-command">{{ __('voice.command') }}</label>
                <div class="voice-entry">
                    <input class="input" id="voice-command" lang="bn" type="text" maxlength="150" autocomplete="off"
                        enterkeyhint="go" placeholder="আলুর দাম কত?" aria-describedby="voice-keyboard-hint">
                    <x-ui.button size="md" variant="secondary">{{ __('voice.go') }}</x-ui.button>
                </div>
                <p class="t-caption t-muted" id="voice-keyboard-hint">{{ __('voice.keyboard') }}</p>
            </div>
            <div data-shortcuts class="voice-shortcuts" lang="bn">
                <a data-action="prices" href="{{ route('market-prices.index') }}"><x-ui.icon name="trending-up" />বাজারদর</a>
                <a data-action="markets" href="{{ route('markets.index') }}"><x-ui.icon name="map-pin" />কাছের বাজার</a>
                <a data-action="jobs" href="{{ route('jobs.index') }}"><x-ui.icon name="briefcase" />কাজ খুঁজছি</a>
                @if ($canPost)
                    <a data-action="post" href="{{ route('farmer.jobs.create') }}#voice-job"><x-ui.icon name="tractor" />শ্রমিক চাই</a>
                @endif
                <a data-action="crops" href="{{ route('marketplace.index') }}"><x-ui.icon name="wheat" />ফসল কিনতে চাই</a>
                <a data-action="vets" href="{{ route('vets.index') }}"><x-ui.icon name="stethoscope" />পশু ডাক্তার</a>
            </div>
            <div data-results lang="bn" class="voice-results"></div>
            <a data-link href="{{ route('market-prices.index') }}">{{ __('Market prices') }}</a>
            <p data-support class="t-caption t-muted" hidden></p>
            <p class="t-caption t-muted">{{ __('voice.privacy') }}</p>
        </div>
    </dialog>
</div>
