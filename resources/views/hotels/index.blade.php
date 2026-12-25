@extends('layouts.app')

{{-- Oteller: Aktiviteler sayfasının aynısı (activities/index), kartlar ortağın canlı otel listesinden gelir. Fiyat yazılmaz. --}}
@php
    // SEO: panel (Sayfalar › Oteller); ":city" şehrin adı olur. Şehir sayfasında ":city"siz panel metni kullanılmaz
    // (bütün şehirler aynı başlığı taşırdı): şehirli hazır metin. Aktiviteler'le aynı kural.
    $brand = \App\Support\SeoTitle::SUFFIX;
    $seoTitle = \App\Support\PageSeo::title('hotels', __('hotels.meta_title') . $brand);
    $seoDescription = \App\Support\PageSeo::description('hotels', __('hotels.meta_description'));
    if (str_contains($seoTitle, ':city')) {
        $seoTitle = str_replace(':city', $city->name, $seoTitle);
    } elseif ($isCityPage) {
        $seoTitle = \App\Support\SeoTitle::pick(__('hotels.city_meta_title', ['city' => $city->name]) . $brand, __('hotels.title_city', ['city' => $city->name]) . $brand);
    }
    if (str_contains($seoDescription, ':city')) {
        $seoDescription = str_replace(':city', $city->name, $seoDescription);
    } elseif ($isCityPage) {
        $seoDescription = __('hotels.city_meta_description', ['city' => $city->name]);
    }
    // Hero yazıları ve görünüm: panel (Sayfalar › Oteller › Hero ayarları); boşsa hazır metin. "Şehrini seç" yalnızca /hotels'te
    $cityMark = "\u{E000}";
    $hero = \App\Support\PageHero::texts('hotels', [
        'eyebrow' => __('hotels.nav'), 'title' => __('hotels.title_city', ['city' => ':city']),
        'description' => $isCityPage ? __('hotels.text_city', ['city' => ':city']) : __('hotels.text'),
    ], $cityMark);
    $cityInTitle = str_contains($hero['title'], $cityMark);
    $heroTitleHtml = str_replace(e($cityMark), '<span class="text-[#FF6B6E]">' . e($city->name) . '</span>', e($hero['title']));
    $hero['eyebrow'] = str_replace($cityMark, $city->name, $hero['eyebrow']);
    $hero['description'] = str_replace($cityMark, $city->name, $hero['description']);
    $look = \App\Support\PageHero::visual('hotels', $bannerFocus, 'activities');
    $overlayClass = ['soft' => 'from-slate-950/60 via-slate-950/20 to-transparent', 'medium' => 'from-slate-950/80 via-slate-950/35 to-transparent', 'strong' => 'from-slate-950/90 via-slate-950/55 to-slate-950/10'][$look['overlay']];
    $imageOpacity = ['soft' => 'opacity-100', 'medium' => 'opacity-95', 'strong' => 'opacity-85'][$look['overlay']];
@endphp
@section('title', $seoTitle)
@section('meta_description', $seoDescription)
@if ($isCityPage && !$staySection)
    {{-- kartlar ortağın listesi: "Nerede kalınır" yazısı olmayan şehirde sayfanın kendi metni yok, dizini zayıf sayfayla doldurmasın --}}
    @section('robots', 'noindex, follow')
@endif
@if ($banner)
    @section('og_image', $banner)
@endif

