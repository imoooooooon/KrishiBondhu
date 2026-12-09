{{-- App shell footer: one quiet line. Keeps the Lipighor webfont credit (docs/design-system.md §3). --}}
<footer class="app-footer">
    <p>© {{ date('Y') }} Krishi Bondhu · {{ __('CSE470 group project, BRAC University') }}</p>
    <p class="cluster">
        <a href="{{ route('home') }}">{{ __('Home page') }}</a>
        <a href="{{ route('design-system') }}">{{ __('Design system') }}</a>
        <span lang="bn"><a href="https://lipighor.com">ওয়েবফন্ট- lipighor.com</a></span>
    </p>
</footer>
