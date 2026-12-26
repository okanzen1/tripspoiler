/**
 * Arama penceresinin içi (components/search-modal). Eskiden arama kutusu olan sayfaya (anasayfa, hata sayfası) ~7 KB yazılıyordu.
 * Sabit ve dilden bağımsız: yazılar "t", öneriler (şehirler, oteller, popüler deneyimler) "sug" listesinden okunur (globalSearch, components.js).
 * Pencere kökü Blade'de kalır, bu şablon onun içine x-html ile kurulur. Sınıflar eski Blade şablonuyla birebir aynı.
 */
window.tsSearchModal = `
<div class="absolute inset-0 bg-slate-950/60 backdrop-blur-md" @click="close()"></div>
<div aria-hidden="true" class="pointer-events-none hidden shrink-0 transition-[flex-grow] md:block duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
    :style="{ flexGrow: expanded() ? 0 : 1 }"></div>
<div x-show="open"
    x-transition:enter="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
    x-transition:enter-start="opacity-0 -translate-y-3 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
    class="relative flex h-full w-full flex-col overflow-hidden bg-white md:h-auto md:max-h-[84vh] md:max-w-2xl md:shrink-0 md:rounded-3xl md:shadow-[0_40px_120px_-20px_rgba(2,6,23,0.6)] md:ring-1 md:ring-black/5">
    <div class="flex shrink-0 items-center gap-3 border-b border-slate-100 px-4 md:px-6">
        <svg class="h-5 w-5 shrink-0 text-[#C62E2E]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path>
        </svg>
        <input x-ref="searchInput" x-model="query" @input="typed()" type="search" autocomplete="off" spellcheck="false"
            @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="go()"
            :placeholder="t.input" inputmode="search"
            enterkeyhint="search"
            class="h-14 md:h-16 w-full min-w-0 bg-transparent text-base md:text-lg font-medium text-slate-900 outline-none placeholder:font-normal placeholder:text-slate-400 [&::-webkit-search-cancel-button]:hidden">
        <button type="button" x-show="query.length" @click="query = ''; typed(); $refs.searchInput.focus()"
            class="shrink-0 rounded-full p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700" :aria-label="t.clear">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
        <button type="button" @click="close()" class="hidden md:inline-flex shrink-0 items-center rounded-md border border-slate-200 px-1.5 py-0.5 text-[11px] font-semibold text-slate-500 hover:bg-slate-50">esc</button>
        <button type="button" @click="close()" class="md:hidden shrink-0 text-sm font-semibold text-slate-500" x-text="t.cancel"></button>
    </div>
    <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-3 md:flex-initial md:px-4" x-ref="list">
        <template x-if="loading && !results.length">
            <div class="space-y-1 p-1">
                <template x-for="n in 4" :key="n">
                    <div class="flex items-center gap-3 rounded-2xl p-2.5">
                        <div class="h-12 w-12 shrink-0 animate-pulse rounded-xl bg-slate-100"></div>
                        <div class="flex-1 space-y-2">
                            <div class="h-3 w-3/4 animate-pulse rounded bg-slate-100"></div>
                            <div class="h-2.5 w-1/3 animate-pulse rounded bg-slate-100"></div>
                        </div>
                    </div>
                </template>
            </div>
        </template>
        <template x-if="results.length">
            <div class="space-y-3" x-transition:enter="transition duration-150 ease-out"
                x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-show="true">
                <template x-if="correctedNote()">
                    <p class="px-3 pt-1 text-[13px] text-slate-500"><span x-text="t.showingFor[0]"></span><strong class="text-slate-900" x-text="correctedNote()"></strong><span x-text="t.showingFor[1]"></span></p>
                </template>
                <template x-for="group in groups()" :key="group.type">
                    <div>
                        <p class="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400" x-text="labels[group.type]"></p>
                        <template x-for="item in group.items" :key="item.url">
                            <a :href="item.url" @mouseenter="active = item.index" :data-index="item.index"
                                :class="active === item.index ? 'bg-slate-50 ring-1 ring-slate-200' : ''"
                                class="group flex items-center gap-3.5 rounded-2xl p-2.5 transition">
                                <div class="relative h-12 w-12 shrink-0 overflow-hidden rounded-xl bg-slate-100 text-slate-900">
                                    <template x-if="item.image">
                                        <img :src="item.image" alt="" loading="lazy" class="h-full w-full object-cover">
                                    </template>
                                    <template x-if="!item.image">
                                        <span class="absolute inset-0 grid place-items-center" x-html="icons[item.type]"></span>
                                    </template>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px] font-semibold text-slate-900 [&_mark]:bg-transparent [&_mark]:text-[#C62E2E]" x-html="highlight(item.name)"></p>
                                    <p class="mt-0.5 truncate text-[13px] text-slate-500" x-text="item.subtitle"></p>
                                </div>
                                <svg :class="active === item.index ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-1'"
                                    class="h-4 w-4 shrink-0 text-slate-400 transition duration-200" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                            </a>
                        </template>
                    </div>
                </template>
                <a :href="resultsUrl()" x-show="total > results.length"
                    class="mx-1 flex items-center justify-center gap-2 rounded-2xl bg-slate-900 px-4 py-3 text-sm font-semibold text-white transition hover:bg-[#C62E2E]">
                    <span x-text="t.seeAll.replace('__N__', total)"></span>
                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            </div>
        </template>
        <template x-if="!loading && ready() && results.length === 0">
            <div class="px-3 py-8 text-center">
                <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-slate-100 text-slate-400">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5M8.5 11h5" /></svg>
                </div>
                <p class="mt-3 text-sm font-semibold text-slate-900" x-text="t.noResults"></p>
                <p class="mt-1 text-sm text-slate-500" x-text="t.noResultsHint"></p>
            </div>
        </template>
        <template x-if="!ready() && !loading">
            <div class="space-y-4 p-1">
                <template x-if="sug.cities.length">
                    <div>
                        <p class="px-2 pb-2 pt-1 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400" x-text="t.cities"></p>
                        <div x-data="{ allCities: false, cities: sug.cities }" class="flex max-h-56 flex-wrap gap-2 overflow-y-auto overscroll-contain px-2">
                            <template x-for="c in (allCities ? cities : cities.slice(0, 6))" :key="c[1]">
                                <a :href="/^https?:/.test(c[1]) ? c[1] : sug.cityBase + c[1]" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-3.5 py-1.5 text-sm font-medium text-slate-700 transition hover:border-[#C62E2E] hover:text-[#C62E2E]">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z" /><circle cx="12" cy="9.5" r="2.5" /></svg>
                                    <span x-text="c[0]"></span>
                                </a>
                            </template>
                            <template x-if="cities.length > 6">
                                <button type="button" x-show="!allCities" @click="allCities = true" class="inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-3.5 py-1.5 text-sm font-semibold text-white transition hover:bg-[#C62E2E]">
                                    <span x-text="t.allCities"></span>
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-if="sug.hotels && sug.hotels.length">
                    <div>
                        <p class="px-2 pb-2 pt-1 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400" x-text="t.hotels"></p>
                        <div class="flex flex-wrap gap-2 px-2">
                            <template x-for="h in sug.hotels" :key="h[1]">
                                <a :href="h[1]" class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-3.5 py-1.5 text-sm font-medium text-slate-700 transition hover:border-[#C62E2E] hover:text-[#C62E2E]">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/></svg>
                                    <span x-text="h[0]"></span>
                                </a>
                            </template>
                            <a :href="sug.hotelsUrl" class="inline-flex items-center gap-1.5 rounded-full bg-slate-900 px-3.5 py-1.5 text-sm font-semibold text-white transition hover:bg-[#C62E2E]">
                                <span x-text="t.allHotels"></span>
                                <svg class="h-3.5 w-3.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                            </a>
                        </div>
                    </div>
                </template>
                <template x-if="sug.activities.length">
                    <div>
                        <p class="px-2 pb-1 pt-1 text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400" x-text="t.popular"></p>
                        <template x-for="a in sug.activities" :key="a.url">
                            <a :href="a.url" class="group flex items-center gap-3.5 rounded-2xl p-2.5 transition hover:bg-slate-50">
                                <img :src="a.image" :alt="a.name" loading="lazy" class="h-12 w-12 shrink-0 rounded-xl bg-slate-100 object-cover">
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-[15px] font-semibold text-slate-900" x-text="a.name"></p>
                                    <p class="mt-0.5 truncate text-[13px] text-slate-500" x-text="a.subtitle"></p>
                                </div>
                                <svg class="h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                            </a>
                        </template>
                    </div>
                </template>
                <p class="px-2 pb-1 text-xs text-slate-400" x-text="t.minChars"></p>
            </div>
        </template>
    </div>
    <div class="hidden md:flex items-center gap-4 border-t border-slate-100 bg-slate-50/70 px-6 py-2.5 text-[11px] text-slate-500">
        <span class="inline-flex items-center gap-1"><kbd class="rounded border border-slate-200 bg-white px-1 font-sans">↑</kbd><kbd class="rounded border border-slate-200 bg-white px-1 font-sans">↓</kbd><span x-text="t.navigate"></span></span>
        <span class="inline-flex items-center gap-1"><kbd class="rounded border border-slate-200 bg-white px-1 font-sans">↵</kbd><span x-text="t.open"></span></span>
        <span class="inline-flex items-center gap-1"><kbd class="rounded border border-slate-200 bg-white px-1 font-sans">esc</kbd><span x-text="t.close"></span></span>
    </div>
</div>

<div aria-hidden="true" class="pointer-events-none hidden grow md:block"></div>
`;
