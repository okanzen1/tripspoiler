{{--
    Telefon menüsü: sağdan (☰ butonunun olduğu taraftan) açılan çekmece, arkası bulanık; zemini hero resmi. Header'daki x-data'nın "menu" değeriyle açılır.
    Header'da backdrop-blur olduğu için (içindeki fixed öğeleri hapseder) body'ye taşınır.
    Menünün HTML'i sayfaya yazılmaz (her sayfada ~9 KB): resources/js/mobile-menu.js'teki sabit şablon x-html ile kurulur,
    sayfaya özgü veriler ($menu) x-data'dan okunur. Menüdeki bütün sayfalar footer'da gerçek <a> olarak da var.
--}}
@php
    // AppServiceProvider'daki composer verir; header başka yerden render edilirse burada hesaplanır
    $menuBackground ??= (function () {
        $image = \App\Models\Setting::many(['hero_image_mobile', 'hero_image']);
        return $image['hero_image_mobile'] ? \App\Models\ActivityImage::mediaUrl($image['hero_image_mobile'])
            : ($image['hero_image'] ? \App\Models\ActivityImage::mediaUrl($image['hero_image'], 'sm') : asset('images/hero-banner.webp'));
    })();
    $links = [
        ['route' => 'home', 'match' => 'home', 'label' => __('navbar.home')],
        ['route' => 'activities.index', 'match' => 'activities.*', 'label' => __('navbar.activities')],
        ...(\App\Support\TravelLinks::available('hotel') ? [['route' => 'hotels.index', 'match' => 'hotels.*', 'label' => __('hotels.nav')]] : []),
        // Mağaza: yayında ürün yoksa görünmez (App\Support\Shop)
        ...(\App\Support\Shop::available() ? [['route' => 'shop.index', 'match' => 'shop.*', 'label' => __('navbar.shop')]] : []),
        ['route' => 'cities.index', 'match' => 'cities.*', 'label' => __('navbar.cities')],
        ['route' => 'blog.index', 'match' => 'blog.*', 'label' => __('navbar.blog')],
        ...(\App\Support\PlanTrip::available() ? [['route' => 'plan', 'match' => 'plan', 'label' => __('navbar.plan')]] : []),
        ['route' => 'weather', 'match' => 'weather', 'label' => __('footer.weather')],
        ['route' => 'time', 'match' => 'time', 'label' => __('footer.time')],
        ['route' => 'rates', 'match' => 'rates', 'label' => __('footer.rates')],
        ['route' => 'contact', 'match' => 'contact', 'label' => __('footer.contact')],
    ];
    // Menünün HTML'i resources/js/mobile-menu.js'te (sabit, dilden bağımsız); sayfaya özgü her şey bu kısa listede:
    // zemin resmi, adresler, yazılar, bağlantılar (adres, yazı, ikon adı, bu sayfada mı), kampanya. İkonlar
    // resources/js/section-nav-icons.js'te ("menu:" + route adı), sosyal hesaplar resources/js/social-icons.js'te (tsSocials)
    $campaigns = \App\Models\Campaign::liveCount();
    $menu = [
        'bg' => $menuBackground,
        'home' => route('home'),
        'logo' => asset('images/logo-mark.webp'),
        'close' => __('search-modal.hint_close'),
        'camp' => $campaigns ? ['u' => route('campaigns'), 'l' => __('navbar.campaigns'), 'n' => $campaigns] : null,
        'links' => array_map(fn ($link) => ['u' => route($link['route']), 'l' => $link['label'], 'n' => 'menu:' . $link['match'], 'a' => request()->routeIs($link['match'])], $links),
        'act' => route('activities.index'),
        'cta' => __('navbar.cta'),
        'lang' => __('navbar.language'),
        'year' => date('Y'),
    ];
@endphp

{{-- tek tırnaklı öznitelik: JSON'daki çift tırnaklar kaçışsız kalır --}}
<template x-teleport="body">
    <div x-show="menu" x-cloak class="fixed inset-0 z-[90] xl:hidden" @keydown.escape.window="menu = false" role="dialog" aria-modal="true" aria-label="Menu"
        x-data='{ m: {!! json_encode($menu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP) !!} }' x-html="tsMobileMenu"></div>
</template>
