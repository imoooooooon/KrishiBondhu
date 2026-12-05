{{--
    "Correct a special product" (route contributor.special-products.edit, own, within the correction window). Issue #71.
    Two actions, each sending the version this page was opened with: correct (PATCH) or withdraw (DELETE after an
    explicit confirmation and a reason; hidden everywhere, kept in the database). "Withdraw" reloads this page with
    ?confirm=withdraw; nothing changes on a GET. No JavaScript needed.
--}}
<x-layouts.app :title="__('Correct a special product')" narrow>
    <x-slot:head>
        <link rel="stylesheet" href="{{ asset('css/special-products.css').'?v='.@filemtime(public_path('css/special-products.css')) }}">
    </x-slot:head>

    <x-ui.page-header :title="__('Correct a special product')" :subtitle="$special->market->label().' · '.$special->seenOnForDisplay()">
        <x-slot:breadcrumbs>
            <a href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
            <x-ui.icon name="chevron-right" size="14" />
            <a href="{{ route('contributor.special-products.index') }}">{{ __('My special products') }}</a>
        </x-slot:breadcrumbs>
    </x-ui.page-header>

    <p class="t-caption t-muted mb-6">{{ __('Wrong market or day? Withdraw it and record it again.') }}</p>

    @if ($errors->has('version') || $errors->has('confirm_withdraw') || $errors->has('withdrawal_reason'))
        <x-ui.alert tone="danger" role="alert" class="mb-6" :title="__('This was not done')">
            <ul class="stack stack-sm">
                @foreach ([...$errors->get('version'), ...$errors->get('confirm_withdraw'), ...$errors->get('withdrawal_reason')] as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('contributor.special-products.update', $special) }}" enctype="multipart/form-data" class="stack stack-lg">
        @csrf
        @method('PATCH')
        <input type="hidden" name="version" value="{{ old('version', $special->version) }}">

        @include('contributor.special-products._form')

        <div class="cluster">
            <x-ui.button type="submit" icon="check">{{ __('Save correction') }}</x-ui.button>
            <x-ui.button variant="tertiary" :href="route('contributor.special-products.index')">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>

    @if ($confirmWithdraw)
        <section class="card stack stack-sm mt-8" id="withdraw-confirmation" aria-labelledby="withdraw-title" tabindex="-1">
            <h2 class="t-title-3" id="withdraw-title">{{ __('Withdraw this special product?') }}</h2>
            <p class="t-callout">{{ __('It will disappear from the home page, its page and your list. It stays in the database with your reason.') }}</p>
            <form method="POST" action="{{ route('contributor.special-products.destroy', $special) }}" class="stack stack-sm">
                @csrf @method('DELETE')
                <input type="hidden" name="confirm_withdraw" value="1">
                <input type="hidden" name="version" value="{{ $special->version }}">
                <x-ui.field name="withdrawal_reason" :label="__('Why are you withdrawing it?')" maxlength="200" required
                    :hint="__('For example: wrong market, or I recorded it twice.')" />
                <div class="cluster">
                    <x-ui.button type="submit" size="md" variant="danger" icon="trash-2">{{ __('Withdraw special product') }}</x-ui.button>
                    <x-ui.button size="md" variant="tertiary" :href="route('contributor.special-products.edit', $special)">{{ __('Cancel') }}</x-ui.button>
                </div>
            </form>
        </section>
    @else
        <section class="stack stack-sm mt-8" aria-labelledby="withdraw-heading">
            <h2 class="t-title-3" id="withdraw-heading">{{ __('Withdraw this special product') }}</h2>
            <p class="t-callout t-muted">{{ __('Use this if it is wrong in a way a correction cannot fix. It is kept in the database, not erased.') }}</p>
            <div><x-ui.button size="md" variant="danger" icon="trash-2" :href="route('contributor.special-products.edit', [$special, 'confirm' => 'withdraw']).'#withdraw-confirmation'">{{ __('Withdraw special product') }}</x-ui.button></div>
        </section>
    @endif
</x-layouts.app>