@section('content')
    {{-- BANNER: fotoğraflı, solda başlık + şehir seçimi, sağda rakamlar --}}
    <section data-dock-start data-dock-at="0.3" class="relative isolate z-20 flex min-h-[520px] flex-col bg-slate-950 text-white md:min-h-[600px] lg:min-h-[640px]">
        {{-- arka plan kendi içinde kırpılır; şehir menüsü banner'ın dışına taşabilsin --}}
        <div class="absolute inset-0 -z-10 overflow-hidden" aria-hidden="true">
            <picture>
                @if ($bannerMobile)<source media="(max-width: 767px)" srcset="{{ $bannerMobile }}">@endif
                <img src="{{ $banner }}" alt="" fetchpriority="high" class="absolute inset-0 h-full w-full object-cover {{ $imageOpacity }}" style="object-position: {{ $look['focus'] }}% center">
            </picture>
            <div class="absolute inset-0 bg-gradient-to-r {{ $overlayClass }} rtl:bg-gradient-to-l"></div>
            <div class="absolute inset-x-0 bottom-0 h-2/5 bg-gradient-to-t from-slate-950/85 to-transparent"></div>
            <div class="absolute inset-x-0 top-0 h-28 bg-gradient-to-b from-slate-950/40 to-transparent"></div>
        </div>

        <div class="mx-auto w-full max-w-7xl px-4 pt-6 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('activity-show.home'), 'url' => route('home')],
                ['label' => __('hotels.nav'), 'url' => route('hotels.index')],
                ...($city ? [['label' => $city->name, 'url' => route('hotels.city', ['city' => $city->slug])]] : []),
            ]" />
        </div>
        {{-- içerik alta oturur: resmin üst kısmı açık kalsın --}}
        <div class="mx-auto mt-auto grid w-full max-w-7xl grid-cols-[minmax(0,1fr)] gap-8 px-4 pb-12 pt-16 md:pb-16 lg:grid-cols-12 lg:items-end">
            <div class="lg:col-span-7">
                <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-white/70">
                    <span class="h-px w-6 bg-[#FF6B6E]"></span>{{ $hero['eyebrow'] }}
                </p>
                <h1 class="mt-4 text-balance text-4xl font-extrabold leading-[1.08] tracking-[-0.03em] sm:text-5xl lg:text-[64px]">
                    @if ($cityInTitle)
                        {!! $heroTitleHtml !!}
                    @else
                        {{ $hero['title'] }} <span class="mt-1 block text-[#FF6B6E] md:mt-1.5">{{ $city->name }}</span>
                    @endif
                </h1>
                <p class="mt-3 max-w-xl text-base leading-relaxed text-white/75 md:mt-4 md:text-lg">{{ $hero['description'] }}</p>
                {{-- ŞEHİR SEÇİMİ: başlığın hemen altında, aranabilir liste (components/city-select) --}}
                @if ($cities->isNotEmpty())
                    <x-city-select class="mt-7" :cities="$cities" :current="$city" :url="fn ($c) => route('hotels.city', ['city' => $c->slug])" loading-event="acts-loading" />
                @endif
                {{-- DÜĞMELER: seçicinin hemen altında, aynı genişlikte tek sıra; ana düğme listeye kaydırır --}}
                @if ($city)
                    @php $extra = (int) $hasGuide + (int) $hasBlog; @endphp
                    {{-- telefonda: ana düğme tam satır, diğer ikisi yan yana; geniş ekranda tek sıra --}}
                    <div @class(['mt-3 grid w-full max-w-xl gap-3', 'grid-cols-2' => $extra > 0, 'sm:grid-cols-[1.6fr_1fr_1fr]' => $extra === 2, 'sm:grid-cols-[1.6fr_1fr]' => $extra === 1])>
                        <a href="#hotels-list"
                            class="group col-span-2 inline-flex sm:col-span-1 min-h-[56px] items-center justify-center gap-2.5 rounded-2xl bg-[#C62E2E] px-5 text-[15px] font-bold text-white shadow-[0_14px_30px_-14px_rgba(198,46,46,1)] transition hover:bg-[#A82424]">
                            {{ __('hotels.see') }}
                            <svg class="hero-arrow-icon size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                        </a>
                        @if ($hasGuide)
                            <a href="{{ route('cities.show', $city->slug) }}"
                                @class(['inline-flex min-h-[56px] items-center justify-center gap-2 rounded-2xl bg-white/10 px-4 text-sm font-bold text-white ring-1 ring-white/25 backdrop-blur-md transition hover:bg-white hover:text-slate-900', 'col-span-2 sm:col-span-1' => $extra === 1])>
                                <svg class="size-[18px] shrink-0 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4.5 3.5 6.6v13l5.5-2.1 6 2.1 5.5-2.1v-13L15 6.6zM9 4.5v13M15 6.6v13"/></svg>
                                <span class="truncate">{{ __('activities-page.hero_guide') }}</span>
                            </a>
                        @endif
                        @if ($hasBlog)
                            <a href="{{ route('blog.city', ['city' => $city->slug]) }}"
                                @class(['inline-flex min-h-[56px] items-center justify-center gap-2 rounded-2xl bg-white/10 px-4 text-sm font-bold text-white ring-1 ring-white/25 backdrop-blur-md transition hover:bg-white hover:text-slate-900', 'col-span-2 sm:col-span-1' => $extra === 1])>
                                <svg class="size-[18px] shrink-0 opacity-80" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7c-1.6-1.7-4.3-2.5-8-2.5v13c3.7 0 6.4.8 8 2.5 1.6-1.7 4.3-2.5 8-2.5v-13c-3.7 0-6.4.8-8 2.5zM12 7v13"/></svg>
                                <span class="truncate">{{ __('activities-page.hero_blog') }}</span>
                            </a>
                        @endif
                    </div>
                @endif
                {{-- bizi takip et: seçici ve düğmelerle aynı blokta, aynı genişlikte ve aynı cam zeminde --}}
                <x-social-follow full class="mt-3 max-w-xl" />
            </div>
        </div>
    </section>

    {{-- yapısal veri: yalnızca sayfa ve şehir; ortağın otelleri ve puanları yazılmaz --}}
    @jsonld(\App\Support\Schema::webPage('CollectionPage', $seoTitle, $seoDescription, [
        'about' => ['@type' => 'City', 'name' => $city->name, 'url' => route('cities.show', ['slug' => $city->slug])],
    ]))

    {{-- Bölümler (panelde Sayfalar › Oteller › Bölümler): otel listesi, şehrin "Nerede kalınır" yazısı ve rehber bağlantısı
         "ana içerik"tir; turlar, yazılar, sorular ve yorumlar üstüne/altına konabilir --}}
    @php
        $navExtra = [['hotels-list', __('hotels.nav'), '<svg class="size-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/></svg>']];
        if ($staySection) {
            $navExtra[] = ['stay', $staySection->topic->name, \App\Support\FeatureIcons::svg($staySection->topic->icon, 'size-[22px]')];
        }
    @endphp
    <x-page-sections page="hotels" :city-id="$city->id" :city="$city" :nav-extra="$navExtra">
        <x-slot:main>
        {{-- LİSTE --}}
        <section id="hotels-list" data-nav-section="hotels-list" class="bg-slate-50 py-10 md:py-14"
            x-init="load()" @acts-loading.window="loading = true"
            x-data="{
                tab: 'all', type: 'all', query: '', q: '', loading: true, failed: false, timer: null, queue: [],
                // Filtre değişince kısa bir yükleniyor (iskelet kartlar), sonra kartlar sırayla belirir
                apply(fn, ms = 420) {
                    // Arka arkaya gelen değişiklikler birikir, hiçbiri kaybolmaz
                    this.loading = true;
                    this.queue.push(fn);
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => { this.queue.splice(0).forEach(f => f()); this.loading = false; this.$nextTick(() => this.reveal()) }, ms);
                },
                pick(t) { if (t === this.tab) return; this.tab = t; this.apply(() => this.type = t) },
                reveal() {
                    [...this.$refs.grid.children].filter(el => this.match(el)).forEach((el, i) => {
                        el.classList.remove('card-in'); void el.offsetWidth;
                        el.style.setProperty('--d', Math.min(i, 11) * 45 + 'ms');
                        el.classList.add('card-in');
                    });
                },
                norm(t) { return String(t).toLocaleLowerCase('tr').replace(/ı/g, 'i').normalize('NFD').replace(/[̀-ͯ]/g, '') },
                // Kartlar ortağın canlı listesinden (kaydedilmez); gelmezse yalnızca alttaki firma kaydırıcısı kalır
                async load() {
                    try {
                        const r = await fetch(@js($city ? route('hotels.list', ['city' => $city->slug]) : ''), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                        const html = r.ok ? await r.text() : '';
                        this.failed = !html.trim();
                        if (!this.failed) this.$refs.grid.insertAdjacentHTML('afterbegin', html);
                    } catch (e) { this.failed = true }
                    this.$nextTick(() => { this.loading = false; this.$nextTick(() => this.reveal()) });
                },
                match(el) {
                    const words = this.norm(this.q).split(/\s+/).filter(Boolean);
                    return (this.type === 'all' || el.dataset.type === this.type) && words.every(w => el.dataset.search.includes(w));
                },
                get shown() { return [...this.$refs.grid.children].filter(el => this.match(el)).length },
            }">
            <div class="mx-auto max-w-7xl px-4">

                    {{-- ARAÇ ÇUBUĞU: ikonlu filtre sekmeleri + uzun arama --}}
                    @php
                        $tabIcons = [
                            'all' => '<rect x="4" y="4" width="7" height="7" rx="1.8"/><rect x="13" y="4" width="7" height="7" rx="1.8"/><rect x="4" y="13" width="7" height="7" rx="1.8"/><rect x="13" y="13" width="7" height="7" rx="1.8"/>',
                            'hotel' => '<path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/>',
                            'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>',
                        ];
                        $tabs = ['all' => __('activities-page.all'), 'hotel' => __('hotels.type_hotel'), 'home' => __('hotels.type_home')];
                    @endphp
                    <div x-show="!failed" class="relative flex flex-col gap-2 overflow-hidden rounded-[22px] bg-white p-2 shadow-[0_18px_44px_-28px_rgba(15,23,42,0.35)] ring-1 ring-slate-200/80 lg:flex-row lg:items-center">
                        {{-- sekmeler: telefonda eşit genişlikte bölmeli kutu (ikon üstte, yazı altta; taşmaz), büyük ekranda yan yana hap --}}
                        <div class="grid shrink-0 grid-cols-3 gap-1 rounded-2xl bg-slate-100/80 p-1 lg:flex lg:bg-transparent lg:p-0">
                            @foreach ($tabs as $t => $n)
                                <button type="button" @click="pick('{{ $t }}')"
                                    :class="tab === '{{ $t }}' ? 'bg-[#C62E2E] text-white shadow-[0_10px_24px_-10px_rgba(198,46,46,0.7)]' : 'text-slate-600 hover:bg-white hover:text-slate-900 lg:hover:bg-slate-50'"
                                    class="flex min-w-0 flex-col items-center justify-center gap-1 rounded-xl px-1.5 py-2.5 text-xs font-semibold transition lg:flex-row lg:gap-2 lg:rounded-2xl lg:px-4 lg:py-3 lg:text-sm">
                                    <span class="relative">
                                        <svg class="size-5 lg:size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{!! $tabIcons[$t] !!}</svg>
                                    </span>
                                    <span class="max-w-full truncate">{{ $n }}</span>
                                </button>
                            @endforeach
                        </div>
                        <span class="hidden h-8 w-px bg-slate-200 lg:block"></span>
                        <label class="relative flex min-w-0 flex-1 items-center gap-3 rounded-2xl px-3 py-1.5 transition focus-within:bg-slate-50">
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-900 text-white">
                                <svg class="size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6"/><path d="m19.5 19.5-4.2-4.2"/></svg>
                            </span>
                            <input type="search" x-model="query" @input.debounce.250ms="apply(() => q = query, 300)" placeholder="{{ __('hotels.search') }}"
                                class="min-w-0 flex-1 bg-transparent py-2 text-[15px] font-medium text-slate-900 outline-none placeholder:font-normal placeholder:text-slate-400 [&::-webkit-search-cancel-button]:hidden">
                            <button type="button" x-show="query" x-cloak @click="query = ''; apply(() => q = '', 300)" aria-label="✕" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                            </button>
                        </label>
                        {{-- yükleniyor çizgisi --}}
                        <span x-show="loading" x-cloak class="acts-progress pointer-events-none absolute inset-x-0 bottom-0 h-[3px]"></span>
                    </div>
                    {{-- sonuç sayısı gösterilmiyor (kullanıcı isteği: "22 aktivite" gibi sayılar yok); sadece yükleniyor noktaları --}}
                    <p x-show="!failed" class="mt-5 flex h-5 items-center text-sm text-slate-500">
                        <span x-show="loading" x-cloak class="inline-flex gap-1" aria-hidden="true">
                            <span class="acts-dot size-1.5 rounded-full bg-[#C62E2E]"></span><span class="acts-dot size-1.5 rounded-full bg-[#C62E2E] [animation-delay:.15s]"></span><span class="acts-dot size-1.5 rounded-full bg-[#C62E2E] [animation-delay:.3s]"></span>
                        </span>
                    </p>

                    {{-- İSKELET KARTLAR (filtre değişirken) --}}
                    <ul x-show="loading" x-cloak aria-hidden="true" class="mt-4 grid grid-cols-2 gap-x-3 gap-y-6 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4">
                        @for ($i = 0; $i < 8; $i++)
                            <li class="overflow-hidden rounded-2xl sm:rounded-3xl sm:bg-white sm:ring-1 sm:ring-slate-200/80">
                                <div class="acts-skeleton aspect-[4/3] rounded-2xl sm:rounded-none"></div>
                                <div class="space-y-3 py-3 sm:p-5">
                                    <div class="flex gap-1.5"><div class="acts-skeleton h-5 w-16 rounded-md"></div><div class="acts-skeleton h-5 w-20 rounded-md"></div></div>
                                    <div class="acts-skeleton h-4 w-11/12 rounded"></div>
                                    <div class="acts-skeleton h-4 w-2/3 rounded"></div>
                                    <div class="flex items-center justify-between border-t border-slate-100 pt-4"><div class="acts-skeleton h-4 w-16 rounded"></div><div class="acts-skeleton size-8 rounded-full"></div></div>
                                </div>
                            </li>
                        @endfor
                    </ul>

                    {{-- KARTLAR: telefonda blog listesi gibi iki sütun (resim + başlık), tablet ve üstünde beyaz kart --}}
                    <ul x-ref="grid" x-show="!loading && !failed" class="mt-4 grid grid-cols-2 gap-x-3 gap-y-6 sm:gap-5 lg:grid-cols-3 xl:grid-cols-4">
                        {{-- otel kartları buraya gelir (hotels/cards) --}}
                    </ul>

                    <div x-show="!loading && !failed && shown === 0" x-cloak class="mx-auto mt-6 max-w-md rounded-3xl bg-white p-8 text-center ring-1 ring-slate-200">
                        <p class="font-bold text-slate-900">{{ __('activities-page.no_results_hint') }}</p>
                    </div>

                    {{-- FİRMALAR: şehrin bütün otelleri, site site kart; yana kayar (hep kalır, otel listesi gelse de gelmese de) --}}
                    @if ($firmCards = \App\Support\TravelLinks::hotelCards($city))
                        <div x-show="!loading" class="mt-4" x-data="{
                                atStart: true, atEnd: true,
                                update() { const s = this.$refs.firms; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
                                go(dir) { const s = this.$refs.firms; const rtl = getComputedStyle(s).direction === 'rtl';
                                    s.scrollBy({ left: (s.querySelector('li').offsetWidth + 16) * 2 * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
                            }" x-init="new ResizeObserver(() => update()).observe($refs.firms)">
                            <div class="flex items-end justify-between gap-5">
                                <div class="min-w-0">
                                    <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ __('hotels.title_city', ['city' => $city->name]) }}</p>
                                    <h2 class="mt-3 text-2xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ __('hotels.firms_title') }}</h2>
                                    <p class="mt-3 text-sm leading-relaxed text-slate-600 sm:text-base">{{ __('hotels.firms_text', ['city' => $city->name]) }}</p>
                                </div>
                                <div class="hidden shrink-0 gap-2 md:flex" x-show="!(atStart && atEnd)">
                                    @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                                        <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}" aria-label="{{ __('most-popular-activities.' . $label) }}"
                                            class="grid size-11 place-items-center rounded-full bg-white text-slate-900 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                            <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                                        </button>
                                    @endforeach
                                </div>
                            </div>
                            <ul x-ref="firms" @scroll.debounce.50ms="update()" class="-mx-2 flex snap-x snap-mandatory scroll-px-2 gap-3 overflow-x-auto mt-4 px-2 pb-8 pt-3 [scrollbar-width:none] sm:gap-4 [&::-webkit-scrollbar]:hidden">
                        @foreach ($firmCards as $card)
                            <li class="w-[9.75rem] shrink-0 snap-start sm:w-56">
                                <a href="{{ $card['url'] }}" target="_blank" rel="nofollow sponsored noopener"
                                    class="group relative isolate flex h-full min-h-[12.5rem] flex-col overflow-hidden rounded-2xl bg-gradient-to-br from-slate-900 via-[#1f2a4d] to-[#C62E2E] p-3.5 text-white shadow-[0_18px_40px_-22px_rgba(198,46,46,0.8)] ring-1 ring-white/10 transition duration-500 hover:-translate-y-1 sm:min-h-[16rem] sm:p-5">
                                    @if ($card['image'])
                                        {{-- panelden yüklenen resim arka planda, üstünde koyu geçiş (yazılar okunsun); Aktiviteler'deki partner kartıyla aynı --}}
                                        <img src="{{ $card['image'] }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 -z-20 h-full w-full object-cover transition duration-700 group-hover:scale-105">
                                        <span class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/95 via-slate-950/60 to-slate-950/20" aria-hidden="true"></span>
                                    @else
                                        <span class="pointer-events-none absolute -right-12 -top-12 -z-10 size-44 rounded-full bg-white/10 blur-2xl transition duration-500 group-hover:scale-125" aria-hidden="true"></span>
                                        <span class="pointer-events-none absolute -bottom-16 -left-10 -z-10 size-44 rounded-full bg-amber-400/20 blur-3xl" aria-hidden="true"></span>
                                    @endif

                                    <span class="flex items-start justify-between gap-2">
                                        @if ($card['logo'])
                                            {{-- koyu kart için beyaz logolar; kutusuz. agoda iki katlı olduğu için biraz daha yüksek --}}
                                            <span class="inline-flex h-8 min-w-0 items-center sm:h-9">
                                                <img src="{{ $card['logo'] }}" alt="{{ $card['name'] }}" @class(['w-auto max-w-full object-contain drop-shadow-[0_1px_2px_rgba(0,0,0,0.6)]', 'h-[18px] sm:h-[22px]' => in_array($card['name'], ['Agoda', 'Airbnb', 'Vrbo'], true), 'h-3 sm:h-4' => !in_array($card['name'], ['Agoda', 'Airbnb', 'Vrbo'], true)])>
                                            </span>
                                        @else
                                            <span class="inline-flex h-9 max-w-[75%] items-center rounded-xl bg-white px-2.5 shadow sm:h-11 sm:px-3">
                                                <span class="truncate text-xs font-extrabold text-slate-900 sm:text-sm">{{ $card['name'] }}</span>
                                            </span>
                                        @endif
                                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-white/15 transition group-hover:bg-white group-hover:text-slate-900 sm:size-8">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7M9 7h8v8"/></svg>
                                        </span>
                                    </span>

                                    <span class="mt-auto block pt-5">
                                        <span class="text-[10px] font-bold uppercase tracking-[0.18em] text-amber-300 sm:text-[11px]">{{ __('hotels.nav') }}</span>
                                        <span class="mt-1.5 block text-sm font-extrabold leading-tight sm:text-lg">{{ __('hotels.title_city', ['city' => $city->name]) }}</span>
                                        <span class="mt-1.5 block text-[11px] leading-snug text-white/75 sm:text-xs">{{ __('hotels.more_text', ['city' => $city?->name]) }}</span>
                                    </span>

                                    <span class="mt-3 inline-flex items-center justify-center gap-1.5 rounded-xl bg-white px-3 py-2 text-xs font-bold text-slate-900 transition group-hover:bg-amber-300 sm:mt-4 sm:py-2.5">
                                        <span class="truncate">{{ __('hotels.see') }}</span>
                                        <svg class="size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/></svg>
                                    </span>
                                    <span class="mt-2 hidden text-center text-[11px] text-white/50 sm:block">{{ __('activities-page.more_note') }}</span>
                                </a>
                            </li>
                        @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- NASIL ÇALIŞIR: satış değil, partnere yönlendirme --}}
                    <div x-show="!failed" class="mt-12 grid gap-4 rounded-3xl bg-white p-6 ring-1 ring-slate-200/80 sm:grid-cols-3 sm:p-8">
                        <p class="text-lg font-extrabold text-slate-900 sm:col-span-3">{{ __('activities-page.how_title') }}</p>
                        @foreach (['how_1', 'how_2', 'how_3'] as $step)
                            <div class="flex items-start gap-3">
                                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-gradient-to-br from-[#E0393E] to-[#A82424] text-sm font-extrabold text-white">{{ $loop->iteration }}</span>
                                <p class="pt-1.5 text-sm leading-relaxed text-slate-600">{{ __('hotels.' . $step) }}</p>
                            </div>
                        @endforeach
                    </div>
                    <x-partner-note class="mt-6" />
            </div>
        </section>

        @if ($staySection)
            <div data-nav-section="stay">
                <x-city-guide-section :section="$staySection" :total="0" />
            </div>
        @endif

        {{-- şehrin tam rehberi (otel kutusuyla aynı şerit) --}}
        @if ($hasGuide)
            <section class="bg-white py-8 md:py-10">
                <div class="mx-auto max-w-7xl px-4">
                    <div class="flex flex-col gap-5 rounded-[24px] bg-slate-900 p-6 text-white sm:p-8 md:flex-row md:items-center md:justify-between">
                        <div class="flex items-start gap-4">
                            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/10 ring-1 ring-white/15">
                                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 4.5 3.5 6.6v13l5.5-2.1 6 2.1 5.5-2.1v-13L15 6.6zM9 4.5v13M15 6.6v13"/></svg>
                            </span>
                            <div>
                                <p class="text-xl font-extrabold tracking-tight">{{ __('hotels.guide_title', ['city' => $city->name]) }}</p>
                                <p class="mt-1 max-w-xl text-sm leading-relaxed text-white/70">{{ __('hotels.guide_text', ['city' => $city->name]) }}</p>
                            </div>
                        </div>
                        <a href="{{ route('cities.show', $city->slug) }}"
                            class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-2 rounded-full bg-[#C62E2E] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#A82424]">
                            {{ __('hotels.guide_button') }}
                            <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                    </div>
                </div>
            </section>
        @endif
        </x-slot:main>
    </x-page-sections>

    {{-- Bu sayfadaki "oteller" bağlantıları (#hotels-list) listeye yumuşak kayar --}}
    <script>
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a[href="#hotels-list"]');
            if (!link) return;
            event.preventDefault();
            // Telefonda header yapışkan: onun yüksekliği kadar boşluk bırak
            const list = document.getElementById('hotels-list');
            const header = document.querySelector('header');
            const offset = header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0;
            window.scrollTo({ top: list.getBoundingClientRect().top + window.scrollY - offset, behavior: 'smooth' });
        });
    </script>

@endsection
