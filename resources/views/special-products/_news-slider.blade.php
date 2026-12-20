{{--
    "আজ বাজারে" (Today in the markets): the news slider at the top of the landing page (issue #71). Real data only:
      - $breaking: special products contributors recorded in the last 3 days, newest first (breaking news);
      - $highlights: today's playful items from F11 prices, the marketplace and farm jobs (HomeHighlightsService).
    Breaking news comes first. With neither, nothing is shown. Every slide links to the page behind it.
    A special product shows the contributor's photo; anything without a photo gets a tinted placeholder with an icon
    (design system §6: never a stock photo).

    Works without JavaScript: the slides sit in a row that scrolls sideways (swipe, scroll or Tab), snapping to each.
    public/js/home-news.js adds arrows, dots, a Pause/Play button, arrow keys and autoplay. Autoplay moves every 6
    seconds through the slides ONCE and stops (no looping animation), waits while hovered or focused, and is off
    when the visitor prefers reduced motion or uses low-data mode.
--}}
@use('App\Models\CropListing')
@php
    $highlights ??= [];
    $count = $breaking->count() + count($highlights);
    $photoVariant = auth()->user()?->low_data_mode ? 'thumb' : 'display'; // F24
    $badgeTones = ['harvest', 'earth', 'danger', 'success'];
    $slideLabel = fn (int $n) => CropListing::localiseDigits(__(':n of :total', ['n' => $n, 'total' => $count]));
@endphp
@if ($count > 0)
    <section class="news" aria-labelledby="news-title" data-news-slider>
        <div class="container stack stack-sm">
            <div class="news__head">
                <h2 class="news__title t-overline" id="news-title"><x-ui.icon name="trending-up" size="16" /> {{ __('Today in the markets') }}</h2>
                @if ($count > 1)
                    <div class="news__controls js-only">
                        <x-ui.button size="sm" variant="tertiary" data-news-pause data-play-label="{{ __('Play') }}" aria-pressed="false">{{ __('Pause') }}</x-ui.button>
                        <x-ui.icon-button icon="chevron-left" :label="__('Previous news')" data-news-prev />
                        <x-ui.icon-button icon="chevron-right" :label="__('Next news')" data-news-next />
                    </div>
                @endif
            </div>

            <div class="news__track" data-news-track tabindex="0" aria-live="off" role="region" aria-roledescription="{{ __('carousel') }}" aria-label="{{ __('Today in the markets') }}">
                {{-- Breaking news: special products --}}
                @foreach ($breaking as $index => $special)
                    <article class="news-slide" role="group" aria-roledescription="{{ __('slide') }}" aria-label="{{ $slideLabel($index + 1) }}" data-news-slide>
                        <a class="news-slide__link" href="{{ route('special-products.show', $special) }}">
                            <div class="news-slide__media">
                                @if ($special->hasPhoto())
                                    <img src="{{ $special->photoUrl($photoVariant) }}" alt="{{ $special->product_name }}"
                                        @if ($index > 0) loading="lazy" @endif decoding="async">
                                @else
                                    <div class="news-slide__placeholder news-slide__placeholder--danger" data-decorative><x-ui.icon name="star" size="72" stroke="1.5" /></div>
                                @endif
                                <x-ui.badge tone="danger" icon="star" class="news-slide__badge">{{ __('Breaking') }}</x-ui.badge>
                            </div>
                            <div class="news-slide__body">
                                <p class="t-caption t-muted">{{ $special->market->displayName() }} · {{ $special->seenOnForDisplay() }}</p>
                                <p class="news-slide__headline">{{ $special->title }}</p>
                                <p class="t-callout">{{ $special->product_name }}</p>
                                <p class="news-slide__price"><x-ui.price :amount="$special->unit_price" :unit="$special->unitLabel()" /></p>
                                <span class="news-slide__more">{{ __('Read the news') }} <x-ui.icon name="arrow-right" size="16" /></span>
                            </div>
                        </a>
                    </article>
                @endforeach

                {{-- Today's highlights: prices, marketplace, jobs --}}
                @foreach ($highlights as $index => $item)
                    <article class="news-slide" role="group" aria-roledescription="{{ __('slide') }}" aria-label="{{ $slideLabel($breaking->count() + $index + 1) }}" data-news-slide data-news-kind="{{ $item['kind'] }}">
                        <a class="news-slide__link" href="{{ $item['href'] }}">
                            <div class="news-slide__media">
                                <div class="news-slide__placeholder news-slide__placeholder--{{ $item['tone'] }}" data-decorative><x-ui.icon :name="$item['icon']" size="72" stroke="1.5" /></div>
                                <x-ui.badge :tone="in_array($item['tone'], $badgeTones, true) ? $item['tone'] : 'info'" class="news-slide__badge">{{ $item['badge'] }}</x-ui.badge>
                            </div>
                            <div class="news-slide__body">
                                @if ($item['meta'])<p class="t-caption t-muted">{{ $item['meta'] }}</p>@endif
                                <p class="news-slide__headline">{{ $item['headline'] }}</p>
                                <p class="t-callout t-muted">{{ $item['detail'] }}</p>
                                @if ($item['price'] !== null)
                                    <p class="news-slide__price"><x-ui.price :amount="$item['price']" :unit="$item['unit']" /></p>
                                @endif
                                <span class="news-slide__more">{{ $item['more'] }} <x-ui.icon name="arrow-right" size="16" /></span>
                            </div>
                        </a>
                    </article>
                @endforeach
            </div>

            @if ($count > 1)
                <div class="news__dots js-only" role="group" aria-label="{{ __('Choose a news item') }}">
                    @for ($i = 0; $i < $count; $i++)
                        <button type="button" class="news__dot" data-news-dot="{{ $i }}"
                            aria-label="{{ CropListing::localiseDigits(__('News :n', ['n' => $i + 1])) }}" @if ($i === 0) aria-current="true" @endif></button>
                    @endfor
                </div>
            @endif
        </div>
    </section>
@endif
