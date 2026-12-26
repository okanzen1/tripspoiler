@props([
    'full' => false, // Activities gibi sayfalarda genişletmek için
    'hero' => false, // Anasayfa hero: solda ikon, sağda kırmızı buton
])

@php
    // Arama penceresinin listesi: adresler, yazılar (t), öneriler (sug). Şehir adresleri ortak başlangıçsız yazılır (cityBase + kısa yol):
    // 139 şehirde aynı "https://…/en/cities/" ~6 KB tutuyordu
    $cityBase = \Illuminate\Support\Str::before(route('cities.show', '__SLUG__'), '__SLUG__');
    $searchConfig = [
        'labels' => \App\Support\TravelSearch::groups() + ['city' => __('search-modal.group_cities'), 'attraction' => __('search-modal.group_places'), 'activity' => __('search-modal.group_activities'), 'blog' => __('search-modal.group_guides')],
        'search' => route('search'),
        'results' => route('search.results'),
        't' => [
            'input' => __('search-modal.placeholder_input'), 'clear' => __('search-modal.clear'), 'cancel' => __('search-modal.cancel'),
            'showingFor' => explode(':q', __('search-modal.showing_for'), 2) + ['', ''],
            'seeAll' => __('search-modal.see_all', ['count' => '__N__']),
            'noResults' => __('search-modal.no_results'), 'noResultsHint' => __('search-modal.no_results_hint'),
            'cities' => __('search-modal.group_cities'), 'allCities' => __('search-modal.all_cities', ['count' => count($suggestions['cities'])]),
            'hotels' => __('hotels.nav'), 'allHotels' => __('travel.hotel.see_all'),
            'popular' => __('search-modal.popular'), 'minChars' => __('search-modal.min_chars'),
            'navigate' => __('search-modal.hint_navigate'), 'open' => __('search-modal.hint_open'), 'close' => __('search-modal.hint_close'),
        ],
        'sug' => [
            'cityBase' => $cityBase,
            'cities' => collect($suggestions['cities'])->map(fn ($c) => [$c['name'], str_starts_with($c['url'], $cityBase) ? substr($c['url'], strlen($cityBase)) : $c['url']])->values(),
            'hotels' => $suggestions['hotels'], 'hotelsUrl' => route('hotels.index'),
            'activities' => array_values($suggestions['activities']),
        ],
    ];
@endphp
{{-- tek tırnaklı öznitelik: JSON'daki çift tırnaklar kaçışsız kalır --}}
<div x-data='globalSearch({!! json_encode($searchConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP) !!})' x-init="init()" @keydown.escape.window="close()">

    {{-- SEARCH BAR (HERO) --}}
    @if ($hero)
    <button type="button" @click="openModal()"
        class="group w-full flex items-center gap-3 rounded-2xl bg-white p-2 pl-5
               border border-slate-200 shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_32px_-12px_rgba(15,23,42,0.18)]
               hover:border-slate-300 transition cursor-pointer text-left">
        <svg class="w-5 h-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"
            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="7"></circle>
            <path d="M20 20l-3.5-3.5"></path>
        </svg>
        <span class="flex-1 truncate text-[15px] text-slate-500">{{ __('search-modal.placeholder_bar') }}</span>
        <span class="shrink-0 rounded-xl bg-[#C62E2E] px-5 py-3 text-sm font-semibold text-white
                     group-hover:bg-[#A82424] transition">
            {{ __('home-hero.search_button') }}
        </span>
    </button>
    @else
    {{-- SEARCH BAR --}}
    <div @click="openModal()"
        class="mt-10 relative
        bg-white border border-slate-200
        px-6 py-4 rounded-full shadow-sm hover:shadow-md
        cursor-pointer transition
        {{ $full ? 'w-full' : 'mx-auto max-w-xl flex items-center gap-3' }}">

        {{-- NORMAL (full değilken): solda svg + solda text --}}
        @unless ($full)
            <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-slate-400" fill="none" viewBox="0 0 24 24"
                stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="7"></circle>
                <path d="M20 20l-3.5-3.5"></path>
            </svg>

            <span class="text-slate-500">
                {{ __('search-modal.placeholder_bar') }}
            </span>
        @endunless

        {{-- FULL (Activities): ortada svg + text birlikte --}}
        @if ($full)
            <div class="flex items-center justify-center gap-3 w-full">
                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5 text-slate-400" fill="none"
                    viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                    stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="M20 20l-3.5-3.5"></path>
                </svg>

                <span class="text-slate-500">
                    {{ __('search-modal.placeholder_bar') }}
                </span>
            </div>
        @endif

    </div>
    @endif


    {{-- MODAL (body'ye taşınır; animasyonlu/üst üste binen kutuların içinde kalmasın). İçinin HTML'i resources/js/search-modal.js'te
         (sabit, dilden bağımsız; sayfaya ~7 KB yazılmıyor): yazılar (t) ve öneriler (sug) globalSearch'e verilen listeden okunur. --}}
    <template x-teleport="body">
    {{-- Telefonda tam ekran: üst/yükseklik klavyenin üstünde kalan görünür alana (visualViewport) göre --vvt/--vvh --}}
    <div x-show="open" x-cloak x-ref="overlay" x-transition.opacity.duration.200ms
        class="fixed inset-x-0 top-[var(--vvt,0px)] z-[100] flex h-[var(--vvh,100dvh)] flex-col items-center md:inset-y-0 md:top-0 md:h-auto md:px-3 md:py-[10vh]"
        x-html="tsSearchModal" role="dialog" aria-modal="true" aria-label="{{ __('search-modal.placeholder_input') }}"></div>
    </template>

</div>


{{-- Arama kutusunun kodu resources/js/components.js'te (globalSearch): her sayfada satır içi ~10 KB yazılmasın, tarayıcı önbelleğe alsın --}}

