{{--
    Signed-in home (route: dashboard). Uses only what DashboardController already passes: $user (with roles),
    $negotiationsYourTurn, $ordersToProcess, $jobsYourTurn, $complaintsToReview, $recentPrices. No queries in this view.
    Layout (docs/design-system.md §5.3): greeting and quick actions → what needs attention → workspaces → account.
    IA.md §3: one workspace per role the person holds.
--}}
@use('App\Models\Role')
@use('App\Models\CropListing')
@php
    $isFarmer = $user->hasRole(Role::FARMER);
    $isSeller = $user->hasRole(Role::SELLER);
    $isContributor = $user->hasRole(Role::PRICE_CONTRIBUTOR);
    $isVet = $user->hasRole(Role::VETERINARIAN);
    $isWorker = $user->hasRole(Role::WORKER);
    $isAgent = $user->hasRole(Role::INSEMINATION_AGENT);
    $jobsWaiting = array_sum($jobsYourTurn); // F21: wage offers and agreed wages waiting for this account, both sides
    $digits = fn ($n) => CropListing::localiseDigits((string) $n);
    $today = now('Asia/Dhaka')->locale(app()->getLocale())->translatedFormat('l, j F Y');

    // Quick actions: the most common "new …" tasks for the roles held (they open as popups on wide screens).
    $quickActions = [];
    if ($isFarmer) {
        $quickActions[] = [__('Add crop listing'), route('farmer.listings.create'), 'plus'];
        $quickActions[] = [__('Register cattle'), route('cattle.create'), 'cow-head'];
        $quickActions[] = [__('Post a job'), route('farmer.jobs.create'), 'tractor'];
    }
    if ($isSeller) { $quickActions[] = [__('Add product'), route('seller.products.create'), 'store']; }
    if ($isContributor) { $quickActions[] = [__('Record a price'), route('contributor.prices.create'), 'trending-up']; }
    $quickActions[] = [__('Post a bulk request'), route('bulk-requests.create'), 'package'];
    $quickActions = array_slice($quickActions, 0, 4);
