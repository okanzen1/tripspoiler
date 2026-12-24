@props([
    'color' => 'bg-slate-50',
    // Başlık değiştirilebilir (ör. aktivite detayında "Istanbul için başka öneriler")
    'heading' => [],
])

{{--
    Popüler aktiviteler: yatay kayan kartlar (tarayıcının kendi kaydırması, telefonda parmakla), masaüstünde oklar.
    Kapaklar çoğu zaman yazılı afiş olduğu için yazı resmin üstüne binmez, kartın beyaz kısmında durur.
    Anasayfa, şehir ve blog listesi sayfalarında kullanılır (App\View\Components\MostPopularActivities).
--}}
@if ($activities->isNotEmpty())
    @php
        $typeLabel = fn ($type) => match ($type) {
            'pass' => __('most-popular-activities.category_pass'),
            'package' => __('most-popular-activities.category_package'),
            default => __('most-popular-activities.category_product'),
        };
        $sliderId = 'popular-' . \Illuminate\Support\Str::random(6);
        // İlk 8 kart sayfayla birlikte gelir (Google bağlantıları görür); gerisi küçük bir veri listesinden tarayıcıda çizilir.
        // Ana sayfada şehir başına 1 ürünle 40+ kart oluyordu (~130 KB HTML).
        $serverCount = 8;
        $restCards = $activities->slice($serverCount)->map(fn ($activity) => [
            'url' => route('activities.show', $activity->localSlug()),
            'img' => $activity->cover?->url('sm'),
            'name' => $activity->name,
            'city' => $activity->city?->name,
            'type' => $typeLabel($activity->type),
            'pass' => $activity->type === 'pass',
            'audio' => (bool) $activity->audio_guide,
        ])->values();
        // "Tüm aktiviteler" kartının resmi panelden (Yönetim › Bölümler › Popüler aktiviteler); yoksa varsayılan
        $allSettings = \App\Models\Setting::many(['popular_all_image', 'popular_overlay']);
        $allImage = $allSettings['popular_all_image'] ? \App\Models\ActivityImage::mediaUrl($allSettings['popular_all_image']) : asset('images/all-activities-cover.webp');
        // Karartma panelden (Yönetim › Bölümler › Popüler aktiviteler): Az / Orta / Çok
        [$allOpacity, $allShade] = [
            'soft' => ['opacity-80', 'from-slate-950/90 via-slate-950/30 to-transparent'],
            'medium' => ['opacity-50', 'from-slate-950 via-slate-950/60 to-transparent'],
            'strong' => ['opacity-30', 'from-slate-950 via-slate-950/80 to-slate-950/40'],
        ][in_array($allSettings['popular_overlay'], ['soft', 'medium', 'strong'], true) ? $allSettings['popular_overlay'] : 'medium'];
    @endphp

    @if ($restCards->isNotEmpty())
        <script type="application/json" id="{{ $sliderId }}-rest">{!! json_encode($restCards, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif
    <section class="{{ $color }} relative pt-16 pb-8 md:pt-24 md:pb-14" x-data="{
            atStart: true, atEnd: false,
            rest: (() => { try { return JSON.parse(document.getElementById(@js($sliderId . '-rest'))?.textContent || '[]') } catch (e) { return [] } })(),
            update() { const s = this.$refs.track; const rtl = getComputedStyle(s).direction === 'rtl'; const x = Math.abs(s.scrollLeft);
                this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
            go(dir) { const s = this.$refs.track; const card = s.querySelector('li'); const rtl = getComputedStyle(s).direction === 'rtl';
                s.scrollBy({ left: (card.offsetWidth + 20) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
        }" x-init="update()">
        <div class="mx-auto max-w-7xl px-4">

            {{-- BAŞLIK --}}
            <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                <div class="min-w-0 max-w-4xl">
                    <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]">
                        <span class="h-px w-6 bg-[#C62E2E]"></span>
                        {{ $heading['eyebrow'] ?? __('most-popular-activities.eyebrow') }}
                    </p>
                    <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl lg:text-[44px]">
                        {{ $heading['title'] ?? __('most-popular-activities.title_prefix') }}
                        <span class="text-[#C62E2E]">{{ $heading['highlight'] ?? __('most-popular-activities.title_highlight') }}</span>
                    </h2>
                    <p class="mt-3 text-base text-slate-600 md:text-lg">{{ $heading['desc'] ?? __('most-popular-activities.desc') }}</p>
                </div>

                <div class="flex shrink-0 items-center gap-3">
                    <a href="{{ \App\Support\PageSections::activitiesLink() }}" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                        <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __('most-popular-activities.see_all') }}</span>
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180 rtl:group-hover:-translate-x-1">→</span>
                    </a>
                    <div class="ml-2 hidden items-center gap-2 md:flex">
                        @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                            <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}"
                                aria-label="{{ __('most-popular-activities.' . $label) }}" aria-controls="{{ $sliderId }}"
                                class="grid size-11 place-items-center rounded-full bg-white text-slate-900 ring-1 ring-slate-200 shadow-sm transition
                                       hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- KARTLAR: içerikle aynı genişlikte (menü/başlık hizası); masaüstünde 4, tablette 2, telefonda 1 + kenar --}}
        <div class="mx-auto max-w-7xl px-4">
        <ul id="{{ $sliderId }}" x-ref="track" @scroll.debounce.50ms="update()"
            class="-mx-2 mt-8 flex snap-x snap-mandatory scroll-px-2 gap-5 overflow-x-auto px-2 pb-10 pt-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">

            @foreach ($activities->take($serverCount) as $activity)
                <x-activity-card :activity="$activity" :label="$typeLabel($activity->type)" />
            @endforeach

            {{-- 9. karttan sonrası: aynı kart (components/activity-card), veri listesinden; birini değiştirirsen ötekini de değiştir --}}
            <template x-for="a in rest" :key="a.url">
                <li class="ac-slot">
                    <a :href="a.url" class="group ac">
                        <div class="ac-media">
                            <template x-if="a.img">
                                <div class="absolute inset-0">
                                    <img :src="a.img" alt="" aria-hidden="true" loading="lazy" decoding="async" class="ac-blur">
                                    <img :src="a.img" :alt="a.name" loading="lazy" decoding="async" class="ac-img">
                                </div>
                            </template>
                            <div class="ac-fade"></div>
                            <div class="ac-badges">
                                <span :class="a.pass ? 'ac-pass' : 'ac-std'" class="ac-type" x-text="a.type"></span>
                                <template x-if="a.audio">
                                    <span class="ac-audio">{!! \App\Support\Icon::svg('audio', 'size-3', 'stroke-width="2.2"') !!}{{ __('most-popular-activities.audio') }}</span>
                                </template>
                            </div>
                        </div>
                        <div class="ac-body">
                            <template x-if="a.city">
                                <p class="ac-city">{!! \App\Support\Icon::svg('pin', 'size-3.5', 'stroke-width="2"') !!}<span x-text="a.city"></span></p>
                            </template>
                            <h3 class="ac-title" x-text="a.name"></h3>
                            <span class="ac-foot"><span class="text-[#C62E2E]">{{ __('most-popular-activities.cta') }}</span><span class="ac-go">{!! \App\Support\Icon::svg('arrow', 'size-4 rtl:rotate-180', 'stroke-width="2.4"') !!}</span></span>
                        </div>
                    </a>
                </li>
            </template>

            {{-- SON KART: tüm aktiviteler --}}
            <li class="ac-slot">
                <a href="{{ \App\Support\PageSections::activitiesLink() }}"
                    class="group relative flex h-full min-h-[22rem] flex-col justify-end overflow-hidden rounded-3xl bg-slate-900 p-6 text-white transition duration-500">
                    <img src="{{ $allImage }}" alt="" loading="lazy" decoding="async"
                        class="absolute inset-0 h-full w-full object-cover {{ $allOpacity }} transition duration-700 group-hover:scale-105">
                    <div class="absolute inset-0 bg-gradient-to-t {{ $allShade }}"></div>
                    <div class="relative">
                        <span class="grid size-12 place-items-center rounded-2xl bg-white/15 ring-1 ring-white/20 backdrop-blur transition duration-500 group-hover:bg-[#C62E2E] group-hover:ring-[#C62E2E]">
                            <svg class="size-6 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                        </span>
                        <p class="mt-4 text-xl font-extrabold tracking-tight">{{ __('most-popular-activities.cover_title') }}</p>
                        <p class="mt-1.5 text-sm leading-relaxed text-white/75">{{ __('most-popular-activities.cover_text') }}</p>
                        <p class="mt-4 text-sm font-semibold">{{ __('most-popular-activities.cover_cta') }} →</p>
                    </div>
                </a>
            </li>
        </ul>
        </div>
    </section>
@endif
