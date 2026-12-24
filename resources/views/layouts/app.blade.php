<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ LaravelLocalization::getCurrentLocaleDirection() }}">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link rel="icon" href="{{ asset('favicon.ico') . '?v=3' }}">

    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') . '?v=3' }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') . '?v=3' }}">

    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') . '?v=3' }}">

    @php
        // @section('title', …) kısa formu içeriği zaten e() ile kaçırır: aşağıda {!! !!} ile basılır (çift kaçış olmasın)
        $currentLocale = app()->getLocale();
        $locales = LaravelLocalization::getSupportedLocales();
        // Kayıt (yazı, aktivite, yer, şehir…) bu dile tam çevrilmemişse sayfa İngilizcenin kopyası: noindex, follow +
        // canonical İngilizce adres; hreflang'da yalnızca tam çevrildiği diller (App\Support\Translated)
        $seoLocales = \App\Support\Translated::pageLocales();
        $untranslated = \App\Support\Translated::pageUntranslated($currentLocale);
        $canonical = \App\Support\Schema::canonical($untranslated ? 'en' : null);
        // Marka eki çeviride bozulduysa ("Reisespoiler", "TripSpoiler'ı"…) "TripSpoiler" yazılır
        $pageTitle = \App\Support\Brand::fixTitle(trim($__env->yieldContent('title', 'TripSpoiler')));
        // Uzun başlıkta marka eki atılır: Google/Bing ~60 karakterden sonrasını keser ve Bing "başlık çok uzun" uyarısı verir.
        // Kısa başlıklarda " | TripSpoiler" kalır.
        if (mb_strlen(html_entity_decode($pageTitle, ENT_QUOTES)) > 60 && str_ends_with($pageTitle, ' | TripSpoiler')) {
            $pageTitle = substr($pageTitle, 0, -strlen(' | TripSpoiler'));
        }
        $pageDescription = trim($__env->yieldContent('meta_description', 'Curated city experiences, museum guides and travel insights from around the world.'));
        // Paylaşım resmi (WhatsApp, Facebook…): sayfa vermediyse o sayfanın panelden yüklenen banner'ı,
        // o da yoksa anasayfa hero resmi (PageBanner::urls zinciri), en son varsayılan resim
        $ogImage = trim($__env->yieldContent('og_image'));
        if ($ogImage === '') {
            try {
                $ogPage = strtok((string) request()->route()?->getName(), '.') ?: 'home';
                // Önbelleğe giren sayfa herkese aynı: ziyaretçinin seçtiği şehrin resmi kullanılmaz
                $ogImage = \App\Models\PageBanner::urls($ogPage, request()->attributes->get('page_cacheable') ? null : session('selected_city_id'))['desktop'];
            } catch (\Throwable) {
                $ogImage = asset('images/hero-banner.webp');
            }
        }
        $ogType = trim($__env->yieldContent('og_type')) ?: 'website';
    @endphp

    <title>{!! $pageTitle !!}</title>
    <meta name="description" content="{!! $pageDescription !!}" />
    {{-- Parametreli adres (?city=, ?type=, ?tag=…) her zaman noindex, follow: App\Support\PageSeo::robots --}}
    <meta name="robots" content="{{ $untranslated ? 'noindex, follow' : \App\Support\PageSeo::robots(trim($__env->yieldContent('robots', 'index, follow, max-image-preview:large, max-snippet:-1'))) }}" />
    <meta name="theme-color" content="#C62E2E" />
    <meta name="p:domain_verify" content="8b263291d9f5e7d042415fd68edaf422" />
    <meta name="yandex-verification" content="a7cedc75b9464208" />
    <meta name="naver-site-verification" content="0af0788e99e8c5c135c9abad5923b3171a99cd5e" />

    {{-- Blog RSS akışı (bu dilde): okuyucular ve haber platformları yeni yazıları buradan bulur --}}
    <link rel="alternate" type="application/rss+xml" title="TripSpoiler Blog" href="{{ route('blog.feed') }}" />

    {{-- Canonical (izleme parametreleri olmadan) --}}
    <link rel="canonical" href="{{ $canonical }}" />

    {{-- Hreflang --}}
    @foreach ($locales as $locale => $properties)
        @continue(!in_array($locale, $seoLocales, true))
        <link rel="alternate" hreflang="{{ $locale }}" href="{{ \App\Support\Schema::canonical($locale) }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ \App\Support\Schema::canonical('en') }}">

    {{-- Open Graph / Twitter: paylaşımda başlık, açıklama ve görsel --}}
    <meta property="og:site_name" content="TripSpoiler" />
    <meta property="og:type" content="{{ $ogType }}" />
    <meta property="og:title" content="{!! $pageTitle !!}" />
    <meta property="og:description" content="{!! $pageDescription !!}" />
    <meta property="og:url" content="{{ $canonical }}" />
    <meta property="og:image" content="{!! $ogImage !!}" />
    <meta property="og:locale" content="{{ $locales[$currentLocale]['regional'] ?? $currentLocale }}" />
    @foreach ($locales as $locale => $properties)
        @continue($locale === $currentLocale)
        <meta property="og:locale:alternate" content="{{ $properties['regional'] ?? $locale }}" />
    @endforeach
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="{!! $pageTitle !!}" />
    <meta name="twitter:description" content="{!! $pageDescription !!}" />
    <meta name="twitter:image" content="{!! $ogImage !!}" />
    @stack('meta')

    {{-- Bağlantıyı önceden aç: resimler panel sunucusundan gelir (ana alan adından veriliyorsa gerek yok: App\Support\MainDomainMedia) --}}
    @if (\App\Support\MainDomainMedia::baseUrl() === null)
    <link rel="preconnect" href="https://admin.tripspoiler.com">
    @endif
    {{-- Yazı tipi (Latin) CSS okunmadan inmeye başlasın; sayfanın en büyük görseli (ör. anasayfa kapağı) de --}}
    <link rel="preload" href="/fonts/jakarta-latin-v5.woff2" as="font" type="font/woff2" crossorigin>
    @stack('preload')
    <link rel="dns-prefetch" href="https://www.googletagmanager.com">
    <link rel="manifest" href="{{ asset('site.webmanifest') . '?v=3' }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')

    @php
        $schema = [
            '@context' => 'https://schema.org',
            // Tek Organization + WebSite düğümü (App\Support\Schema); diğer sayfalar bunlara @id ile bağlanır
            '@graph' => [\App\Support\Schema::organization(), \App\Support\Schema::website()],
        ];
    @endphp

    @jsonld($schema)
    {{-- Sürüm sabit: "3.x.x" her yeni sürümü habersiz çeker (bozulma / tedarik zinciri riski) --}}
    {{-- Google Analytics: yalnızca ziyaretçi çerezleri kabul ettiyse yüklenir (partials/cookie-consent) --}}
    <script>
        window.dataLayer = window.dataLayer || [];
        function gtag() { dataLayer.push(arguments); }
        window.tsLoadAnalytics = function () {
            if (window.tsAnalyticsLoaded) return;
            window.tsAnalyticsLoaded = true;
            var s = document.createElement('script');
            s.async = true;
            s.src = 'https://www.googletagmanager.com/gtag/js?id=G-VKGSGTFYD1';
            document.head.appendChild(s);
            gtag('js', new Date());
            gtag('config', 'G-VKGSGTFYD1', { anonymize_ip: true });
        };
        if (document.cookie.split('; ').indexOf('ts_consent=all') !== -1) window.tsLoadAnalytics();
    </script>

