{{--
    Hava durumu sayfası: seçilen günün (yarın ve sonrası) kutuları — gün parçaları, "ne giysem", en iyi saatler.
    Veri other/weather'daki kısa listeden (d = days[sel - 1], look); sınıflar bugünkü HTML ile, components/weather-tips ve
    components/weather-best-times'ın açık (dark=false) hâliyle aynı. Bugün sunucuda HTML olarak çizilir.
--}}
<template x-if="sel > 0">
    <div>
        <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]">
            <span class="h-px w-6 bg-[#C62E2E]"></span><span class="capitalize" x-text="d.n"></span><span x-text="' · ' + d.dl"></span>
        </p>
        <h2 class="mt-3 text-3xl font-extrabold tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ __('weather.today_title') }}</h2>

        <div class="mt-8 grid gap-6 lg:grid-cols-12">
            {{-- gün parçaları: [parça, başlık, saat aralığı, ikon, sıcaklık, durum, yağış, rüzgâr] --}}
            <template x-if="d.p.length">
                <div :class="d.tips.length ? 'lg:col-span-7' : 'lg:col-span-12'" class="grid grid-cols-2 gap-px overflow-hidden rounded-[28px] bg-slate-200/70 ring-1 ring-slate-200/80 sm:grid-cols-4">
                    <template x-for="(p, pi) in d.p" :key="p[0] + pi">
                        <div :class="{ morning: 'bg-gradient-to-b from-amber-100/80 to-white', afternoon: 'bg-gradient-to-b from-orange-100/70 to-white', evening: 'bg-gradient-to-b from-[#C62E2E]/[0.12] to-white', night: 'bg-gradient-to-b from-slate-900 to-slate-950 text-white' }[p[0]]" class="flex flex-col items-center px-3 py-6 text-center sm:px-4">
                            <p :class="p[0] === 'night' ? 'text-amber-300' : (pi === 0 ? 'text-[#C62E2E]' : 'text-slate-500')" class="text-[11px] font-bold uppercase tracking-[0.14em]" x-text="p[1]"></p>
                            <p :class="p[0] === 'night' ? 'text-white/45' : 'text-slate-400'" class="mt-0.5 text-[11px] tabular-nums" x-text="p[2]"></p>
                            <svg class="shrink-0 my-4 size-14" viewBox="0 0 24 24" fill="none" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use :href="'#' + p[3]"/></svg>
                            <p :class="p[0] === 'night' ? 'text-white' : 'text-slate-900'" class="text-3xl font-extrabold tracking-tight tabular-nums" x-text="p[4] + '°'"></p>
                            <p :class="p[0] === 'night' ? 'text-white/60' : 'text-slate-500'" class="mt-1 text-sm font-medium" x-text="p[5]"></p>
                            <p class="mt-4 flex flex-wrap justify-center gap-1.5">
                                <template x-if="p[6]">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-sky-50 px-2.5 py-1 text-[11px] font-bold text-sky-700 tabular-nums">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3s6 6.5 6 11a6 6 0 0 1-12 0c0-4.5 6-11 6-11Z"/></svg><span x-text="p[6]"></span>
                                    </span>
                                </template>
                                <span :class="p[0] === 'night' ? 'bg-white/10 text-white/80' : (p[7] >= 30 ? 'bg-white text-[#C62E2E] ring-1 ring-[#C62E2E]/15' : 'bg-white text-slate-600 ring-1 ring-slate-200')" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-bold tabular-nums">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8h10a3 3 0 1 0-3-3M3 12h15a3 3 0 1 1-3 3M3 16h7"/></svg><span x-text="p[7] + ' km/h'"></span>
                                </span>
                            </p>
                        </div>
                    </template>
                </div>
            </template>
            {{-- ne giysem: [ikon, başlık, açıklama?] --}}
            <template x-if="d.tips.length">
                <div :class="d.p.length ? 'lg:col-span-5' : 'lg:col-span-12'" class="relative isolate overflow-hidden rounded-[28px] bg-gradient-to-br from-[#C62E2E]/[0.08] via-white to-amber-50 p-6 ring-1 ring-[#C62E2E]/10 sm:p-7">
                    <svg class="pointer-events-none absolute -bottom-8 -right-8 -z-10 size-40 text-[#C62E2E] opacity-[0.06] rtl:-left-8 rtl:right-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3 3 6l2 4 3-1v12h8V9l3 1 2-4-5-3a4 4 0 0 1-8 0Z"/></svg>
                    <p class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.18em] text-[#C62E2E]">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3 3 6l2 4 3-1v12h8V9l3 1 2-4-5-3a4 4 0 0 1-8 0Z"/></svg>
                        <span x-text="d.tt"></span>
                    </p>
                    <ul class="divide-y divide-[#C62E2E]/10 mt-2">
                        <template x-for="(t, ti) in d.tips" :key="t[0]">
                            {{-- first:pt-2 yerine: x-for'un <template>'i listenin ilk çocuğu --}}
                            <li :class="ti === 0 ? 'pt-2 pb-4' : 'py-4'" class="flex items-center gap-4 last:pb-0">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-white text-[#C62E2E] shadow-sm ring-1 ring-[#C62E2E]/15">
                                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="look.tips[t[0]]"></svg>
                                </span>
                                <span class="min-w-0">
                                    <template x-if="t.length > 2">
                                        <span>
                                            <span class="block text-base font-extrabold leading-snug text-slate-900" x-text="t[1]"></span>
                                            <span class="mt-0.5 block text-sm leading-relaxed text-slate-500" x-text="t[2]"></span>
                                        </span>
                                    </template>
                                    <template x-if="t.length <= 2">
                                        <span class="block text-[15px] font-semibold leading-relaxed text-slate-800" x-text="t[1]"></span>
                                    </template>
                                </span>
                            </li>
                        </template>
                    </ul>
                </div>
            </template>
        </div>

        {{-- en iyi saatler: [tür, not, yarın mı, saat] --}}
        <h3 class="mt-12 text-xl font-extrabold tracking-tight text-slate-900">{{ __('weather.best_title') }}</h3>
        <template x-if="d.best.length">
            <div :class="d.bc" class="grid grid-cols-1 gap-4 sm:grid-cols-2 mt-4">
                <template x-for="b in d.best" :key="b[0]">
                    <div :class="{ photo: 'bg-gradient-to-br from-amber-100 via-amber-50 to-white', sport: 'bg-gradient-to-br from-[#C62E2E]/[0.12] via-[#C62E2E]/[0.04] to-white', coffee: 'bg-gradient-to-br from-orange-100 via-amber-50 to-white', dinner: 'bg-slate-950 text-white', rain: 'bg-gradient-to-br from-sky-100 via-sky-50 to-white' }[b[0]]" class="relative isolate overflow-hidden rounded-3xl p-5 ring-1 ring-slate-200/70 sm:p-6">
                        <svg :class="{ photo: 'text-amber-500', sport: 'text-[#C62E2E]', coffee: 'text-orange-500', dinner: 'text-white', rain: 'text-sky-500' }[b[0]]" class="pointer-events-none absolute -bottom-5 -right-5 -z-10 size-28 opacity-[0.12] rtl:-left-5 rtl:right-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="look.best[b[0]][0]"></svg>
                        <p class="flex items-center gap-2.5">
                            <span :class="{ photo: 'bg-amber-400 text-slate-950', sport: 'bg-[#C62E2E] text-white', coffee: 'bg-gradient-to-br from-amber-400 to-orange-500 text-white', dinner: 'bg-gradient-to-br from-[#FF6B6E] to-[#C62E2E] text-white', rain: 'bg-sky-500 text-white' }[b[0]]" class="grid size-10 shrink-0 place-items-center rounded-xl shadow-sm">
                                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" x-html="look.best[b[0]][0]"></svg>
                            </span>
                            <span :class="b[0] === 'dinner' ? 'text-white/70' : 'text-slate-600'" class="text-xs font-bold leading-snug" x-text="look.best[b[0]][1]"></span>
                        </p>
                        <p class="mt-5 flex items-baseline gap-2">
                            <span :class="b[0] === 'dinner' ? 'text-white' : 'text-slate-900'" class="text-4xl font-extrabold tracking-tight tabular-nums" x-text="b[3]"></span>
                            <template x-if="b[2]">
                                <span :class="b[0] === 'dinner' ? 'bg-white/10 text-amber-300' : 'bg-white/80 text-slate-500 ring-1 ring-slate-200'" class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider">{{ __('weather.tomorrow') }}</span>
                            </template>
                        </p>
                        <p :class="b[0] === 'dinner' ? 'text-white/60' : 'text-slate-500'" class="mt-1 text-sm" x-text="b[1]"></p>
                    </div>
                </template>
            </div>
        </template>
    </div>
</template>
