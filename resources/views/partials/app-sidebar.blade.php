{{--
    App shell sidebar (signed-in pages). Groups follow docs/IA.md §3: the person's own workspaces first (one per role
    they hold), then the shared areas. Only built routes are linked; role workspaces show only for that role.
    Each item: [route name, route patterns that mark it current, label, icon].
--}}
@use('App\Models\Role')
@php
    $user = auth()->user();
    // One query per page for the roles, on purpose: reading $user->roles would cache them on the model, so the
    // query count would differ between requests (and the menu must show the roles as they are now).
    $roles = $user->roles()->orderBy('roles.id')->get(['roles.slug', 'roles.name']);
    $has = fn (string $slug) => $roles->contains('slug', $slug);
    $groups = [];

    $groups[] = ['key' => 'overview', 'label' => null, 'items' => [
        ['dashboard', ['dashboard'], __('Dashboard'), 'layout-dashboard'],
    ]];

    if ($has(Role::FARMER)) {
        $groups[] = ['key' => 'farm', 'label' => __('My farm'), 'items' => [
            ['farmer.listings.index', ['farmer.listings.*'], __('My crop listings'), 'wheat'],
            ['farmer.orders.index', ['farmer.orders.*'], __('Orders received'), 'package'],
            ['cattle.index', ['cattle.*', 'breeding-check.*', 'inseminations.*', 'pregnancies.*'], __('My cattle'), 'cow-head'],
            ['farmer.jobs.index', ['farmer.jobs.*'], __('My posted jobs'), 'tractor'],
            ['guidance.soil.index', ['guidance.soil.*'], __('My soil guidance'), 'sprout'],
            ['treatments.index', ['treatments.*'], __('Treatment History'), 'heart-pulse'],
            ['reminders.index', ['reminders.*'], __('Follow-up Reminders'), 'bell'],
        ]];
    }
    if ($has(Role::SELLER)) {
        $groups[] = ['key' => 'seller', 'label' => __('Sell farm supplies'), 'items' => [
            ['seller.products.index', ['seller.products.*'], __('My products'), 'store'],
            ['seller.orders.index', ['seller.orders.*'], __('Orders received'), 'receipt'],
        ]];
    }
    if ($has(Role::PRICE_CONTRIBUTOR)) {
        $groups[] = ['key' => 'contributor', 'label' => __('Price recording'), 'items' => [
            ['contributor.prices.index', ['contributor.prices.*'], __('My market prices'), 'trending-up'],
            ['contributor.special-products.index', ['contributor.special-products.*'], __('My special products'), 'star'],
        ]];
    }
    if ($has(Role::VETERINARIAN)) {
        $groups[] = ['key' => 'vet', 'label' => __('Veterinary practice'), 'items' => [
            ['vet.visit-requests.index', ['vet.visit-requests.*'], __('Incoming Visit Requests'), 'stethoscope'],
            ['vet.profile.edit', ['vet.profile.*'], __('Veterinarian Profile'), 'user'],
        ]];
    }
    if ($has(Role::INSEMINATION_AGENT)) {
        // F7: the cattle farmers shared with this agent (agent.inseminations.index is still planned).
        $groups[] = ['key' => 'agent', 'label' => __('f7.workspace_title'), 'items' => [
            ['agent.cattle.index', ['agent.*'], __('f7.shared_cattle'), 'syringe'],
        ]];
    }
    if ($has(Role::WORKER)) {
        $groups[] = ['key' => 'worker', 'label' => __('My work'), 'items' => [
            ['worker.applications.index', ['worker.applications.*'], __('My applications'), 'briefcase'],
            ['worker.groups.index', ['worker.groups.*'], __('My groups'), 'users'],
        ]];
    }
    if ($has(Role::ADMIN)) {
        $groups[] = ['key' => 'admin', 'label' => __('Administration'), 'items' => [
            ['admin.complaints.index', ['admin.complaints.*'], __('Complaints to review'), 'message-square-warning'],
        ]];
    }

    $groups[] = ['key' => 'trade', 'label' => __('Buy and sell'), 'items' => [
        ['marketplace.index', ['marketplace.*'], __('Marketplace'), 'wheat'],
        ['bulk-requests.index', ['bulk-requests.*'], __('Bulk requests'), 'package'],
        ['negotiations.index', ['negotiations.*'], __('My negotiations'), 'hand-coins'],
        ['orders.index', ['orders.*', 'cart.*', 'checkout.*', 'payments.*'], __('My purchases'), 'receipt'],
        ['shop.index', ['shop.*'], __('Farm supplies'), 'store'],
    ]];
    $groups[] = ['key' => 'markets', 'label' => __('Markets'), 'items' => [
        ['market-prices.index', ['market-prices.index', 'market-prices.trends', 'special-products.*'], __('Market prices'), 'trending-up'],
        ['market-prices.compare', ['market-prices.compare'], __('Compare market prices'), 'scale'],
        ['markets.index', ['markets.*'], __('Nearby markets'), 'map-pin'],
    ]];
    $groups[] = ['key' => 'care', 'label' => __('Farm care'), 'items' => [
        ['health.index', ['health.*', 'guidance.crop-health.*', 'guidance.animal-health.*'], __('Crop and animal health'), 'leaf'],
        ['vets.index', ['vets.*', 'visit-requests.*'], __('Veterinary Doctors'), 'stethoscope'],
    ]];
    $jobItems = [['jobs.index', ['jobs.*'], __('Farm jobs'), 'tractor']];
    if ($has(Role::FARMER) || $has(Role::WORKER)) {
        $jobItems[] = ['bookings.index', ['bookings.*'], __('My bookings'), 'calendar'];
        $jobItems[] = ['complaints.index', ['complaints.*'], __('My complaints'), 'flag'];
    }
    $groups[] = ['key' => 'jobs', 'label' => __('Farm jobs'), 'items' => $jobItems];
    $groups[] = ['key' => 'account', 'label' => __('My account'), 'items' => [
        ['preferences.edit', ['preferences.*'], __('Preferences'), 'settings'],
    ]];

    $words = preg_split('/\s+/u', trim(preg_replace('/\(.*?\)/u', '', $user->name))) ?: [];
    $initials = mb_strtoupper(collect($words)->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->join(''));
    $primaryRole = $roles->first();