@endphp
<x-layouts.app :title="__('Dashboard')">
    <x-slot:head><link rel="stylesheet" href="{{ asset('css/dashboard.css').'?v='.@filemtime(public_path('css/dashboard.css')) }}"></x-slot:head>

    <div class="container dash">
        <header class="dash-hero">
            <div class="dash-hero__text">
                <p class="t-overline t-subtle">{{ CropListing::localiseDigits($today) }}</p>
                <h1 class="t-title-1">{{ __('Hello, :name', ['name' => $user->name]) }}</h1>
                <p class="t-muted">{{ __('This is your Krishi Bondhu home.') }}</p>
            </div>
            <div class="cluster">
                <x-ui.button variant="secondary" size="md" icon="wheat" :href="route('marketplace.index')">{{ __('View marketplace') }}</x-ui.button>
                <x-ui.button variant="secondary" size="md" icon="trending-up" :href="route('market-prices.index')">{{ __('Market prices') }}</x-ui.button>
            </div>
        </header>

        {{-- What needs this person now, then the shortest way to start something new. --}}
        <section class="dash-section" aria-labelledby="dash-attention">
            <div class="dash-section__head">
                <h2 id="dash-attention" class="t-title-2">{{ __('Needs your attention') }}</h2>
            </div>
            <div class="dash-metrics">
                    <x-ui.metric-card icon="hand-coins" tone="accent" :value="$negotiationsYourTurn" :label="__('Negotiations waiting for you')"
                        :caption="$negotiationsYourTurn > 0
                            ? trans_choice(':count negotiation is waiting for your answer.|:count negotiations are waiting for your answer.', $negotiationsYourTurn, ['count' => $digits($negotiationsYourTurn)])
                            : __('Nothing is waiting for your answer.')"
                        :href="route('negotiations.index', $negotiationsYourTurn > 0 ? ['filter' => 'your-turn'] : [])" />

                    @if ($isFarmer)
                        <x-ui.metric-card icon="package" tone="harvest" :value="$ordersToProcess['crop']" :label="__('New crop orders')"
                            :caption="$ordersToProcess['crop'] > 0 ? __('Waiting for you to start processing.') : __('No new orders.')"
                            :href="route('farmer.orders.index', $ordersToProcess['crop'] > 0 ? ['filter' => 'placed'] : [])" />
                    @endif

                    @if ($isFarmer || $isWorker)
                        {{-- F20 & F21: job applications and wage offers waiting for this account (farmer side first). --}}
                        <x-ui.metric-card icon="tractor" tone="earth" :value="$jobsWaiting" :label="__('Farm jobs and wages')"
                            :caption="$jobsWaiting > 0
                                ? trans_choice(':count job application is waiting for you.|:count job applications are waiting for you.', $jobsWaiting, ['count' => $digits($jobsWaiting)])
                                : __('Nothing is waiting for your answer.')"
                            :href="$jobsYourTurn['farmer'] > 0 ? route('farmer.jobs.index', ['filter' => 'your-turn'])
                                : ($jobsYourTurn['worker'] > 0 ? route('worker.applications.index', ['filter' => 'your-turn'])
                                : ($isFarmer ? route('farmer.jobs.index') : route('worker.applications.index')))" />
                    @endif

                    @if ($isSeller)
                        <x-ui.metric-card icon="receipt" tone="harvest" :value="$ordersToProcess['supply']" :label="__('New farm supply orders')"
                            :caption="$ordersToProcess['supply'] > 0 ? __('Waiting for you to start processing.') : __('No new orders.')"
                            :href="route('seller.orders.index', $ordersToProcess['supply'] > 0 ? ['filter' => 'placed'] : [])" />
                    @endif

                    @if ($complaintsToReview !== null)
                        {{-- F22: administrators review job complaints. --}}
                        <x-ui.metric-card icon="message-square-warning" :value="$complaintsToReview" :label="__('Job complaints')"
                            :caption="trans_choice(':count complaint needs an administrator’s action.|:count complaints need an administrator’s action.', $complaintsToReview, ['count' => $digits($complaintsToReview)])"
                            :href="route('admin.complaints.index')" />
                    @endif
            </div>
        </section>

        <div class="dash-layout">
            <section class="dash-section" aria-labelledby="dash-workspaces">
                <div class="dash-section__head">
                    <h2 id="dash-workspaces" class="t-title-2">{{ __('Your workspaces') }}</h2>
                </div>

                <div class="dash-modules">
                    @if ($isAgent)
                        {{-- F7: insemination agent workspace, the cattle farmers shared with this agent. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--earth"><x-ui.icon name="syringe" /></span>
                                <h3 class="t-title-3">{{ __('f7.workspace_title') }}</h3>
                            </header>
                            <p class="module__text">{{ __('f7.workspace_help') }}</p>
                            <div class="module__foot"><x-ui.button size="md" icon="syringe" :href="route('agent.cattle.index')">{{ __('f7.shared_cattle') }}</x-ui.button></div>
                        </article>
                    @endif

                    @if ($isFarmer)
                        {{-- F1 + F5: crop listings and the orders buyers placed with this farmer. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--harvest"><x-ui.icon name="wheat" /></span>
                                <h3 class="t-title-3">{{ __('Sell your crops') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Publish a crop lot with photos and a price per unit. Buyers see it on the marketplace.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('farmer.listings.index') }}"><x-ui.icon name="list" size="18" /><span>{{ __('My crop listings') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('farmer.orders.index', $ordersToProcess['crop'] > 0 ? ['filter' => 'placed'] : []) }}"><x-ui.icon name="package" size="18" /><span>{{ $ordersToProcess['crop'] > 0 ? __('Orders received (:count new)', ['count' => $digits($ordersToProcess['crop'])]) : __('Orders received') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" icon="plus" :href="route('farmer.listings.create')">{{ __('Add crop listing') }}</x-ui.button></div>
                        </article>

                        {{-- F6: digital cattle profiles (private herd records). --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--earth"><x-ui.icon name="cow-head" /></span>
                                <h3 class="t-title-3">{{ __('My cattle') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Keep each animal’s photo, KB ID, age, parents and health history in one private place.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('cattle.index') }}"><x-ui.icon name="cow-head" size="18" /><span>{{ __('My cattle') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                {{-- F9: check a pair's recorded family before a breeding service (opens as a popup). --}}
                                <li><a class="module__link" href="{{ route('breeding-check.create') }}" data-popup="sheet"><x-ui.icon name="network" size="18" /><span>{{ __('Breeding check') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="plus" :href="route('cattle.create')">{{ __('Register cattle') }}</x-ui.button></div>
                        </article>
                    @endif

                    {{-- F2: bulk requests. Any account can buy; the farmer view appears for farmers. --}}
                    <article class="module">
                        <header class="module__head">
                            <span class="module__icon"><x-ui.icon name="package" /></span>
                            <h3 class="t-title-3">{{ __('Bulk requests') }}</h3>
                        </header>
                        <p class="module__text">{{ $isFarmer
                            ? __('Post what you need in bulk, or offer one of your lots to buyers who need a large amount.')
                            : __('Post what you need in bulk. Farmers send offers for the whole amount, and you choose one.') }}</p>
                        <ul class="module__links" role="list">
                            <li><a class="module__link" href="{{ route('bulk-requests.index', ['view' => 'mine']) }}"><x-ui.icon name="package" size="18" /><span>{{ __('My requests') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            @if ($isFarmer)
                                <li><a class="module__link" href="{{ route('bulk-requests.index', ['view' => 'open']) }}"><x-ui.icon name="list" size="18" /><span>{{ __('Open requests') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            @endif
                        </ul>
                        <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="plus" :href="route('bulk-requests.create')">{{ __('Post a bulk request') }}</x-ui.button></div>
                    </article>

                    {{-- F3 + F5: negotiations, the cart and this account's purchases. --}}
                    <article class="module">
                        <header class="module__head">
                            <span class="module__icon"><x-ui.icon name="receipt" /></span>
                            <h3 class="t-title-3">{{ __('My purchases') }}</h3>
                        </header>
                        <p class="module__text">{{ __('Your cart and the orders you placed, with their status. You can cancel an order until the seller starts processing it.') }}</p>
                        <ul class="module__links" role="list">
                            <li><a class="module__link" href="{{ route('orders.index') }}"><x-ui.icon name="receipt" size="18" /><span>{{ __('My purchases') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            <li><a class="module__link" href="{{ route('cart.show') }}"><x-ui.icon name="shopping-cart" size="18" /><span>{{ __('Cart') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            <li><a class="module__link" href="{{ route('negotiations.index', $negotiationsYourTurn > 0 ? ['filter' => 'your-turn'] : []) }}"><x-ui.icon name="hand-coins" size="18" /><span>{{ __('My negotiations') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                        </ul>
                    </article>

                    @if ($isFarmer || $isWorker)
                        {{-- F20 & F21: farm jobs, with the wage offers and agreed wages waiting for this account. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--earth"><x-ui.icon name="tractor" /></span>
                                <h3 class="t-title-3">{{ __('Farm jobs and wages') }}</h3>
                            </header>
                            <p class="module__text">{{ $jobsWaiting > 0
                                ? trans_choice(':count job application is waiting for you.|:count job applications are waiting for you.', $jobsWaiting, ['count' => $digits($jobsWaiting)])
                                : __('Jobs, applications and wage offers. Anything that needs your answer is shown here.') }}</p>
                            <ul class="module__links" role="list">
                                @if ($isFarmer)
                                    <li><a class="module__link" href="{{ route('farmer.jobs.index', $jobsYourTurn['farmer'] > 0 ? ['filter' => 'your-turn'] : []) }}"><x-ui.icon name="tractor" size="18" /><span>{{ __('My posted jobs') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                @endif
                                @if ($isWorker)
                                    <li><a class="module__link" href="{{ route('worker.applications.index', $jobsYourTurn['worker'] > 0 ? ['filter' => 'your-turn'] : []) }}"><x-ui.icon name="briefcase" size="18" /><span>{{ __('My applications') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                @endif
                                <li><a class="module__link" href="{{ route('bookings.index') }}"><x-ui.icon name="badge-check" size="18" /><span>{{ __('My bookings') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            @if ($isWorker)
                                <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="search" :href="route('jobs.index')">{{ __('Find jobs') }}</x-ui.button></div>
                            @endif
                        </article>
                    @endif

                    @if ($isFarmer)
                        {{-- F18 & F19: veterinary visit requests, treatment history and reminders. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon"><x-ui.icon name="stethoscope" /></span>
                                <h3 class="t-title-3">{{ __('Veterinary care & treatments') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Find veterinarians for farm visits, keep treatment notes, and check follow-up reminders.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('visit-requests.index') }}"><x-ui.icon name="list" size="18" /><span>{{ __('My Visit Requests') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('treatments.index') }}"><x-ui.icon name="heart-pulse" size="18" /><span>{{ __('Treatment History') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('reminders.index') }}"><x-ui.icon name="bell" size="18" /><span>{{ __('Follow-up Reminders') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="stethoscope" :href="route('vets.index')">{{ __('Find a veterinarian') }}</x-ui.button></div>
                        </article>

                        {{-- F15: soil-based fertilizer guidance. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--earth"><x-ui.icon name="sprout" /></span>
                                <h3 class="t-title-3">{{ __('Soil and fertilizer guidance') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Describe your crop and soil to get general soil-care and fertilizer guidance. A photo is optional.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('guidance.soil.index') }}"><x-ui.icon name="list" size="18" /><span>{{ __('My soil guidance') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="sprout" :href="route('guidance.soil.create')">{{ __('Get soil guidance') }}</x-ui.button></div>
                        </article>
                    @endif

                    @if ($isVet)
                        {{-- F18: veterinarian profile and incoming farm visit requests. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon"><x-ui.icon name="stethoscope" /></span>
                                <h3 class="t-title-3">{{ __('Veterinary practice') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Manage your public doctor profile and respond to farm visit requests from farmers.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('vet.visit-requests.index') }}"><x-ui.icon name="stethoscope" size="18" /><span>{{ __('Incoming Visit Requests') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('vet.profile.edit') }}"><x-ui.icon name="user" size="18" /><span>{{ __('Veterinarian Profile') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                        </article>
                    @endif

                    @if ($isSeller)
                        {{-- F25 + F5: agricultural products and the orders received for them. --}}
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon module__icon--harvest"><x-ui.icon name="store" /></span>
                                <h3 class="t-title-3">{{ __('Sell farm supplies') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Add fertilizer, pesticide, seed or tools with a fixed price and stock. Buyers see them in Farm supplies.') }}</p>
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('seller.products.index') }}"><x-ui.icon name="package" size="18" /><span>{{ __('My products') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('seller.orders.index', $ordersToProcess['supply'] > 0 ? ['filter' => 'placed'] : []) }}"><x-ui.icon name="receipt" size="18" /><span>{{ $ordersToProcess['supply'] > 0 ? __('Orders received (:count new)', ['count' => $digits($ordersToProcess['supply'])]) : __('Orders received') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" variant="secondary" icon="plus" :href="route('seller.products.create')">{{ __('Add product') }}</x-ui.button></div>
                        </article>
                    @endif

                    @if ($isContributor)
                        {{-- F11: market price contributor workspace, with the latest own entries; special products (issue #71). --}}
                        <article class="module module--wide">
                            <header class="module__head">
                                <span class="module__icon module__icon--harvest"><x-ui.icon name="trending-up" /></span>
                                <h3 class="t-title-3">{{ __('Market prices') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Record today’s prices from your market. You can correct or withdraw your entries for 7 days.') }}</p>
                            @if ($recentPrices->isNotEmpty())
                                <div class="list-group module__list">
                                    @foreach ($recentPrices as $price)
                                        <x-ui.list-row :title="$price->itemName().' · ৳ '.$digits($price->unit_price).' / '.$price->unitLabel()"
                                            :subtitle="$price->market->displayName().' · '.$price->priceDateForDisplay().' · '.($price->is_estimate ? __('Estimate') : $price->sessionLabel())"
                                            :href="$price->canStillChange() ? route('contributor.prices.edit', $price) : null" />
                                    @endforeach
                                </div>
                            @endif
                            <ul class="module__links" role="list">
                                <li><a class="module__link" href="{{ route('contributor.prices.index') }}"><x-ui.icon name="list" size="18" /><span>{{ __('My market prices') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                                <li><a class="module__link" href="{{ route('contributor.special-products.index') }}"><x-ui.icon name="star" size="18" /><span>{{ __('My special products') }}</span><x-ui.icon name="chevron-right" size="16" class="module__chevron" /></a></li>
                            </ul>
                            <div class="module__foot"><x-ui.button size="md" icon="plus" :href="route('contributor.prices.create')">{{ __('Record a price') }}</x-ui.button></div>
                        </article>
                    @endif

                    @if ($complaintsToReview !== null)
                        <article class="module">
                            <header class="module__head">
                                <span class="module__icon"><x-ui.icon name="message-square-warning" /></span>
                                <h3 class="t-title-3">{{ __('Job complaints') }}</h3>
                            </header>
                            <p class="module__text">{{ __('Workers and farmers report problems with a booked job here. Review each one and record what was done.') }}</p>
                            <div class="module__foot"><x-ui.button size="md" icon="message-square-warning" :href="route('admin.complaints.index')">{{ __('Review complaints') }}</x-ui.button></div>
                        </article>
                    @endif
                </div>
            </section>

            <aside class="dash-aside" aria-label="{{ __('Quick actions and your account') }}">
                {{-- The most common "new …" tasks for the roles held; they open as popups on wide screens. --}}
                <x-ui.card tone="brand" class="quick-actions">
                    <x-slot:title>{{ __('Quick actions') }}</x-slot:title>
                    <ul class="quick-actions__list" role="list">
                        @foreach ($quickActions as $index => [$label, $href, $icon])
                            <li>
                                <a href="{{ $href }}" @class(['quick-action', 'quick-action--first' => $index === 0])>
                                    <span class="quick-action__icon"><x-ui.icon :name="$icon" size="18" /></span>
                                    <span class="quick-action__label">{{ $label }}</span>
                                    <x-ui.icon name="plus" size="16" class="quick-action__plus" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-ui.card>

                <x-ui.card class="account-card">
                    <div class="account-card__who">
                        @php
                            $words = preg_split('/\s+/u', trim(preg_replace('/\(.*?\)/u', '', $user->name))) ?: [];
                            $initials = mb_strtoupper(collect($words)->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join(''));
                        @endphp
                        <span class="avatar avatar--lg" aria-hidden="true">{{ $initials ?: '•' }}</span>
                        <div class="stack stack-sm">
                            <h2 id="dash-account" class="t-title-3">{{ __('Your account') }}</h2>
                            <p class="t-callout t-muted">{{ $user->name }}</p>
                        </div>
                    </div>
                    <dl class="account-card__facts">
                        <div><dt>{{ __('Mobile number') }}</dt><dd class="t-num">{{ $user->phone }}</dd></div>
                        <div><dt>{{ __('Email') }}</dt><dd>{{ $user->email ?? __('Not added') }}</dd></div>
                        <div><dt>{{ __('Language') }}</dt><dd>{{ $user->locale === 'bn' ? 'বাংলা' : 'English' }}</dd></div>
                    </dl>
                    <div class="stack stack-sm">
                        <p class="t-overline t-subtle">{{ __('Your roles') }}</p>
                        <div class="cluster">
                            @foreach ($user->roles as $role)
                                <x-ui.badge tone="success" icon="badge-check">{{ __($role->name) }}</x-ui.badge>
                            @endforeach
                        </div>
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" size="md" icon="log-out" :block="true">{{ __('Log out') }}</x-ui.button>
                    </form>
                </x-ui.card>
            </aside>
        </div>
    </div>
</x-layouts.app>
