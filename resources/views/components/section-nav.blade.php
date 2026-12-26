{{--
    Telefon/tablet bölüm kılavuzu: sayfanın bölümleri (panelde Sayfalar › sayfa › Bölümler'de açık olanlar, verilen sırayla).
    Sağ altta "Bölümler" düğmesi (sayfanın üstündeki banner geçilince görünür) okunan bölümün ikonunu gösterir; dokununca liste açılır, bölüme kayar. "Başa dön" banner'a çıkar.
    Bölüm içeriği boşsa (ör. soru yok) sayfada çizilmez, kılavuzda da görünmez. Masaüstünde yok (orada yan menü var).
    Yan menüyle aynı panel ayarına bağlı (Yönetim › Site düzeni › Site kılavuzu, App\Support\SideDock): kapalıysa düğme hiç yok; pasif sayfalar listede çıkmaz, eklenen düğmeler araçların yanında.
--}}
@props(['page', 'guideSections' => null, 'keys' => null, 'extra' => []])

@php
    $dockKeys = \App\Support\SideDock::keys();
    $on = fn (array $page) => in_array(strtok($page[2], '.'), $dockKeys, true);
    // İkonlar resources/js/section-nav-icons.js'te (tsNavIcons); burada yalnızca hangi bölümlerin sabit ikonu olduğu
    $iconKeys = ['top', 'popular', 'blog', 'city_entry', 'faq', 'weather', 'time', 'reviews', 'social', 'steps', 'city_facts', 'city_places', 'intro', 'features', 'about_story', 'about_how', 'about_values', 'about_cta'];
    // sayfanın ana içeriğinin ikonu (aktivite listesi, yorum listesi, diğerleri: yazı)
    $mainIcon = 'main_' . (in_array($page, ['activities', 'reviews'], true) ? $page : 'default');

    // Sitenin sayfaları (masaüstündeki yan menüyle aynı ikonlar); yayında kampanya varsa Fırsatlar da
    $pages = array_values(array_filter([
        \App\Models\Campaign::liveCount() ? [__('navbar.campaigns'), route('campaigns'), 'campaigns', 'deal'] : null,
        [__('navbar.home'), route('home'), 'home', null],
        [__('navbar.cities'), route('cities.index'), 'cities.*', null],
        [__('navbar.blog'), route('blog.index'), 'blog.*', null],
        \App\Support\TravelLinks::available('hotel') ? [__('hotels.nav'), route('hotels.index'), 'hotels.*', null] : null,
        [__('navbar.activities'), route('activities.index'), 'activities.*', 'main'],
    ], fn ($page) => $page && $on($page)));
    // gezgin araçları (ikinci satır)
    $toolPages = array_values(array_filter([
        [__('footer.weather'), route('weather'), 'weather', null],
        [__('footer.time'), route('time'), 'time', null],
        [__('footer.rates'), route('rates'), 'rates', null],
    ], $on));

    // bölüm: [anahtar, yazı, ikon] — ikon null ise tsNavIcons'tan (anahtar ya da $mainIcon)
    $items = [['top', __('section-nav.top'), null]];
    foreach ($keys ?? \App\Support\PageSections::content($page) as $key) {
        if ($key === 'main') {
            // sayfanın kendi bölümleri (ör. blog yazısının başlıkları) verildiyse "ana içerik" yerine onlar
            if ($extra) {
                array_push($items, ...$extra);
                continue;
            }
            $items[] = [$key, __('section-nav.main_' . $page), null];
            continue;
        }
        if (str_starts_with($key, 'guide:')) {
            $guide = $guideSections?->get((int) substr($key, 6));
            if (!$guide) {
                continue;
            }
            $items[] = [$key, $guide->topic->name, \App\Support\FeatureIcons::svg($guide->topic->icon, 'size-[22px]')];
            continue;
        }
        if ($key === 'hotels') { // ana sayfadaki "şehir şehir oteller"; yazısı lang/…/travel.php
            $items[] = [$key, __('travel.hotel.section'), null];
        } elseif (in_array($key, $iconKeys, true)) {
            $items[] = [$key, __('section-nav.' . $key), null];
        }
    }
@endphp

@php
    // x-for için kısa listeler: bölümler (anahtar, yazı, ikon ya da ikon adı) ve sayfa bağlantıları (adres, yazı, ikon adı, burada mı, sınıflar)
    $navLink = fn (string $size) => function (array $page) use ($size) {
        [$label, $url, $match, $style] = $page;
        $here = request()->routeIs($match);

        return ['u' => $url, 'l' => $label, 'n' => 'page:' . $match, 'h' => $here, 'c' => \Illuminate\Support\Arr::toCssClasses([
            $size,
            'bg-gradient-to-b from-amber-300 to-amber-400 text-slate-950 shadow-[0_8px_18px_-8px_rgba(245,158,11,0.9)]' => $style === 'deal',
            'bg-[#C62E2E] text-white shadow-[0_8px_18px_-8px_rgba(198,46,46,0.8)]' => $style === 'main',
            \App\Support\NavColors::active($match) => $here && $style === null,
            'bg-white ring-1 ring-slate-200 ' . \App\Support\NavColors::icon($match) => !$here && $style === null,
            'ring-2 ring-offset-2 ring-[#C62E2E]' => $here && $style !== null,
        ])];
    };
    $navData = [
        'items' => array_map(fn ($item) => ['k' => $item[0], 'l' => $item[1]] + ($item[2] === null ? ($item[0] === 'main' ? ['n' => $mainIcon] : []) : ['i' => (string) $item[2]]), $items),
        'pages' => array_map($navLink('grid size-11 place-items-center rounded-full transition'), $pages),
        'tools' => array_map($navLink('grid size-8 shrink-0 place-items-center rounded-full transition'), $toolPages),
    ];
    // Panelden eklenen düğmeler: araçlarla aynı satırda; ikonun çizimi ('p') ve yeni sekme ('t') yalnızca bunlarda var
    foreach (array_diff($dockKeys, \App\Support\SideDock::BUILT_IN) as $key) {
        if ($custom = \App\Support\SideDock::custom($key)) {
            $navData['tools'][] = ['k' => $key, 'u' => $custom['url'], 'l' => $custom['label'], 'p' => $custom['icon'], 't' => $custom['external'], 'h' => $custom['active'],
                'c' => 'grid size-8 shrink-0 place-items-center rounded-full transition ' . ($custom['active'] ? \App\Support\NavColors::active($custom['color'])
                    : 'bg-white ring-1 ring-slate-200 ' . \App\Support\NavColors::icon($custom['color']))];
        }
    }
@endphp

@if ($dockKeys)
    {{-- tek tırnaklı öznitelik: JSON'daki çift tırnaklar kaçışsız kalır --}}
    <div x-data='sectionNav({!! json_encode($navData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP) !!})'
        @scroll.window.throttle.120ms="update()" @resize.window.throttle.200ms="update()" @keydown.escape.window="open = false"
        data-section-nav-root class="lg:hidden">

        {{-- arka plan (liste açıkken) --}}
        <div x-show="open" x-cloak x-transition.opacity.duration.200ms @click="open = false" class="fixed inset-0 z-[55] bg-slate-950/30 backdrop-blur-[2px]"></div>

        <div x-show="show || open" x-cloak
            x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition duration-200 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 translate-y-4"
            :style="`bottom: ${20 + lift}px`"
            class="fixed bottom-5 right-4 z-[56] flex flex-col items-end gap-3 transition-[bottom] duration-300 rtl:left-4 rtl:right-auto">

            {{-- liste --}}
            <nav x-show="open" x-cloak aria-label="{{ __('section-nav.title') }}"
                x-data="sectionNavList()"
                x-effect="if (open) $nextTick(() => { const l = $refs.list, a = l.querySelector('[data-current]'); if (a) l.scrollTop = a.offsetTop - l.clientHeight / 2 + a.offsetHeight / 2; edges() })"
                x-transition:enter="transition duration-250 ease-[cubic-bezier(0.22,1,0.36,1)]" x-transition:enter-start="opacity-0 scale-95 translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 scale-95"
                class="relative flex max-h-[74vh] w-[18.5rem] origin-bottom-right flex-col overflow-hidden rounded-[26px] bg-white shadow-[0_30px_70px_-20px_rgba(2,6,23,0.55)] ring-1 ring-slate-200 rtl:origin-bottom-left">
                <p class="flex shrink-0 items-center justify-between px-5 pb-2 pt-4 text-[11px] font-bold uppercase tracking-[0.18em] text-slate-400">
                    {{ __('section-nav.title') }}
                    <span x-show="!atTop || !atEnd" class="inline-flex items-center gap-1 normal-case tracking-normal text-slate-400">
                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 9l4-4 4 4M8 15l4 4 4-4"/></svg>{{ __('section-nav.scroll') }}
                    </span>
                </p>
                <div class="relative flex min-h-0 flex-1 flex-col">
                {{-- üstte/altta solma: kaydırılacak yer olduğunu gösterir --}}
                <div x-show="!atTop" x-transition.opacity class="pointer-events-none absolute inset-x-0 top-0 z-10 h-8 bg-gradient-to-b from-white to-transparent"></div>
                <ul x-ref="list" @scroll="edges()" class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain pb-2 pl-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" :class="scrollable ? 'pr-5' : 'pr-2'">
                    {{-- bölümleri birleştiren ince çizgi (yan menüdeki gibi) --}}
                    <span aria-hidden="true" class="absolute bottom-6 left-[29px] top-6 w-px bg-[#C62E2E]/25 rtl:left-auto rtl:right-[29px]"></span>
                    {{-- satırlar x-for ile (liste sectionNav'a verilen JSON'da): her satırın uzun HTML'i tekrar tekrar yazılmasın --}}
                    <template x-for="it in items" :key="it.k">
                        <li x-show="has(it.k)" :data-current="active === it.k ? '' : null">
                            <button type="button" @click="go(it.k)"
                                :class="active === it.k ? 'bg-red-50' : 'hover:bg-slate-50'"
                                class="relative flex w-full items-center gap-3 rounded-2xl p-1.5 text-left transition rtl:text-right">
                                <span :class="active === it.k ? 'bg-[#C62E2E] text-white ring-[#C62E2E] shadow-[0_8px_20px_-8px_rgba(198,46,46,0.8)]' : 'bg-white text-slate-700 ring-slate-200'"
                                    class="grid size-11 shrink-0 place-items-center rounded-full ring-1 transition" x-html="navIcon(it)"></span>
                                <span :class="active === it.k ? 'text-[#C62E2E]' : 'text-slate-800'" class="min-w-0 flex-1 truncate text-sm font-bold" x-text="it.l"></span>
                            </button>
                        </li>
                    </template>
                </ul>
                {{-- sağda her zaman görünen kaydırma çubuğu (telefonlar kendi çubuğunu gizler) --}}
                <div x-show="scrollable" class="pointer-events-none absolute bottom-2 right-1.5 top-2 w-1.5 rounded-full bg-slate-100" aria-hidden="true">
                    <span class="absolute inset-x-0 rounded-full bg-[#C62E2E]/70" :style="`height:${thumbH}px; transform:translateY(${thumbY}px)`"></span>
                </div>
                {{-- altta hafif solma: devamı olduğunu gösterir --}}
                <div x-show="!atEnd" x-transition.opacity class="pointer-events-none absolute bottom-0 left-0 right-4 z-10 h-10 bg-gradient-to-t from-white to-transparent"></div>
                </div>
                {{-- sitenin sayfaları --}}
                @if ($pages || $navData['tools'] || in_array('contact', $dockKeys, true))
                <div class="shrink-0 border-t border-slate-100 bg-slate-50/70 px-3 pb-3 pt-2.5">
                    <p class="px-1 pb-2 text-[11px] font-bold uppercase tracking-[0.18em] text-slate-400">{{ __('section-nav.pages') }}</p>
                    @if ($pages)
                    <ul class="grid gap-0.5" style="grid-template-columns: repeat({{ count($pages) }}, minmax(0, 1fr))">
                        <template x-for="pg in pages" :key="pg.u">
                            <li>
                                <a :href="pg.u" :aria-current="pg.h ? 'page' : null" class="flex flex-col items-center gap-1 rounded-xl py-1 text-center">
                                    <span :class="pg.c">
                                        <svg class="size-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="tsNavIcons[pg.n]"></svg>
                                    </span>
                                    <span :class="pg.h ? 'w-full truncate text-[9.5px] font-bold tracking-tight text-[#C62E2E]' : 'w-full truncate text-[9.5px] font-bold tracking-tight text-slate-600'" x-text="pg.l"></span>
                                </a>
                            </li>
                        </template>
                    </ul>
                    @endif
                    {{-- araçlar: hava durumu, yerel saat, döviz, panelden eklenenler --}}
                    @if ($navData['tools'])
                    <ul class="mt-2 grid grid-cols-3 gap-1.5 border-t border-slate-200/70 pt-2.5">
                        <template x-for="pg in tools" :key="pg.k || pg.u">
                            <li>
                                <a :href="pg.u" :target="pg.t ? '_blank' : null" :rel="pg.t ? 'noopener noreferrer' : null" :aria-current="pg.h ? 'page' : null" class="flex flex-col items-center gap-1 rounded-xl bg-white px-1 py-2 ring-1 ring-slate-200/80">
                                    <span :class="pg.c">
                                        <svg class="size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="pg.p || tsNavIcons[pg.n]"></svg>
                                    </span>
                                    <span :class="pg.h ? 'w-full truncate text-center text-[10.5px] font-bold leading-tight text-[#C62E2E]' : 'w-full truncate text-center text-[10.5px] font-bold leading-tight text-slate-600'" x-text="pg.l"></span>
                                </a>
                            </li>
                        </template>
                    </ul>
                    @endif
                    {{-- iletişim --}}
                    @if (in_array('contact', $dockKeys, true))
                    @php $hereContact = request()->routeIs('contact'); @endphp
                    <a href="{{ route('contact') }}" @if ($hereContact) aria-current="page" @endif
                        @class(['mt-1.5 flex items-center justify-center gap-2 rounded-xl px-3 py-2.5 text-sm font-bold transition',
                            'bg-gradient-to-r from-sky-500 to-blue-700 text-white shadow-[0_10px_22px_-12px_rgba(29,78,216,0.9)]', 'ring-2 ring-offset-2 ring-[#C62E2E]' => $hereContact])>
                        <svg class="size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" fill="currentColor" fill-opacity=".14"/><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/></svg>
                        {{ __('footer.contact') }}
                    </a>
                    @endif
                </div>
                @endif
            </nav>

            {{-- düğme: yazılı hap ("☰ Bölümler", altı çizili, yukarı ok) — menü olduğu ilk bakışta anlaşılsın; solda okunan bölümün ikonu.
                 Köşedeki "–" ile küçültülür (yalnızca yuvarlak ikon kalır), "+" ile yeniden açılır. --}}
            <div class="relative">
                <button type="button" @click="open = !open" :aria-expanded="open" aria-label="{{ __('section-nav.title') }}"
                    :class="mini && !open ? 'pr-2 rtl:pl-2' : 'pr-4 rtl:pl-4'"
                    class="group relative inline-flex h-14 items-center gap-2.5 rounded-full bg-[#C62E2E] py-2 pl-2 text-white shadow-[0_16px_36px_-10px_rgba(198,46,46,0.75)] ring-4 ring-white transition-all duration-300 active:scale-95 rtl:pr-2">
                    <span class="relative grid size-10 shrink-0 place-items-center rounded-full bg-white/15">
                        {{-- okunan bölümün ikonu (tek span; eskiden her bölüm için ayrı gizli span yazılıyordu) --}}
                        <span x-show="!open" x-html="navIcon(items.find((it) => it.k === active))" class="absolute inset-0 grid place-items-center [&_svg]:size-[22px]"></span>
                        <svg x-show="open" x-cloak class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </span>
                    <span x-show="!mini || open" class="flex items-center gap-1.5 text-sm font-extrabold">
                        <svg x-show="!open" class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                        {{-- altı çizili: tıklanabilir olduğu belli olsun --}}
                        <span class="underline decoration-white/60 decoration-2 underline-offset-4 group-hover:decoration-white" x-text="open ? @js(__('section-nav.close')) : @js(__('section-nav.button'))">{{ __('section-nav.button') }}</span>
                        {{-- yukarı ok: menü yukarı doğru açılır --}}
                        <svg x-show="!open" class="size-4 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m6 15 6-6 6 6"/></svg>
                    </span>
                </button>
                {{-- küçült / büyüt --}}
                <button type="button" x-show="!open" @click.stop="setMini(!mini)" :aria-label="mini ? @js(__('section-nav.button')) : @js(__('section-nav.close'))"
                    class="absolute -left-2 -top-2 grid size-6 place-items-center rounded-full bg-slate-900 text-white shadow ring-2 ring-white transition hover:bg-slate-700 rtl:-right-2 rtl:left-auto">
                    <svg x-show="!mini" class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 12h12"/></svg>
                    <svg x-show="mini" x-cloak class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 6v12M6 12h12"/></svg>
                </button>
            </div>
        </div>
    </div>
@endif
