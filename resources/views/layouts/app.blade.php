<!DOCTYPE html>
<html lang="{{ $locale ?? app()->getLocale() }}" dir="{{ $dir ?? (app()->getLocale() === 'ar' ? 'rtl' : 'ltr') }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0E294B">
    <title>@yield('title', __('artlink.site_name') . ' — ' . __('artlink.tagline'))</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@600;700;800&family=IBM+Plex+Sans+Arabic:wght@400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/artlink.css">
</head>
<body class="artlink-body">
    @php
        $currentLocale = $locale ?? app()->getLocale();
        $switchLocale = $altLocale ?? ($currentLocale === 'ar' ? 'en' : 'ar');
        $switchUrl = request()->fullUrlWithQuery(['lang' => $switchLocale]);
        $logoPath = $brand['logo_path'] ?? '/assets/logo-artlink.svg';
    @endphp

    <header class="site-header">
        <div class="container header-inner">
            <a class="brand-link" href="{{ route('catalog.index', ['lang' => $currentLocale]) }}" aria-label="Artlink">
                <img class="brand-logo" src="{{ $logoPath }}" alt="Artlink" width="144" height="38">
            </a>

            <nav class="site-nav" aria-label="Primary Navigation">
                <a class="nav-link" data-i18n-key="nav_explore" href="{{ route('catalog.index', ['lang' => $currentLocale]) }}">
                    {{ __('artlink.nav_explore') }}
                </a>
                <a class="lang-switch" data-artlink-lang-switch="1" data-next-lang="{{ $switchLocale }}" href="{{ $switchUrl }}" hreflang="{{ $switchLocale }}">
                    {{ __('artlink.switch_language') }}
                </a>
            </nav>
        </div>
    </header>

    <div class="network-status-banner" data-artlink-network-banner="1" role="status" aria-live="polite" hidden></div>

    <main class="site-main">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container footer-inner">
            <div class="footer-brand">
                <img class="footer-logo" src="{{ $logoPath }}" alt="Artlink" width="120" height="32">
                <p class="footer-tagline">{{ __('artlink.tagline') }}</p>
            </div>
            <div class="footer-meta">
                <p class="footer-copy">&copy; {{ date('Y') }} {{ __('artlink.footer_rights') }}</p>
            </div>
        </div>
    </footer>

    <script src="/assets/js/artlink.js" nonce="{{ $cspNonce ?? '' }}" defer></script>
</body>
</html>