</head>

<body class="bg-white text-slate-900 antialiased min-h-screen flex flex-col">

    {{-- 12 dil bir kez yazılır: header, telefon menüsü ve yan menüdeki dil açılır listeleri bundan çizilir (Alpine x-for).
         Eskiden her liste 12 bağlantıyı ayrı ayrı basıyordu (sayfa başına ~25 KB). Arama motorlarının izlediği dil
         bağlantıları footer'da ve <head>'deki hreflang'larda gerçek <a> / <link> olarak durur. --}}
    <script>window.tsLangs = {!! json_encode(collect($locales)->map(fn ($p, $code) => [
        'c' => $code,
        'u' => \App\Support\LocalUrl::to($code),
        'n' => $p['native'],
        'N' => \Illuminate\Support\Str::ucfirst($p['native']),
        'g' => \App\Support\LocaleColors::gradient($code),
        'a' => $code === $currentLocale,
    ])->values(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!};</script>

    @include('partials.announcement-bar')
    @include('partials.rates-bar')
    @include('partials.header')
    @include('partials.side-dock')

    <main class="flex-1">
        @yield('content')
    </main>
    

    {{-- Yılbaşı süsü (1 Aralık – 6 Ocak; panel: Bölümler › Yılbaşı süsü) --}}
    @if ((now()->month === 12 || (now()->month === 1 && now()->day <= 6)) && \App\Support\SiteSections::enabled('xmas'))
        @include('partials.xmas')
    @endif
    @stack('scripts')
    
    @include('partials.partners-strip')
    @include('partials.footer')
    @include('partials.cookie-consent')

    {{-- Dil değişince sayfa aynı yerde kalsın: kodu resources/js/components.js'te (önbelleğe alınır) --}}

    {{-- Kartlarda tekrar eden ikonların çizimi bir kez (App\Support\Icon): sayfada kullanılanlar; en sonda, hepsi çizildikten sonra --}}
    {!! \App\Support\Icon::sprite() !!}
</body>

</html>
