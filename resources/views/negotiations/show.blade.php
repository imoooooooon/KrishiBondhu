{{--
    One negotiation (route negotiations.show, its buyer and seller only). F3 ("NegotiationPage"). Controller:
    NegotiationController@show. One page for crops and farm supplies.

    Reading order (spec §8): status and who acts next → item, quantity, latest price per unit and goods subtotal →
    the agreement (once agreed) → what I can do now → the dated timeline.
    Only the person whose turn it is sees Accept / Counter / Decline; the author of the latest proposal sees Withdraw.
    Decline and withdraw open a confirmation box first (?confirm=decline|withdraw), like F2. Every form sends the
    version this page was opened with and its own reply token. No JavaScript needed.
    The seller sees their own lowest bulk price as a hint when countering; the buyer never receives it.
--}}
@use('App\Models\CropListing')
@use('App\Models\PriceOffer')
@php
    $unit = $offer->unitLabel();
    $item = $offer->item();
    $status = $offer->effectiveStatus();
    $isBuyer = $offer->isBuyer($viewer);
    $myTurn = $offer->isTurnOf($viewer);
    $iProposedLast = $offer->lastProposerId() === $viewer->id;
    $termsValid = $offer->isOpen() && $offer->termsStillValid();
    $other = $offer->counterpartLabel($viewer);
    $money = fn ($value) => PriceOffer::takaForDisplay((string) $value);
    $current = (string) $offer->current_unit_price;
    $listed = (string) $offer->listed_unit_price;