@endphp
<aside class="sidebar" id="app-sidebar" aria-label="{{ __('Workspace') }}" data-sidebar>
    <div class="sidebar__head">
        <a href="{{ route('home') }}" class="sidebar__brand" aria-label="{{ __('Krishi Bondhu home') }}">
            <x-ui.logo />
        </a>
        <button type="button" class="icon-btn icon-btn--plain sidebar__close" data-sidebar-close aria-label="{{ __('Close menu') }}">
            <x-ui.icon name="x" />
        </button>
    </div>

    <nav class="sidebar__nav" aria-label="{{ __('Main') }}">
        @foreach ($groups as $group)
            @php $groupActive = collect($group['items'])->contains(fn ($item) => request()->routeIs(...$item[1])); @endphp
            @if ($group['label'] === null)
                <ul class="side-nav" role="list">
                    @foreach ($group['items'] as [$route, $match, $label, $icon])
                        <li>
                            <a href="{{ route($route) }}" class="side-nav__link" @if (request()->routeIs(...$match)) aria-current="page" @endif>
                                <x-ui.icon :name="$icon" size="18" /><span>{{ $label }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <details class="side-nav__group" data-nav-group="{{ $group['key'] }}" open @if ($groupActive) data-has-current @endif>
                    <summary class="side-nav__label">
                        <span>{{ $group['label'] }}</span>
                        <x-ui.icon name="chevron-down" size="16" class="side-nav__chevron" />
                    </summary>
                    <ul class="side-nav" role="list">
                        @foreach ($group['items'] as [$route, $match, $label, $icon])
                            <li>
                                <a href="{{ route($route) }}" class="side-nav__link" @if (request()->routeIs(...$match)) aria-current="page" @endif>
                                    <x-ui.icon :name="$icon" size="18" /><span>{{ $label }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        @endforeach
    </nav>

    <div class="sidebar__foot">
        <div class="sidebar__user">
            <span class="avatar" aria-hidden="true">{{ $initials ?: '•' }}</span>
            <span class="sidebar__user-text">
                <span class="sidebar__user-name">{{ $user->name }}</span>
                @if ($primaryRole)
                    <span class="sidebar__user-role">{{ __($primaryRole->name) }}@if ($roles->count() > 1) · {{ __('+:count more', ['count' => \App\Models\CropListing::localiseDigits((string) ($roles->count() - 1))]) }}@endif</span>
                @endif
            </span>
        </div>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="icon-btn icon-btn--plain" aria-label="{{ __('Log out') }}" title="{{ __('Log out') }}">
                <x-ui.icon name="log-out" size="18" />
            </button>
        </form>
    </div>
</aside>
