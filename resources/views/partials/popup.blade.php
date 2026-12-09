{{--
    Popup frame for forms (docs/design-system.md §5.2). public/js/app.js opens create and edit pages in it on wide
    screens: a centred modal for short forms, a side sheet for long ones. The form page itself loads inside, in the
    embedded layout, so its own validation, scripts and messages work unchanged. Without JavaScript, or on phones,
    the same links simply open the full page.
--}}
<dialog class="popup popup--loading" data-popup-dialog aria-labelledby="popup-title" aria-describedby="popup-subtitle">
    <div class="popup__panel">
        <header class="popup__header">
            <div class="popup__heading">
                <h2 class="popup__title" id="popup-title" data-popup-title>{{ __('Loading…') }}</h2>
                <p class="popup__subtitle" id="popup-subtitle" data-popup-subtitle hidden></p>
            </div>
            <a href="#" class="icon-btn icon-btn--plain" data-popup-full aria-label="{{ __('Open as a full page') }}" title="{{ __('Open as a full page') }}">
                <x-ui.icon name="external-link" size="18" />
            </a>
            <button type="button" class="icon-btn icon-btn--plain" data-popup-close aria-label="{{ __('Close') }}" title="{{ __('Close') }}">
                <x-ui.icon name="x" />
            </button>
        </header>
        <div class="popup__body" data-popup-body>
            <div class="popup__loading" data-popup-loading role="status">
                <span class="spinner" aria-hidden="true"></span>
                <span>{{ __('Loading…') }}</span>
            </div>
        </div>
    </div>
</dialog>
