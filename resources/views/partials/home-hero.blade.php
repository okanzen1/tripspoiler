{{--
    Anasayfa hero: tam ekran arka plan görseli, üstünde koyu geçiş ve beyaz yazılar.
    Veriler HomeController::hero() — hepsi panelden:
    $banner (Yönetim > Site ayarları: görsel, telefon görseli, odak, koyulaştırma), $featured, $cities, $stats.
    Header bu sayfada görselin üstünde şeffaf durur (partials/header, data-transparent).
--}}
@php
    $overlay = [
        'soft' => 'from-slate-950/75 via-slate-950/35 to-transparent',
        'medium' => 'from-slate-950/90 via-slate-950/60 to-slate-950/10',
        'strong' => 'from-slate-950/95 via-slate-950/75 to-slate-950/30',
    ][$banner['overlay']];
@endphp

<section data-dock-start class="relative isolate -mt-[69px] md:-mt-[81px] overflow-hidden bg-slate-950 text-white">

    {{-- BACKGROUND --}}
    <picture class="absolute inset-0 -z-20 overflow-hidden">
        @if ($banner['mobile'])
            <source media="(max-width: 767px)" srcset="{{ $banner['mobile'] }}">
        @endif
        <img src="{{ $banner['src'] }}" @if ($banner['srcset']) srcset="{{ $banner['srcset'] }}" sizes="100vw" @endif
            alt="{{ __('home-hero.banner_alt') }}" fetchpriority="high"
            {{-- Kadraj: masaüstü --fd, telefon (dik ekran, <768px) --fm; panelde ayrı ayrı ayarlanır --}}
            style="--fd: {{ $banner['focus'] }}%; --fm: {{ $banner['focus_mobile'] }}%"
            class="hero-zoom w-full h-full object-cover [object-position:var(--fd)_center] max-md:[object-position:var(--fm)_center]">
    </picture>
    <div class="absolute inset-0 -z-10 bg-gradient-to-r rtl:bg-gradient-to-l {{ $overlay }}"></div>
    <div class="absolute inset-x-0 top-0 -z-10 h-40 bg-gradient-to-b from-slate-950/70 to-transparent"></div>
    <div class="absolute inset-x-0 bottom-0 -z-10 h-1/2 bg-gradient-to-t from-slate-950/95 via-slate-950/60 to-transparent"></div>

    {{-- Masaüstünde hero ekranı tam doldurur (açıksa üstteki duyuru şeridi düşülür, --bar-h), içerik dikeyde ortalanır --}}
    <div class="max-w-7xl mx-auto px-4 pt-[124px] md:pt-[calc(80px+clamp(8px,3.2vh,64px))] pb-10 md:pb-[clamp(14px,3.5vh,48px)]
                lg:min-h-[calc(100svh-var(--bar-h,0px)-var(--rates-h,0px))] lg:flex lg:flex-col lg:justify-center">

        {{-- Masaüstü 2 satır: üstte yazılar + arama | popüler kartı; altta düğmeler | bizi takip et (aynı hizada) --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-y-4 lg:gap-x-10 lg:gap-y-[clamp(12px,3vh,36px)] items-center">

            <div class="lg:col-span-7 xl:col-span-7 lg:row-start-1">

                {{-- EYEBROW = sayfanın H1'i (panel › Anasayfa hero › üst satır; boşsa home-hero.eyebrow): aranan konu (rehber, bilet, şehir kartı) burada görünür yazıyla durur;
                     büyük slogan aşağıda aynı görünümle ama başlık etiketi olmadan (SEO: tek ve anlamlı H1).
                     Kelime bölme ayarları (app.css'te h1-h3 için) eski hâliyle aynı kalsın diye sınıfla verilir --}}
                <h1 style="--d: 0ms" class="hero-reveal [overflow-wrap:normal]! [hyphens:manual]! flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] md:text-xs font-bold uppercase tracking-[0.2em] text-white/75">
                    <span class="inline-block w-6 h-px bg-[#E0393E]"></span>
                    {{ $texts['eyebrow'] }}
                </h1>

                {{-- HEADLINE (slogan; panelden) --}}
                <p style="--d: 90ms" class="hero-reveal [overflow-wrap:break-word] [hyphens:auto] mt-5 lg:mt-[clamp(8px,1.8vh,24px)] text-[44px] leading-[0.98] sm:text-6xl lg:text-[clamp(42px,6.8vh,80px)] font-extrabold tracking-[-0.035em] drop-shadow-[0_2px_24px_rgba(0,0,0,0.35)]">
                    @foreach (\App\Models\HeroText::titleLines($texts) as $line)
                        <span class="block">
                            {{ $line }}
                            @if ($loop->last && filled($texts['title_highlight']))
                                <span class="text-[#E0393E]">{{ $texts['title_highlight'] }}</span>
                            @endif
                        </span>
                    @endforeach
                </p>

                {{-- ALT BAŞLIK --}}
                @if (filled($texts['subtitle']))
                    <p style="--d: 135ms" class="hero-reveal mt-5 lg:mt-[clamp(8px,2vh,22px)] text-xl md:text-2xl xl:text-[28px] font-bold tracking-[-0.01em] text-white">
                        {{ $texts['subtitle'] }}
                    </p>
                @endif

                {{-- SUBTEXT --}}
                <p style="--d: 180ms" class="hero-reveal {{ filled($texts['subtitle']) ? 'mt-3 lg:mt-[clamp(6px,1.4vh,16px)]' : 'mt-6 lg:mt-[clamp(10px,2.4vh,28px)]' }} max-w-2xl text-base md:text-lg xl:text-xl leading-relaxed text-white/85">
                    {{ $texts['description'] }}
                </p>

                {{-- SEARCH --}}
                <div style="--d: 270ms" class="hero-reveal mt-8 lg:mt-[clamp(12px,3vh,36px)] lg:max-w-xl">
                    <x-search-modal :hero="true" />
                </div>
            </div>

            {{-- HIZLI YÖNLENDİRME: aktiviteler + oteller (telefonda tam genişlik, iki eşit düğme); masaüstünde alt satırın solu --}}
            <div class="lg:col-span-7 lg:row-start-2">
                <div style="--d: 320ms" class="hero-reveal grid grid-cols-2 gap-3 lg:max-w-xl">
                    <a href="{{ route('activities.index') }}"
                        class="inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-[#C62E2E] px-6 text-sm sm:text-base font-semibold text-white
                               shadow-[0_10px_24px_-10px_rgba(198,46,46,0.9)] transition hover:bg-[#A82424] active:scale-[0.98]">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z"/></svg>
                        {{ __('navbar.activities') }}
                    </a>
                    {{-- Oteller panelden kapalıysa yerinde Şehirler düğmesi kalır --}}
                    @if (\App\Support\TravelLinks::available('hotel'))
                        <a href="{{ route('hotels.index') }}"
                            class="inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-white/10 px-6 text-sm sm:text-base font-semibold text-white
                                   ring-1 ring-white/40 backdrop-blur-sm transition hover:bg-white/20 hover:ring-white/70 active:scale-[0.98]">
                            {!! \App\Support\FeatureIcons::svg('bed', 'size-5') !!}
                            {{ __('hotels.nav') }}
                        </a>
                    @else
                        <a href="{{ route('cities.index') }}"
                            class="inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-white/10 px-6 text-sm sm:text-base font-semibold text-white
                                   ring-1 ring-white/40 backdrop-blur-sm transition hover:bg-white/20 hover:ring-white/70 active:scale-[0.98]">
                            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/></svg>
                            {{ __('navbar.cities') }}
                        </a>
                    @endif
                </div>

                {{-- BİZİ TAKİP ET: yalnızca telefon/tablette, düğmelerin altında --}}
                <div style="--d: 360ms" class="hero-reveal mt-4 lg:hidden">
                    <x-social-follow class="w-full justify-between" />
                </div>
            </div>

            {{-- RIGHT: DÖNEN "ŞU AN POPÜLER" KARTI (üst satır; yalnızca yukarı doğru süzülür, alttaki kutuya binmez) --}}
            {{-- "Şu an popüler" verisi (masaüstü dönen kart + telefon kaydırıcı aynı listeyi okur) --}}
            @if ($featured->isNotEmpty())
                @php
                    $heroSlides = $featured->map(fn ($activity) => [
                        'sm' => $activity->cover->url('sm'),
                        'lg' => $activity->cover->url(),
                        'name' => $activity->name,
                        'meta' => $activity->city?->name . ($activity->audio_guide ? ' · ' . __('home-benefits.phone_audio') : ''),
                        'url' => route('activities.show', $activity->localSlug()),
                    ])->values();
                @endphp
                <script type="application/json" id="hero-slides">{!! json_encode($heroSlides, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
                <script>window.tsHeroSlides = () => { try { return JSON.parse(document.getElementById('hero-slides').textContent) } catch (e) { return [] } }</script>
            @endif
            {{-- Kartlar tarayıcıda çizilir (veri: aşağıdaki hero-slides JSON). Eskiden 43 ürünün HTML'i ve 86 resmi sayfayla birlikte
                 iniyordu (~175 KB HTML); şimdi resim yalnızca sırası gelince (görünen + bir sonraki) yüklenir. --}}
            @if ($featured->isNotEmpty())
                <div class="hidden lg:block lg:col-span-5 xl:col-span-5 lg:col-start-8 xl:col-start-8 lg:row-start-1">
                    <div x-data="{
                            slides: [],
                            i: 0,
                            seen: { 0: true, 1: true },
                            timer: null,
                            init() { this.slides = window.tsHeroSlides(); this.$watch('i', (v) => { this.seen[v] = true; this.seen[(v + 1) % this.slides.length] = true }); this.start() },
                            start() { this.stop(); if (this.slides.length > 1) this.timer = setInterval(() => this.i = (this.i + 1) % this.slides.length, 4500) },
                            stop() { clearInterval(this.timer) },
                            go(step) { const n = this.slides.length; this.i = (this.i + step + n) % n },
                            touchX: null,
                            swipe(endX) { if (this.touchX !== null && Math.abs(endX - this.touchX) > 40) { this.go(endX < this.touchX ? 1 : -1); this.start() } this.touchX = null },
                        }" @mouseenter="stop()" @mouseleave="start()"
                        @touchstart.passive="touchX = $event.touches[0].clientX; stop()" @touchend="swipe($event.changedTouches[0].clientX)"
                        style="--d: 420ms"
                        class="hero-reveal hero-float relative w-full lg:ml-auto lg:max-w-[460px] rounded-[28px] border border-white/20 p-3">

                        {{-- Kapaklar 3:2; oranı farklı olan kesilmez, kenarları aynı görselin bulanık hâliyle dolar --}}
                        <div class="group/slides relative aspect-[3/2] overflow-hidden rounded-[20px] bg-slate-800">
                            <template x-for="(s, k) in slides" :key="k">
                                <div :class="i === k ? 'opacity-100' : 'opacity-0'" class="absolute inset-0 transition-opacity duration-700 ease-out">
                                    <template x-if="seen[k]">
                                        <div class="absolute inset-0">
                                            <img :src="s.sm" alt="" aria-hidden="true" class="absolute inset-0 h-full w-full scale-110 object-cover blur-xl opacity-60">
                                            {{-- Kart en fazla ~420px: telefonda küçük kopya (640px) yeter, büyük ekranda büyüğü --}}
                                            <img :src="s.sm" :srcset="s.sm + ' 640w, ' + s.lg + ' 1600w'" sizes="(min-width: 1024px) 420px, 80vw" :alt="s.name"
                                                :class="i === k ? 'scale-100' : 'scale-105'"
                                                class="relative h-full w-full object-contain transition-transform duration-[1200ms] ease-[cubic-bezier(0.22,1,0.36,1)]">
                                        </div>
                                    </template>
                                </div>
                            </template>
                            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-1/3 bg-gradient-to-t from-black/50 to-transparent"></div>

                            {{-- ÖNCEKİ / SONRAKİ --}}
                            @if ($featured->count() > 1)
                                @foreach (['prev' => ['left-2', 'M15 18l-6-6 6-6', -1], 'next' => ['right-2', 'M9 6l6 6-6 6', 1]] as $dir => [$side, $path, $step])
                                    <button type="button" @click="go({{ $step }})" aria-label="{{ $dir }}"
                                        class="absolute {{ $side }} top-1/2 -translate-y-1/2 grid size-9 place-items-center rounded-full bg-white/85 text-slate-900 shadow-lg
                                               opacity-100 transition duration-300 hover:bg-white lg:opacity-0 lg:group-hover/slides:opacity-100 focus-visible:opacity-100">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                                    </button>
                                @endforeach
                            @endif

                            <span class="absolute left-3 top-3 inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-slate-900">
                                <span class="relative flex size-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#E0393E] opacity-75"></span>
                                    <span class="relative inline-flex size-2 rounded-full bg-[#E0393E]"></span>
                                </span>
                                {{ __('home-benefits.phone_popular') }}
                            </span>

                            {{-- DOTS --}}
                            <div class="absolute bottom-2 left-1/2 -translate-x-1/2 flex items-center gap-0.5">
                                <template x-for="(s, k) in slides" :key="k">
                                    <button type="button" @click="i = k" :aria-label="k + 1" class="group/dot grid h-5 place-items-center px-0.5">
                                        <span :class="i === k ? 'w-6 bg-white' : 'w-1.5 bg-white/55 group-hover/dot:bg-white/90'"
                                            class="block h-1.5 rounded-full transition-all duration-500"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Tüm kayıtlar aynı hücrede üst üste; sadece seçili olan görünür (geçişte binişme olmaz) --}}
                        <div class="grid min-h-[6.5rem] px-2 pt-3.5 pb-1.5">
                            <template x-for="(s, k) in slides" :key="k">
                                <div :class="i === k ? 'opacity-100 translate-y-0 pointer-events-auto' : 'opacity-0 translate-y-2 pointer-events-none'"
                                    :aria-hidden="i !== k" :inert="i !== k"
                                    class="[grid-area:1/1] transition duration-500 ease-out">
                                    <p class="text-xs font-medium text-white/65" x-text="s.meta"></p>
                                    <a :href="s.url" :tabindex="i === k ? 0 : -1" x-text="s.name"
                                        class="mt-1 block min-h-[2.75rem] text-[15px] font-bold leading-snug text-white line-clamp-2 transition hover:underline"></a>
                                    <a :href="s.url" :tabindex="i === k ? 0 : -1"
                                        class="group mt-2.5 inline-flex items-center gap-1.5 text-sm font-semibold text-white">
                                        <span class="border-b border-white/40 pb-0.5 transition group-hover:border-white">{{ rtrim(__('most-popular-activities.cta'), ' →') }}</span>
                                        <span aria-hidden="true" class="transition-transform duration-300 group-hover:translate-x-1">→</span>
                                    </a>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            @endif

            {{-- sosyal medya (App\Support\Socials): cam kutu, markaların kendi renkleri — masaüstünde düğmelerin karşısında (telefonda düğmelerin altında) --}}
            <div style="--d: 360ms" class="hero-reveal hidden lg:block lg:col-span-5 lg:col-start-8 lg:row-start-2">
                {{-- 10 hesap sığsın diye "Bizi takip et" yazısı yok (ikonların adı üzerine gelince görünür) --}}
                {{-- üstteki "Şu an popüler" kartıyla aynı genişlik ve hiza (ikisi de en fazla 460px, sağa yaslı); kare ikonlar satıra eşit aralıkla yayılır, çerçeve yok --}}
                <div class="@container relative flex w-full items-center lg:ml-auto lg:max-w-[460px]" aria-label="{{ __('footer.follow') }}">
                    <div class="flex w-full items-center justify-between gap-1.5">
                        @foreach (\App\Support\Socials::all() as [$name, $url, $handle, $icon, $tone])
                            {{-- ikonlar sırayla zıplar (--d), arkalarında halka atar --}}
                            <span class="relative shrink-0" style="--d: {{ $loop->index * 0.45 }}s">
                                <span class="social-ring absolute inset-0 rounded-xl ring-2 ring-white/60" aria-hidden="true"></span>
                                <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $name }}" title="{{ $name }}"
                                    class="social-bob relative grid size-10 place-items-center rounded-xl text-white ring-1 ring-white/20 transition duration-300 hover:scale-110 hover:[animation:none] {{ $tone }}">
                                    <svg class="size-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg>
                                </a>
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>

        </div>

        {{-- TELEFON / TABLET: "Şu an popüler" yana kayan küçük kartlar (masaüstünde sağdaki dönen kart var) --}}
        @if ($featured->isNotEmpty())
            <div style="--d: 400ms" class="hero-reveal mt-8 lg:hidden">
                <div class="flex items-center justify-between">
                    <p class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-[0.16em] text-white">
                        <span class="relative flex size-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#E0393E] opacity-75"></span>
                            <span class="relative inline-flex size-2 rounded-full bg-[#E0393E]"></span>
                        </span>
                        {{ __('home-benefits.phone_popular') }}
                    </p>
                    <a href="{{ route('activities.index') }}" class="text-sm font-semibold text-white/80 hover:text-white">{{ __('home-benefits.phone_see_all') }} →</a>
                </div>
                <div x-data="{ slides: window.tsHeroSlides() }" class="-mx-4 mt-3 flex min-h-[11rem] snap-x snap-mandatory scroll-px-4 gap-3 overflow-x-auto px-4 pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    <template x-for="(s, k) in slides" :key="k">
                        <a :href="s.url"
                            class="group w-[64%] sm:w-[38%] shrink-0 snap-start overflow-hidden rounded-2xl ring-1 ring-white/15 transition active:scale-[0.98]">
                            <span class="relative block aspect-[3/2] overflow-hidden bg-slate-800">
                                <img :src="s.sm" alt="" aria-hidden="true" loading="lazy" decoding="async"
                                    class="pointer-events-none absolute inset-0 h-full w-full scale-110 object-cover opacity-70 blur-xl">
                                <img :src="s.sm" :alt="s.name" loading="lazy" decoding="async"
                                    class="relative h-full w-full object-contain transition duration-500 group-hover:scale-105">
                            </span>
                            <span class="block p-3">
                                <span class="block text-[11px] font-medium text-white/65" x-text="s.meta"></span>
                                <span class="mt-0.5 block text-sm font-semibold leading-snug text-white line-clamp-2" x-text="s.name"></span>
                            </span>
                        </a>
                    </template>
                </div>
            </div>
        @endif

        {{-- ALT SATIR: rakamlar, sayfanın tam genişliğinde dört eşit parça (bizi takip et yukarıda, düğmelerin karşısında) --}}
        <div style="--d: 560ms" class="hero-reveal mt-8 grid items-center gap-6 lg:mt-[clamp(10px,2.6vh,40px)] lg:grid-cols-12 lg:gap-10">
        <dl class="flex items-center justify-between gap-2 lg:col-span-12">
            @foreach ([
                ['value' => $stats['experiences'], 'num' => $stats['experiences'], 'label' => __('home-hero.stat_experiences'), 'url' => route('activities.index'),
                 'icon' => '<path d="M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1.5a2.5 2.5 0 0 0 0 5V16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-1.5a2.5 2.5 0 0 0 0-5z"/><path d="M14 6v12" stroke-dasharray="2 2"/>'],
                ['value' => $cities->count(), 'num' => $cities->count(), 'label' => __('home-hero.stat_cities'), 'url' => route('cities.index'),
                 'icon' => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'],
                ['value' => $stats['reviews'] > 0 ? number_format($stats['rating'], 1) : '—', 'num' => $stats['reviews'] > 0 ? round($stats['rating'], 1) : null, 'dec' => 1, 'label' => trans_choice('home-hero.stat_reviews', $stats['reviews'], ['count' => $stats['reviews']]), 'url' => route('reviews.index'),
                 'icon' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>'],
                ['value' => $stats['languages'], 'num' => $stats['languages'], 'label' => __('home-hero.stat_languages'),
                 'icon' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>'],
            ] as $stat)
                @unless ($loop->first)
                    {{-- ayırıcı çizgi: iki rakamın tam ortasında --}}
                    <span class="h-10 w-px shrink-0 bg-white/20 md:bg-white/25" aria-hidden="true"></span>
                @endunless
                <div>
                @if (! empty($stat['url']))<a href="{{ $stat['url'] }}" class="group flex flex-col items-center gap-1 text-center md:flex-row md:gap-3 md:text-left rounded-lg transition hover:opacity-90">@else<div class="flex flex-col items-center gap-1 text-center md:flex-row md:gap-3 md:text-left">@endif
                    {{-- ikonlar soldan sağa dalga gibi sırayla zıplar; rakamlar sayfa açılınca 0'dan sayar --}}
                    <svg style="--d: {{ $loop->index * 0.35 }}s" class="social-bob hidden md:block w-7 h-7 shrink-0 text-[#E0393E]" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                        stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{!! $stat['icon'] !!}</svg>
                    <div class="flex flex-col-reverse">
                        <dt class="text-[11px] leading-tight md:text-sm md:whitespace-nowrap font-medium text-white/80 group-hover:text-white group-hover:underline underline-offset-4 decoration-[#E0393E]">{{ $stat['label'] }}</dt>
                        <dd class="text-xl md:text-2xl font-extrabold tracking-tight text-white tabular-nums drop-shadow-[0_1px_8px_rgba(0,0,0,0.5)]"
                            @if (($stat['num'] ?? null) !== null)
                                x-data="{ v: {{ (float) $stat['num'] }}, d: {{ (int) ($stat['dec'] ?? 0) }} }"
                                x-init="const el = $el, start = performance.now() + {{ 500 + $loop->index * 150 }}; const tick = (t) => { const p = Math.min(1, Math.max(0, (t - start) / 1400)); el.textContent = (v * (1 - Math.pow(1 - p, 3))).toFixed(d); if (p < 1) requestAnimationFrame(tick); }; requestAnimationFrame(tick)"
                            @endif
                        >{{ $stat['value'] }}</dd>
                    </div>
                @if (! empty($stat['url']))</a>@else</div>@endif
                </div>
            @endforeach
        </dl>
        </div>

    </div>
</section>
