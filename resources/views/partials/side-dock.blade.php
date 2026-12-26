{{--
    Masaüstü yan menüsü: header sayfayla yukarı kaydıktan sonra (anasayfada hero bitince, diğer sayfalarda header
    geçilince) sağda belirir. Telefon/tablette yok; orada header sabit kalır.
    Açık/kapalı, sıra ve eklenen düğmeler panelden: Yönetim › Site düzeni › Site kılavuzu (App\Support\SideDock).
--}}
@php
    $dockKeys = \App\Support\SideDock::keys();
    // Küçük yuvarlaklar; en altta büyük kırmızı Aktiviteler. İkonlar resources/js/section-nav-icons.js'te ("dock:" + route adı)
    $dock = [
        [__('navbar.home'), route('home'), 'home'],
        [__('navbar.cities'), route('cities.index'), 'cities.*'],
        [__('navbar.blog'), route('blog.index'), 'blog.*'],
        ...(\App\Support\PlanTrip::available() ? [[__('navbar.plan'), route('plan'), 'plan']] : []),
    ];
    // Gezgin araçları: hava durumu, yerel saat, döviz kurları (biraz daha küçük yuvarlaklar)
    $tools = [
        [__('footer.weather'), route('weather'), 'weather'],
        [__('footer.time'), route('time'), 'time'],
        [__('footer.rates'), route('rates'), 'rates'],
        [__('footer.contact'), route('contact'), 'contact'],
    ];
    // x-for için: adres, yazı, ikon adı (resources/js/section-nav-icons.js), bu sayfada mı, yuvarlağın sınıfları, ikonun boyutu
    $items = [];
    foreach ($dock as [$label, $url, $match]) {
        $active = request()->routeIs($match);
        $items[strtok($match, '.')] = ['u' => $url, 'l' => $label, 'n' => 'dock:' . $match, 'a' => $active, 's' => 'size-[22px]', 'c' => \Illuminate\Support\Arr::toCssClasses([
            'group relative grid size-12 place-items-center rounded-full transition duration-300 hover:-translate-x-1 rtl:hover:translate-x-1',
            // renkli ikon, beyaz zemin; seçili sayfada yuvarlak o renkle dolar (App\Support\NavColors)
            \App\Support\NavColors::active($match) . ' ring-2 ring-white' => $active,
            'bg-white ring-1 ring-slate-200/80 shadow-[0_10px_26px_-12px_rgba(15,23,42,0.35)] ' . \App\Support\NavColors::icon($match) => !$active,
        ])];
    }
    // gezgin araçları: biraz küçük
    foreach ($tools as [$label, $url, $match]) {
        $active = request()->routeIs($match);
        $colored = $match === 'contact';
        $items[$match] = ['u' => $url, 'l' => $label, 'n' => 'dock:' . $match, 'a' => $active, 's' => 'size-[19px]', 'c' => \Illuminate\Support\Arr::toCssClasses([
            'group relative grid size-10 place-items-center rounded-full ring-1 shadow-[0_10px_26px_-12px_rgba(15,23,42,0.35)] transition duration-300 hover:-translate-x-1 rtl:hover:translate-x-1',
            // İletişim: renkli (mavi) yuvarlak
            'bg-gradient-to-br from-sky-400 to-blue-700 text-white ring-white shadow-[0_12px_26px_-10px_rgba(29,78,216,0.8)]' => $colored,
            'ring-offset-2 !ring-2 !ring-[#C62E2E]' => $colored && $active,
            \App\Support\NavColors::active($match) . ' ring-white' => $active && !$colored,
            'bg-white ring-slate-200/80 ' . \App\Support\NavColors::icon($match) => !$active && !$colored,
        ])];
    }
    // Panelden eklenen düğmeler: sayfa yuvarlaklarıyla aynı; ikonun çizimi ('p') ve yeni sekme ('t') yalnızca bunlarda var
    foreach (array_diff($dockKeys, \App\Support\SideDock::BUILT_IN) as $key) {
        if ($custom = \App\Support\SideDock::custom($key)) {
            $items[$key] = ['k' => $key, 'u' => $custom['url'], 'l' => $custom['label'], 'p' => $custom['icon'], 't' => $custom['external'], 'a' => $custom['active'], 's' => 'size-[22px]', 'c' => \Illuminate\Support\Arr::toCssClasses([
                'group relative grid size-12 place-items-center rounded-full transition duration-300 hover:-translate-x-1 rtl:hover:translate-x-1',
                \App\Support\NavColors::active($custom['color']) . ' ring-2 ring-white' => $custom['active'],
                'bg-white ring-1 ring-slate-200/80 shadow-[0_10px_26px_-12px_rgba(15,23,42,0.35)] ' . \App\Support\NavColors::icon($custom['color']) => !$custom['active'],
            ])];
        }
    }
    // Görünecekler, sırayla. Art arda gelen sade düğmeler tek listede ($blocks: 'items' => [başlangıç, bitiş]) çizilir
    $shown = [];
    $blocks = [];
    foreach ($dockKeys as $key) {
        if (isset($items[$key])) {
            $shown[] = $items[$key];
            $last = array_key_last($blocks);
            if ($last !== null && $blocks[$last][0] === 'items') {
                $blocks[$last][2]++;
            } else {
                $blocks[] = ['items', count($shown) - 1, count($shown)];
            }
        } elseif (match ($key) {
            'campaigns' => \App\Models\Campaign::liveCount() > 0,
            'hotels' => \App\Support\TravelLinks::available('hotel'),
            'language', 'activities' => true,
            default => false,
        }) {
            $blocks[] = [$key];
        }
    }
    $items = $shown;
    // Oteller (panelden açıksa): Aktiviteler'in hemen üstünde, sayfa yuvarlaklarıyla aynı
    $hotelsActive = request()->routeIs('hotels.*');
    $activitiesActive = request()->routeIs('activities.*');
    // Bulunduğun sayfanın bağlantısına tıklanınca sayfa yenilenmez, yumuşakça en üste çıkar
    $toTop = "\$event.preventDefault(); window.scrollTo({ top: 0, behavior: 'smooth' })";
