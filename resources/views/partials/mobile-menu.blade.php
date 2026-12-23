{{--
    Telefon menüsü: sağdan (☰ butonunun olduğu taraftan) açılan çekmece, arkası bulanık; zemini hero resmi. Header'daki x-data'nın "menu" değeriyle açılır.
    Header'da backdrop-blur olduğu için (içindeki fixed öğeleri hapseder) body'ye taşınır.
--}}
@php
    // AppServiceProvider'daki composer verir; header başka yerden render edilirse burada hesaplanır
    $menuBackground ??= (function () {
        $image = \App\Models\Setting::many(['hero_image_mobile', 'hero_image']);
        return $image['hero_image_mobile'] ? \App\Models\ActivityImage::mediaUrl($image['hero_image_mobile'])
            : ($image['hero_image'] ? \App\Models\ActivityImage::mediaUrl($image['hero_image'], 'sm') : asset('images/hero-banner.webp'));
    })();
    $links = [
        ['route' => 'home', 'match' => 'home', 'label' => __('navbar.home'),
         'icon' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>'],
        ['route' => 'activities.index', 'match' => 'activities.*', 'label' => __('navbar.activities'),
         'icon' => '<path d="M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1.5a2.5 2.5 0 0 0 0 5V16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-1.5a2.5 2.5 0 0 0 0-5z"/>'],
        // Mağaza: yayında ürün yoksa görünmez (App\Support\Shop)
        ...(\App\Support\Shop::available() ? [['route' => 'shop.index', 'match' => 'shop.*', 'label' => __('navbar.shop'),
         'icon' => '<path d="M6 7h12l1 13H5z"/><path d="M9 7a3 3 0 0 1 6 0"/>']] : []),
        ['route' => 'cities.index', 'match' => 'cities.*', 'label' => __('navbar.cities'),
         'icon' => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'],
        ['route' => 'blog.index', 'match' => 'blog.*', 'label' => __('navbar.blog'),
         'icon' => '<path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"/><path d="M8 7h6M8 11h4"/>'],
        ...(\App\Support\PlanTrip::available() ? [['route' => 'plan', 'match' => 'plan', 'label' => __('navbar.plan'),
         'icon' => '<path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z"/><path d="M19 15l.8 2 2 .8-2 .8L19 21l-.8-2.4-2-.8 2-.8z"/>']] : []),
        ['route' => 'weather', 'match' => 'weather', 'label' => __('footer.weather'),
         'icon' => '<circle cx="9" cy="9" r="3.4"/><path d="M9 2.8v1.4M2.8 9h1.4M4.6 4.6l1 1M13.4 4.6l-1 1"/><path d="M9.5 20h8.6a3.4 3.4 0 0 0 .4-6.8 5 5 0 0 0-9.6-.6A3.7 3.7 0 0 0 9.5 20z"/>'],
        ['route' => 'time', 'match' => 'time', 'label' => __('footer.time'),
         'icon' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5.2l3.3 2"/>'],
        ['route' => 'rates', 'match' => 'rates', 'label' => __('footer.rates'),
         'icon' => '<circle cx="9" cy="9" r="5.5"/><circle cx="15" cy="15" r="5.5"/><path d="M7.6 7.7c.3-.5.8-.8 1.5-.8.9 0 1.5.5 1.5 1.1 0 1.4-3 .8-3 2.2 0 .6.6 1.1 1.5 1.1.7 0 1.2-.3 1.5-.8"/>'],
        ['route' => 'contact', 'match' => 'contact', 'label' => __('footer.contact'),
         'icon' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/>'],
    ];
@endphp

<template x-teleport="body">
    <div x-show="menu" x-cloak class="fixed inset-0 z-[90] xl:hidden" @keydown.escape.window="menu = false" role="dialog" aria-modal="true" aria-label="Menu">

        {{-- BULANIK ARKA PLAN --}}
        <div x-show="menu" x-transition.opacity.duration.300ms @click="menu = false"
            class="absolute inset-0 bg-slate-950/45 backdrop-blur-md"></div>

        {{-- ÇEKMECE --}}
        <aside x-show="menu"
            x-transition:enter="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
            x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
            x-transition:leave="transition duration-200 ease-in"
            x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
            class="absolute inset-y-0 right-0 isolate w-[86%] max-w-sm overflow-hidden bg-slate-950 text-white shadow-[-20px_0_60px_-20px_rgba(2,6,23,0.6)]">

            {{-- ZEMİN: hero resmi + koyulaştırma --}}
            {{-- absolute + kaydırma içteki div'de: "fixed" kullanılırsa geçişteki transform bitince resim çekmeceye değil ekrana göre boyutlanıp sola doğru genişliyordu --}}
            <img src="{{ $menuBackground }}" alt="" aria-hidden="true" loading="lazy" decoding="async" class="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-[30%_center]">
            <div class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/80 via-slate-950/75 to-slate-950/95"></div>

            <div class="flex h-full flex-col overflow-y-auto overscroll-contain">

            {{-- ÜST --}}
            <div class="flex items-center justify-between px-5 pt-5 pb-4">
                <a href="{{ route('home') }}" class="flex items-center gap-2">
                    <img src="{{ asset('images/logo-mark.webp') }}" alt="" width="140" height="160" class="h-10 w-auto">
                    <span class="text-xl font-extrabold tracking-tight text-white">Trip<span class="text-[#C62E2E]">Spoiler</span></span>
                </a>
                <button type="button" @click="menu = false" aria-label="{{ __('search-modal.hint_close') }}"
                    class="grid size-10 place-items-center rounded-full bg-white/10 text-white ring-1 ring-white/15 backdrop-blur transition hover:bg-white/20">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18" /></svg>
                </button>
            </div>

            {{-- KAMPANYALAR (yayında varsa) --}}
            @if (\App\Models\Campaign::liveCount())
                <div class="px-3 pb-2">
                    <a href="{{ route('campaigns') }}" @click="menu = false"
                        class="campaign-shine relative flex items-center gap-3.5 overflow-hidden rounded-2xl bg-gradient-to-b from-amber-300 to-amber-400 px-3 py-3.5 text-[17px] font-bold text-slate-950 shadow-lg shadow-amber-900/30">
                        <span class="grid size-10 place-items-center rounded-xl bg-white/40">
                            <svg class="campaign-wiggle size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19v4.5h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                        </span>
                        <span class="flex-1">{{ __('navbar.campaigns') }}</span>
                        <span class="grid min-w-6 place-items-center rounded-full bg-[#C62E2E] px-1.5 text-xs font-extrabold leading-6 text-white">{{ \App\Models\Campaign::liveCount() }}</span>
                    </a>
                </div>
            @endif

            {{-- BAĞLANTILAR --}}
            <nav class="px-3">
                @foreach ($links as $link)
                    @php($active = request()->routeIs($link['match']))
                    <a href="{{ route($link['route']) }}" @click="menu = false"
                        @class(['flex items-center gap-3.5 rounded-2xl px-3 py-2.5 text-[16px] font-semibold transition',
                                'bg-white/15 text-white ring-1 ring-white/15 backdrop-blur' => $active, 'text-white/90 hover:bg-white/10' => !$active])>
                        <span @class(['grid size-10 place-items-center rounded-xl', 'bg-[#C62E2E] text-white' => $active, 'bg-white/10 text-white/80' => !$active])>
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $link['icon'] !!}</svg>
                        </span>
                        <span class="flex-1">{{ $link['label'] }}</span>
                        <svg class="size-4 text-white/40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
                    </a>
                @endforeach
            </nav>

            <div class="px-5 pt-4">
                <a href="{{ route('activities.index') }}" @click="menu = false"
                    class="flex items-center justify-center rounded-2xl bg-[#C62E2E] px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#C62E2E]/20 transition hover:bg-[#A82424]">
                    {{ __('navbar.cta') }}
                </a>
            </div>

            {{-- DİL --}}
            <div class="mt-6 border-t border-white/10 px-5 pt-5">
                <p class="mb-3 text-[11px] font-bold uppercase tracking-[0.14em] text-white/55">{{ __('navbar.language') }}</p>
                <div class="grid grid-cols-3 gap-2">
                    @foreach (LaravelLocalization::getSupportedLocales() as $localeCode => $properties)
                        <a href="{{ \App\Support\LocalUrl::to($localeCode) }}" hreflang="{{ $localeCode }}"
                            @class(['truncate rounded-xl px-2 py-2 text-center text-xs font-medium ring-1 transition',
                                    'bg-white text-slate-900 ring-white' => app()->getLocale() == $localeCode,
                                    'text-white/85 ring-white/20 bg-white/5 backdrop-blur hover:bg-white/15' => app()->getLocale() != $localeCode])>
                            {{ $properties['native'] }}
                        </a>
                    @endforeach
                </div>
            </div>

            {{-- SOSYAL --}}
            <div class="mt-auto flex flex-wrap items-center gap-2.5 px-5 pt-8 pb-6">
                {{-- markaların kendi renkleri (App\Support\Socials) --}}
                @foreach (\App\Support\Socials::all() as [$name, $url, , $icon, $tone])
                    <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $name }}" title="{{ $name }}"
                        class="grid size-9 place-items-center rounded-full text-white ring-1 ring-white/20 transition duration-300 hover:scale-110 {{ $tone }}">
                        <svg class="size-[18px]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg>
                    </a>
                @endforeach
                <span class="mt-2 w-full text-xs text-white/50">© {{ date('Y') }} TripSpoiler</span>
            </div>
            </div>
        </aside>
    </div>
</template>
