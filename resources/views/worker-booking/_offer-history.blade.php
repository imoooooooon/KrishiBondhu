{{--
    Negotiation history (F21), oldest first. Every offer is a row of its own and is never overwritten:
    a counteroffer marks the previous one "Countered". $application with offers.proposer and offers.responder loaded.
--}}
<ol class="offer-history">
    @foreach ($application->offers as $offer)
        <li @class(['offer-history__item', 'offer-history__item--'.$offer->status])>
            <p class="cluster">
                <strong>{{ $offer->side === \App\Models\WageOffer::SIDE_FARMER ? __('Farmer\'s offer') : __('Worker\'s offer') }}</strong>
                <span class="t-muted">{{ $offer->proposer->name }}</span>
                <x-ui.badge>{{ $offer->statusLabel() }}</x-ui.badge>
            </p>
            <p><x-ui.price :amount="$offer->amount" :decimals="2" /> {{ $offer->termsLabel() }}</p>
            <p class="t-caption t-muted">
                {{ $offer->created_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j M Y, g:i a') }}
                @if ($offer->isExpired() || $offer->status === \App\Models\WageOffer::STATUS_EXPIRED)
                    · {{ __('Not answered within :hours hours', ['hours' => \App\Models\WageOffer::VALID_HOURS]) }}
                @elseif ($offer->responded_at)
                    · {{ __(':status by :name on :date', [
                        'status' => $offer->statusLabel(),
                        'name' => $offer->responder?->name,
                        'date' => $offer->responded_at->timezone(\App\Models\FarmJob::TIMEZONE)->translatedFormat('j M Y, g:i a'),
                    ]) }}
                @endif
            </p>
        </li>
    @endforeach
</ol>