@endphp

@if ($blocks)
<nav aria-label="TripSpoiler" x-data="sideDock()" x-init="update()" @scroll.window.throttle.100ms="update()" @resize.window.throttle.200ms="update()"
    class="pointer-events-none fixed right-5 top-1/2 z-40 hidden -translate-y-1/2 lg:block rtl:left-5 rtl:right-auto">
    <div x-show="show" x-cloak x-data='{ items: {!! json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP) !!} }'
        x-transition:enter="transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="opacity-0 translate-x-8" x-transition:enter-end="opacity-100 translate-x-0"
        x-transition:leave="transition duration-300 ease-in" x-transition:leave-start="opacity-100 translate-x-0" x-transition:leave-end="opacity-0 translate-x-8"
        class="pointer-events-auto relative flex flex-col items-center gap-4 [@media(max-height:760px)]:gap-2">

        {{-- butonları birleştiren ince çizgi --}}
        <span aria-hidden="true" class="absolute bottom-8 left-1/2 top-4 -z-10 w-px -translate-x-1/2 bg-[#C62E2E]/35"></span>

        @foreach ($blocks as $block)
        {{-- Kampanyalar: farklı renk (turuncu-pembe), nabız gibi atan halka; yayında kampanya yoksa yok --}}
        @if ($block[0] === 'campaigns')
            @php $dealActive = request()->routeIs('campaigns'); @endphp
            <a href="{{ route('campaigns') }}" aria-label="{{ __('navbar.campaigns') }}" @if ($dealActive) aria-current="page" @click="{{ $toTop }}" @endif
                class="group relative grid size-12 place-items-center rounded-full bg-gradient-to-b from-amber-300 to-amber-400 text-slate-950 shadow-[0_12px_28px_-10px_rgba(245,158,11,0.9)] ring-2 ring-white transition duration-300 hover:-translate-x-1 hover:scale-105 rtl:hover:translate-x-1">
                <span class="absolute inset-0 -z-10 animate-ping rounded-full bg-amber-400/40 [animation-duration:2.4s]" aria-hidden="true"></span>
                <span class="campaign-shine absolute inset-0 overflow-hidden rounded-full" aria-hidden="true"></span>
                <svg class="campaign-wiggle size-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19v4.5h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                <span class="absolute -right-1 -top-1 grid size-5 place-items-center rounded-full bg-[#C62E2E] text-[10px] font-extrabold text-white shadow ring-2 ring-white">{{ \App\Models\Campaign::liveCount() }}</span>
                @if ($dealActive)
                    <span class="absolute -right-3.5 top-1/2 size-2 -translate-y-1/2 rounded-full bg-[#C62E2E] rtl:-left-3.5 rtl:right-auto"></span>
                @endif
                <span class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-slate-900/90 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition duration-200 group-hover:translate-x-0 group-hover:opacity-100 rtl:left-full rtl:right-auto rtl:ml-3 rtl:mr-0">{{ __('navbar.campaigns') }}</span>
            </a>
        @endif

        {{-- sayfalar ve gezgin araçları: liste bir kez (JSON) yazılır, yuvarlakları Alpine çizer (yan menü zaten Alpine ile
             görünür; her yuvarlağın uzun HTML'i 8 kez tekrarlanmasın). Aynı bağlantılar footer'da gerçek <a> olarak var. --}}
        @if ($block[0] === 'items')
        <template x-for="d in {{ $block[2] - $block[1] === count($items) ? 'items' : "items.slice({$block[1]}, {$block[2]})" }}" :key="d.k || d.u">
            <a :href="d.u" :target="d.t ? '_blank' : null" :rel="d.t ? 'noopener noreferrer' : null" :aria-label="d.l" :aria-current="d.a ? 'page' : null" @click="d.a && ($event.preventDefault(), window.scrollTo({ top: 0, behavior: 'smooth' }))" :class="d.c">
                <svg :class="d.s" class="transition-transform duration-300 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" x-html="d.p || tsNavIcons[d.n]"></svg>
                <template x-if="d.a">
                    <span class="absolute -right-3.5 top-1/2 size-2 -translate-y-1/2 rounded-full bg-[#C62E2E] rtl:-left-3.5 rtl:right-auto"></span>
                </template>
                <span class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-slate-900/90 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition duration-200 group-hover:translate-x-0 group-hover:opacity-100 rtl:left-full rtl:right-auto rtl:ml-3 rtl:mr-0" x-text="d.l"></span>
            </a>
        </template>
        @endif

        {{-- Dil: yuvarlağa tıklayınca diller solda açılır (en üste çıkmadan dil değiştirmek için) --}}
        @if ($block[0] === 'language')
        <div x-data="{ lang: false }" @click.outside="lang = false" @keydown.escape.window="lang = false" class="relative">
            <button type="button" @click="lang = !lang" :aria-expanded="lang" aria-label="{{ __('navbar.language') }}"
                style="{{ \App\Support\LocaleColors::gradient(app()->getLocale()) }}"
                :class="lang && 'ring-offset-2 !ring-2 !ring-[#C62E2E]'"
                class="group relative grid size-10 place-items-center rounded-full text-white ring-1 ring-white shadow-[0_10px_26px_-10px_rgba(15,23,42,0.6)] transition duration-300 hover:-translate-x-1 rtl:hover:translate-x-1 [text-shadow:0_1px_2px_rgba(0,0,0,0.45)]">
                <span class="flex flex-col items-center leading-none">
                    <svg class="size-[15px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" /></svg>
                    <span class="mt-0.5 text-[9px] font-extrabold uppercase tracking-wide">{{ app()->getLocale() }}</span>
                </span>
                <span x-show="!lang" class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-slate-900/90 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition duration-200 group-hover:translate-x-0 group-hover:opacity-100 rtl:left-full rtl:right-auto rtl:ml-3 rtl:mr-0">{{ __('navbar.language') }}</span>
            </button>
            <div x-show="lang" x-cloak
                x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 translate-x-2" x-transition:enter-end="opacity-100 translate-x-0"
                x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                class="absolute right-full top-1/2 mr-4 w-72 -translate-y-1/2 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-2xl rtl:left-full rtl:right-auto rtl:ml-4 rtl:mr-0">
                <div class="grid grid-cols-2 gap-0.5">
                    {{-- diller layouts/app'teki tek listeden (window.tsLangs) --}}
                    <template x-for="l in tsLangs" :key="l.c">
                        <a :href="l.u" :hreflang="l.c" :lang="l.c"
                            class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm"
                            :class="l.a ? 'bg-red-50 font-semibold text-[#C62E2E]' : 'text-slate-700 hover:bg-slate-50'">
                            <span class="flex min-w-0 items-center gap-2"><span class="size-2.5 shrink-0 rounded-full ring-1 ring-black/10" :style="l.g"></span><span class="truncate" x-text="l.N"></span></span>
                            <span class="text-[10px] font-semibold uppercase text-slate-400" x-text="l.c"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>

        @endif

        {{-- Oteller --}}
        @if ($block[0] === 'hotels')
            <a href="{{ route('hotels.index') }}" aria-label="{{ __('hotels.nav') }}" @if ($hotelsActive) aria-current="page" @click="{{ $toTop }}" @endif
                @class(['group relative grid size-12 place-items-center rounded-full transition duration-300 hover:-translate-x-1 rtl:hover:translate-x-1',
                    \App\Support\NavColors::active('hotels.*') . ' ring-2 ring-white' => $hotelsActive,
                    'bg-white ring-1 ring-slate-200/80 shadow-[0_10px_26px_-12px_rgba(15,23,42,0.35)] ' . \App\Support\NavColors::icon('hotels.*') => !$hotelsActive])>
                <svg class="size-[22px] transition-transform duration-300 group-hover:scale-110" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" x-html="tsNavIcons['dock:hotels.*']"></svg>
                @if ($hotelsActive)
                    <span class="absolute -right-3.5 top-1/2 size-2 -translate-y-1/2 rounded-full bg-[#C62E2E] rtl:-left-3.5 rtl:right-auto"></span>
                @endif
                <span class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-slate-900/90 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition duration-200 group-hover:translate-x-0 group-hover:opacity-100 rtl:left-full rtl:right-auto rtl:ml-3 rtl:mr-0">{{ __('hotels.nav') }}</span>
            </a>
        @endif

        {{-- Aktiviteler: büyük, kırmızı --}}
        @if ($block[0] === 'activities')
        <a href="{{ route('activities.index') }}" aria-label="{{ __('navbar.activities') }}" @if ($activitiesActive) aria-current="page" @click="{{ $toTop }}" @endif
            class="group relative mt-1 grid size-16 place-items-center rounded-full bg-[#C62E2E] text-white shadow-[0_16px_36px_-10px_rgba(198,46,46,0.7)] transition duration-300 hover:scale-105 hover:bg-[#A82424]">
            <svg class="size-8 transition-transform duration-500 group-hover:rotate-[25deg]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity=".16"/><circle cx="12" cy="12" r="9"/><path d="m15.6 8.4-2.1 5.1-5.1 2.1 2.1-5.1z" fill="currentColor" fill-opacity=".35"/><path d="m15.6 8.4-2.1 5.1-5.1 2.1 2.1-5.1z"/><path d="M12 3v1.6M12 19.4V21M3 12h1.6M19.4 12H21"/></svg>
            @if ($activitiesActive)
                <span class="absolute -right-3.5 top-1/2 size-2 -translate-y-1/2 rounded-full bg-[#C62E2E] rtl:-left-3.5 rtl:right-auto"></span>
            @endif
            <span class="pointer-events-none absolute right-full mr-3 translate-x-1 whitespace-nowrap rounded-lg bg-slate-900/90 px-2.5 py-1.5 text-xs font-semibold text-white opacity-0 shadow-lg transition duration-200 group-hover:translate-x-0 group-hover:opacity-100 rtl:left-full rtl:right-auto rtl:ml-3 rtl:mr-0">{{ __('navbar.activities') }}</span>
        </a>
        @endif
        @endforeach
    </div>
</nav>
@endif
