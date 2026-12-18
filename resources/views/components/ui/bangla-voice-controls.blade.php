<div hidden data-price-voice
    data-search="{{ route('market-prices.index') }}"
    data-products="{{ json_encode($products, JSON_UNESCAPED_UNICODE) }}"
    data-readings="{{ json_encode($readings, JSON_UNESCAPED_UNICODE) }}"
    data-messages="{{ json_encode(__('voice'), JSON_UNESCAPED_UNICODE) }}">
    <x-ui.icon-button class="voice-launch" data-launch icon="mic" :label="__('voice.title')" aria-haspopup="dialog" />
    <dialog class="voice-panel" aria-labelledby="voice-title">
        <div class="stack">
            <div class="cluster">
                <h2 class="t-body" id="voice-title">{{ __('voice.title') }}</h2>
                <x-ui.icon-button data-close icon="x" :label="__('voice.close')" />
            </div>
            <div class="voice-question">
                <span class="voice-symbol"><x-ui.icon name="mic" :size="30" /></span>
                <p role="status" aria-atomic="true"></p>
                <p data-example lang="bn">একটি পণ্যের নাম বলুন। যেমন, আলুর দাম কত?</p>
            </div>
            <div class="cluster">
                <x-ui.button data-stop variant="secondary">{{ __('voice.stop') }}</x-ui.button>
                <x-ui.button data-listen icon="mic">{{ __('voice.listen') }}</x-ui.button>
                <x-ui.button data-prices variant="secondary" icon="volume-2">{{ __('voice.prices') }}</x-ui.button>
                <x-ui.button data-prompt variant="tertiary" icon="volume-2">{{ __('voice.prompt') }}</x-ui.button>
            </div>
            <div data-results lang="bn" class="voice-results"></div>
            <a data-link href="{{ route('market-prices.index') }}">{{ __('Market prices') }}</a>
            <p data-support class="t-caption t-muted" hidden></p>
            <p class="t-caption t-muted">{{ __('voice.privacy') }}</p>
        </div>
    </dialog>
</div>
