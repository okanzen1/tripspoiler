{{--
    Şehri olmayan sayfalarda (blog listesi, yorumlar… components/hotels-section) "şehir şehir oteller": popüler aktivitelerle aynı bölüm ve kart (resources/css/app.css .ac-…). Kartlar bizim şehir
    sayfalarımıza gider; ortağa istek atılmaz. Yalnızca kendi resmi olan şehirler (App\Support\CityImages); panelden kapalıysa yok. Sıra: en çok ürünümüz olan şehir başta.
    type: App\Support\TravelLinks türü (yazılar lang/…/travel.php).
--}}
@props(['type' => \App\Support\TravelLinks::HOTEL, 'route' => 'hotels', 'limit' => 12, 'color' => 'bg-white'])

@php
    $cities = collect();
    if (\App\Support\TravelLinks::available($type)) {
        $images = \App\Support\CityImages::all();
        $cities = \App\Models\City::visible()->with('country')->whereIn('id', array_keys($images))
            ->withCount(['activities' => fn ($q) => $q->active()])->orderByDesc('activities_count')->orderByDesc('population')->limit($limit)->get();
    }
@endphp
@if ($cities->isNotEmpty())
    <section class="{{ $color }} relative pt-16 pb-8 md:pt-24 md:pb-14" x-data="{
            atStart: true, atEnd: false,
            update() { const s = this.$refs.track; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
            go(dir) { const s = this.$refs.track; const card = s.querySelector('li'); const rtl = getComputedStyle(s).direction === 'rtl';
                s.scrollBy({ left: (card.offsetWidth + 20) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
        }" x-init="update()">
        <div class="mx-auto max-w-7xl px-4">
            <div class="flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                <div class="min-w-0 max-w-4xl">
                    <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]">
                        <span class="h-px w-6 bg-[#C62E2E]"></span>{{ __("travel.{$type}.eyebrow") }}
                    </p>
                    <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl lg:text-[44px]">
                        {{ __("travel.{$type}.title") }} <span class="text-[#C62E2E]">{{ __("travel.{$type}.title_highlight") }}</span>
                    </h2>
                    <p class="mt-3 text-base text-slate-600 md:text-lg">{{ __("travel.{$type}.text") }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-3">
                    <a href="{{ route($route . '.index') }}" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                        <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __("travel.{$type}.see_all") }}</span>
                        <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180 rtl:group-hover:-translate-x-1">→</span>
                    </a>
                    <div class="ml-2 hidden items-center gap-2 md:flex">
                        @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                            <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}" aria-label="{{ __('most-popular-activities.' . $label) }}"
                                class="grid size-11 place-items-center rounded-full bg-white text-slate-900 ring-1 ring-slate-200 shadow-sm transition
                                       hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>

            <ul x-ref="track" @scroll.debounce.50ms="update()"
                class="-mx-2 mt-8 flex snap-x snap-mandatory scroll-px-2 gap-5 overflow-x-auto px-2 pb-10 pt-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach ($cities as $city)
                    <li class="ac-slot">
                        <a href="{{ route($route . '.city', ['city' => $city->slug]) }}" class="group ac">
                            <div class="ac-media">
                                <img src="{{ $images[$city->id] }}" alt="{{ $city->name }}" loading="lazy" decoding="async" class="ac-img !object-cover">
                            </div>
                            <div class="ac-body">
                                @if ($city->country)
                                    <p class="ac-city">{!! \App\Support\Icon::svg('pin', 'size-3.5', 'stroke-width="2"') !!}{{ $city->country->name }}</p>
                                @endif
                                <h3 class="ac-title mb-4">{{ __($route . '.title_city', ['city' => $city->name]) }}</h3>
                                <span class="ac-foot"><span class="text-[#C62E2E]">{{ __("travel.{$type}.cta") }}</span><span class="ac-go">{!! \App\Support\Icon::svg('arrow', 'size-4 rtl:rotate-180', 'stroke-width="2.4"') !!}</span></span>
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
