<section hidden data-price-voice class="stack" aria-labelledby="voice-title"
    data-products="{{ json_encode($products, JSON_UNESCAPED_UNICODE) }}"
    data-readings="{{ json_encode($readings, JSON_UNESCAPED_UNICODE) }}"
    data-messages="{{ json_encode(__('voice'), JSON_UNESCAPED_UNICODE) }}">
    <div>
        <h2 class="t-body" id="voice-title">{{ __('voice.title') }}</h2>
        <p data-example lang="bn">একটি পণ্যের নাম বলুন। যেমন, আলুর দাম কত?</p>
        <p class="t-caption t-muted">{{ __('voice.privacy') }}</p>
    </div>
    <div class="cluster">
        <x-ui.button data-listen size="md" variant="secondary" icon="mic">{{ __('voice.listen') }}</x-ui.button>
        <x-ui.button data-prompt size="md" variant="tertiary" icon="volume-2">{{ __('voice.prompt') }}</x-ui.button>
        <x-ui.button data-prices size="md" variant="tertiary" icon="volume-2">{{ __('voice.prices') }}</x-ui.button>
        <x-ui.button data-stop hidden size="md" variant="secondary">{{ __('voice.stop') }}</x-ui.button>
    </div>
    <p data-support class="t-caption t-muted" hidden></p>
    <p role="status" aria-atomic="true"></p>
</section>
