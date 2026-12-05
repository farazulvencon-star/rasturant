@php use Modules\Media\Models\Media; @endphp
    <!doctype html>
<html lang="{{ setting('default_locale', config('app.locale', 'en')) }}"
      dir="{{ isRtl(setting('default_locale', config('app.locale', 'en'))) ? 'rtl' : 'ltr' }}"
      data-loader-theme="{{ setting('default_theme_mode', 'light') }}">
<head>
    <meta charset="UTF-8"/>
    <link
        href="{{ Media::getCacheMedia(setting('favicon'))?->url ?: asset('favicon.png?v=2') }}"
        rel="icon"
    />
    <link
        href="{{ Media::getCacheMedia(setting('favicon'))?->url ?: asset('favicon.ico?v=2') }}"
        rel="shortcut icon"
    />
    <meta
        content="width=device-width, initial-scale=1.0"
        name="viewport"
    />
    <meta
        content="#ffffff"
        name="theme-color"
    />
    <meta
        content="yes"
        name="mobile-web-app-capable"
    />
    <meta
        content="yes"
        name="apple-mobile-web-app-capable"
    />
    <link
        href="{{ Media::getCacheMedia(setting('logo'))?->url ?: asset('logo.png') }}"
        rel="apple-touch-icon"
    />
    <title>{{config('app.name')}} – Restaurant POS</title>
    <script>
        // Read the same preference as appStore before the first loader paint.
        (() => {
            const root = document.documentElement;
            const supportedLocales = {{ \Illuminate\Support\Js::from(supportedLocaleKeys()) }};
            let mode = root.dataset.loaderTheme;

            try {
                const savedMode = localStorage.getItem('theme_mode');
                if (['light', 'dark', 'system'].includes(savedMode)) {
                    mode = savedMode;
                }
                const savedLocale = localStorage.getItem('current_locale');
                if (supportedLocales.includes(savedLocale)) {
                    root.lang = savedLocale;
                    root.dir = savedLocale === 'ar' || savedLocale.startsWith('ar-') ? 'rtl' : 'ltr';
                }
            } catch {
                // Storage may be unavailable; retain the restaurant default.
            }

            root.dataset.loaderTheme = ['light', 'dark', 'system'].includes(mode) ? mode : 'light';
        })();
    </script>
    <link
        href="/loader.css"
        rel="stylesheet"
        type="text/css"
    />
</head>
<body>
<div id="app">
    <div
        id="loading-bg"
        aria-live="polite"
        aria-label="{{ config('app.name') }}"
        role="status"
    >
        <div class="kitchen-loader">
            <div class="kitchen-loader__scene">
                <div class="brand-loader__plate">
                    <img
                        src="{{ Media::getCacheMedia(setting('logo'))?->url ?: asset('logo.png') }}"
                        alt="{{ config('app.name') }}"
                        class="brand-loader__logo"
                    />
                </div>
            </div>
            <div class="brand-loader__bars" aria-hidden="true">
                <span></span>
                <span></span>
                <span></span>
                <span></span>
                <span></span>
            </div>
            <div class="kitchen-loader__progress" aria-hidden="true"><span></span></div>
        </div>
    </div>
</div>
@vite('resources/js/app.ts')
</body>
</html>