@endphp
<x-layouts.app :title="$offer->item_name.' · '.$offer->reference()">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/negotiations.css').'?v='.@filemtime(public_path('css/negotiations.css')) }}"></x-slot:head>

    <div class="container">
        <x-ui.page-header :title="$offer->item_name.' · '.$offer->quantityForDisplay().' '.$unit" :eyebrow="$offer->reference()" class="negotiation-text">
            <x-slot:breadcrumbs><a href="{{ route('negotiations.index') }}">{{ __('My negotiations') }}</a></x-slot:breadcrumbs>
            <x-slot:actions>@include('negotiations._status')</x-slot:actions>
        </x-ui.page-header>

        @if (session('status'))
            <x-ui.alert tone="success" role="status" class="mb-6">{{ session('status') }}</x-ui.alert>
        @endif
        @if ($errors->any())
            <x-ui.alert tone="danger" role="alert" tabindex="-1" class="mb-6" data-error-summary :title="__('Your reply was not sent.')">
                <ul class="negotiation-error-list">
                    @foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            </x-ui.alert>
        @endif

        <div class="negotiation-layout">
            <div class="stack stack-lg">
                {{-- Where it stands: the first thing on a phone. --}}
                <section class="card negotiation-summary" aria-labelledby="summary-title">
                    <h2 class="t-title-3" id="summary-title">
                        @switch($status)
                            @case(PriceOffer::STATUS_AGREED) {{ __('Price agreed') }} @break
                            @case(PriceOffer::STATUS_DECLINED) {{ __('This negotiation was declined') }} @break
                            @case(PriceOffer::STATUS_WITHDRAWN) {{ __('The latest proposal was withdrawn') }} @break
                            @case(PriceOffer::STATUS_UNAVAILABLE) {{ __('This item is no longer available on these terms.') }} @break
                            @default {{ $myTurn ? __('Your turn: answer the latest proposal') : __('Waiting for :party to answer', ['party' => $other]) }}
                        @endswitch
                    </h2>
                    <p class="t-callout t-muted">{{ $isBuyer ? __('You are the buyer.') : __('You are the seller.') }}</p>

                    <dl class="negotiation-facts">
                        <div><dt>{{ __('Quantity') }}</dt><dd class="t-num">{{ $offer->quantityForDisplay() }} {{ $unit }} <span class="t-caption t-muted">{{ __('(fixed)') }}</span></dd></div>
                        <div>
                            <dt>{{ $status === PriceOffer::STATUS_AGREED ? __('Agreed unit price') : __('Latest proposal') }}</dt>
                            <dd><x-ui.price :amount="$offer->agreed_unit_price ?? $current" :unit="$unit" class="negotiation-price" /></dd>
                        </div>
                        <div>
                            <dt>{{ __('Goods subtotal') }}</dt>
                            <dd class="t-num">{{ $offer->quantityForDisplay() }} {{ $unit }} × <x-ui.price :amount="$offer->agreed_unit_price ?? $current" :unit="$unit" /> =
                                <x-ui.price :amount="$offer->subtotalAt((string) ($offer->agreed_unit_price ?? $current))" :decimals="2" class="t-body-strong" /></dd>
                        </div>
                        <div><dt>{{ __('Listed price when the offer was made') }}</dt><dd><x-ui.price :amount="$listed" :unit="$unit" /></dd></div>
                    </dl>
                </section>

                {{-- The agreement: copied terms, so it never changes when the item is edited later. --}}
                @if ($status === PriceOffer::STATUS_AGREED)
                    <section class="card negotiation-agreement" aria-labelledby="agreement-title">
                        <h2 class="t-title-2" id="agreement-title">{{ __('Agreement') }}</h2>
                        <p class="negotiation-total t-title-3">
                            <span class="t-num">{{ $offer->quantityForDisplay() }} {{ $unit }} ×</span>
                            <x-ui.price :amount="$offer->agreed_unit_price" :unit="$unit" />
                            <span>=</span>
                            <x-ui.price :amount="$offer->subtotalAt((string) $offer->agreed_unit_price)" :decimals="2" />
                        </p>
                        <dl class="negotiation-facts">
                            <div><dt>{{ __('Agreed on') }}</dt><dd><time datetime="{{ $offer->agreed_at->toIso8601String() }}">{{ PriceOffer::timestampForDisplay($offer->agreed_at) }}</time></dd></div>
                            <div><dt>{{ __('Item') }}</dt><dd class="negotiation-text">{{ $offer->item_name }}</dd></div>
                            <div><dt>{{ __('Buyer') }}</dt><dd>{{ $isBuyer ? __('You') : __('The buyer') }}</dd></div>
                            <div><dt>{{ __('Seller') }}</dt><dd>{{ $isBuyer ? ($offer->itemKind() === PriceOffer::KIND_CROP ? __('The farmer') : __('The seller')) : __('You') }}</dd></div>
                            <div><dt>{{ __('Agreed unit price') }}</dt><dd><x-ui.price :amount="$offer->agreed_unit_price" :unit="$unit" /> <span class="t-caption t-muted">BDT</span></dd></div>
                        </dl>
                        {{-- F5: the agreement becomes one order, at this price, when the buyer confirms it. --}}
                        @if ($offer->order)
                            <x-ui.alert tone="success" :title="__('Ordered as :reference', ['reference' => $offer->order->reference()])">
                                {{ __('Status: :status.', ['status' => $offer->order->statusLabel()]) }}
                                <a href="{{ $offer->order->urlFor($viewer) }}">{{ __('View order') }}</a>
                            </x-ui.alert>
                        @elseif ($isBuyer)
                            <x-ui.alert tone="info" :title="__('Price agreed. Not ordered yet.')">
                                {{ __('Order the full :quantity :unit at this price when you are ready. The stock is set aside only when you confirm, and depends on what is available then.', ['quantity' => $offer->quantityForDisplay(), 'unit' => $unit]) }}
                            </x-ui.alert>
                            <div><x-ui.button icon="shopping-cart" :href="route('checkout.show', ['agreement' => $offer->id])">{{ __('Review order') }}</x-ui.button></div>
                        @else
                            <x-ui.alert tone="info" :title="__('Price agreed. Not ordered yet.')">
                                {{ __('The buyer can turn this agreement into an order. Then the quantity is taken from your stock and the order appears in your received orders.') }}
                            </x-ui.alert>
                        @endif
                    </section>
                @endif

                @if ($offer->isOpen())
                    @unless ($termsValid)
                        <x-ui.alert tone="warning" role="status" :title="__('This item is no longer available on these terms.')">
                            {{ __('The seller changed the price or the bulk terms, hid or removed the item, or there is not enough stock left. This proposal can no longer be accepted or countered. You can still close it, and the buyer can make a new offer if the item still takes bulk offers.') }}
                        </x-ui.alert>
                    @endunless

                    {{-- Confirmation box for decline / withdraw (opened by a link, so nothing changes until the button). --}}
                    @if ($confirm === 'decline' && $myTurn)
                        <section class="card negotiation-confirm negotiation-confirm--danger" id="confirm" tabindex="-1" aria-labelledby="confirm-title">
                            <h2 class="t-title-2" id="confirm-title">{{ __('Decline this offer?') }}</h2>
                            <p>{{ __('The negotiation closes for both of you and no price is agreed. This cannot be undone. The buyer can make a new offer later.') }}</p>
                            <form method="POST" action="{{ route('negotiations.reject', $offer) }}" class="cluster" data-submit-once>
                                @csrf
                                <input type="hidden" name="version" value="{{ $offer->version }}">
                                <input type="hidden" name="response_token" value="{{ $responseToken }}">
                                <input type="hidden" name="confirm" value="1">
                                <x-ui.button type="submit" variant="danger" icon="x">{{ __('Yes, decline offer') }}</x-ui.button>
                                <x-ui.button variant="tertiary" :href="route('negotiations.show', $offer)">{{ __('Go back') }}</x-ui.button>
                            </form>
                        </section>
                    @elseif ($confirm === 'withdraw' && $iProposedLast)
                        <section class="card negotiation-confirm negotiation-confirm--danger" id="confirm" tabindex="-1" aria-labelledby="confirm-title">
                            <h2 class="t-title-2" id="confirm-title">{{ __('Withdraw your proposal?') }}</h2>
                            <p>{{ __('Your price of ৳:price per :unit is taken back and the negotiation closes for both of you. This cannot be undone.', ['price' => $money($current), 'unit' => $unit]) }}</p>
                            <form method="POST" action="{{ route('negotiations.withdraw', $offer) }}" class="cluster" data-submit-once>
                                @csrf
                                <input type="hidden" name="version" value="{{ $offer->version }}">
                                <input type="hidden" name="response_token" value="{{ $responseToken }}">
                                <input type="hidden" name="confirm" value="1">
                                <x-ui.button type="submit" variant="danger" icon="arrow-left">{{ __('Yes, withdraw') }}</x-ui.button>
                                <x-ui.button variant="tertiary" :href="route('negotiations.show', $offer)">{{ __('Go back') }}</x-ui.button>
                            </form>
                        </section>
                    @endif

                    @if ($myTurn)
                        <section class="card negotiation-actions" id="respond" aria-labelledby="respond-title">
                            <h2 class="t-title-2" id="respond-title">{{ __('Your answer') }}</h2>
                            @if ($termsValid)
                                <div class="stack stack-sm">
                                    <p class="t-callout">{{ __('Accepting saves ৳:price per :unit for :quantity :unit (goods subtotal ৳:total) as an agreement for both of you. It cannot be undone.', [
                                        'price' => $money($current), 'unit' => $unit, 'quantity' => $offer->quantityForDisplay(),
                                        'total' => PriceOffer::takaForDisplay($offer->subtotalAt($current)),
                                    ]) }}</p>
                                    <form method="POST" action="{{ route('negotiations.accept', $offer) }}" data-submit-once>
                                        @csrf
                                        <input type="hidden" name="version" value="{{ $offer->version }}">
                                        <input type="hidden" name="response_token" value="{{ $responseToken }}">
                                        <x-ui.button type="submit" icon="circle-check" block>{{ __('Accept ৳:price/:unit for :quantity :unit', ['price' => $money($current), 'unit' => $unit, 'quantity' => $offer->quantityForDisplay()]) }}</x-ui.button>
                                    </form>
                                </div>

                                <form method="POST" action="{{ route('negotiations.counter', $offer) }}" class="stack stack-sm negotiation-counter" novalidate data-submit-once>
                                    @csrf
                                    <input type="hidden" name="version" value="{{ $offer->version }}">
                                    <input type="hidden" name="response_token" value="{{ $responseToken }}">
                                    <h3 class="t-title-3">{{ __('Counteroffer') }}</h3>
                                    @php
                                        $hint = ! $isBuyer && $item?->bulk_min_unit_price !== null
                                            ? __('Your price for ONE :unit. Between your lowest bulk price ৳:floor and the listed ৳:listed. Only you can see this minimum price.', ['unit' => $unit, 'floor' => $money($item->bulk_min_unit_price), 'listed' => $money($listed)])
                                            : __('Your price for ONE :unit, not the total. At most ৳:listed, the listed price.', ['unit' => $unit, 'listed' => $money($listed)]);
                                    @endphp
                                    <x-ui.field name="unit_price" :label="__('Your price per :unit', ['unit' => $unit])" prefix="৳" inputmode="decimal" autocomplete="off" required :hint="$hint" />
                                    <x-ui.button type="submit" variant="secondary" icon="hand-coins">{{ __('Send counteroffer') }}</x-ui.button>
                                </form>
                            @endif
                            <div>
                                <x-ui.button variant="tertiary" icon="x" :href="route('negotiations.show', [$offer, 'confirm' => 'decline']).'#confirm'">{{ __('Decline offer') }}</x-ui.button>
                            </div>
                        </section>
                    @elseif ($iProposedLast)
                        <section class="card negotiation-actions" aria-labelledby="waiting-title">
                            <h2 class="t-title-3" id="waiting-title">{{ __('Waiting for :party', ['party' => $other]) }}</h2>
                            <p class="t-callout">{{ __('Your proposal of ৳:price per :unit is waiting for an answer. You cannot change it, but you can withdraw it.', ['price' => $money($current), 'unit' => $unit]) }}</p>
                            <div><x-ui.button variant="tertiary" icon="arrow-left" :href="route('negotiations.show', [$offer, 'confirm' => 'withdraw']).'#confirm'">{{ __('Withdraw my proposal') }}</x-ui.button></div>
                        </section>
                    @endif
                @endif

                {{-- The timeline: every proposal and answer, oldest first. --}}
                <section class="negotiation-section" id="history" aria-labelledby="history-title">
                    <h2 class="t-title-2" id="history-title">{{ __('History') }}</h2>
                    <ol class="negotiation-timeline" start="{{ $events->firstItem() ?? 1 }}">
                        @foreach ($events as $event)
                            <li class="negotiation-event negotiation-event--{{ $event->kind }}">
                                <p class="t-body-strong">{{ $event->describeFor($viewer, $offer) }}
                                    @if ($event->unit_price !== null)
                                        <x-ui.price :amount="$event->unit_price" :unit="$unit" />
                                    @endif
                                </p>
                                @if ($event->isProposal())
                                    <p class="t-caption t-muted">{{ __('Goods subtotal for :quantity :unit: ৳:total', ['quantity' => $offer->quantityForDisplay(), 'unit' => $unit, 'total' => PriceOffer::takaForDisplay($offer->subtotalAt((string) $event->unit_price))]) }}</p>
                                @endif
                                <p class="t-caption t-muted"><time datetime="{{ $event->created_at->toIso8601String() }}">{{ PriceOffer::timestampForDisplay($event->created_at) }}</time></p>
                            </li>
                        @endforeach
                    </ol>
                    {{ $events->links('partials.pagination') }}
                </section>
            </div>

            <aside class="stack">
                <x-ui.card class="stack stack-sm">
                    <h2 class="t-title-3">{{ __('Item') }}</h2>
                    <p class="negotiation-text">{{ $offer->item_name }}</p>
                    <p class="t-caption t-muted">{{ $offer->itemKind() === PriceOffer::KIND_CROP ? __('Crop listing') : __('Farm supply') }}</p>
                    @if ($item?->isOpenForOffers())
                        <div><x-ui.button size="md" variant="secondary" icon="external-link" :href="$item->publicUrl()">{{ __('View the item') }}</x-ui.button></div>
                    @else
                        <p class="t-callout t-muted">{{ __('The item is no longer shown to buyers.') }}</p>
                    @endif
                    <p class="t-caption t-muted">{{ __('The quantity, unit and currency (BDT) are fixed for this negotiation. To change the quantity, close it and make a new offer.') }}</p>
                </x-ui.card>
            </aside>
        </div>
    </div>

    <x-slot:scripts><script src="{{ asset('js/negotiations.js').'?v='.@filemtime(public_path('js/negotiations.js')) }}" defer></script></x-slot:scripts>
</x-layouts.app>
