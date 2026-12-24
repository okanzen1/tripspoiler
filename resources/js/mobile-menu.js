/**
 * Telefon menüsünün HTML'i (partials/mobile-menu). Eskiden her sayfaya ~9 KB olarak yazılıyordu; artık pakette bir kez.
 * Sabit ve dilden bağımsız: sayfaya özgü her şey (adresler, yazılar, bu sayfada mı, kampanya, sosyal hesaplar) menünün
 * x-data'sındaki "m" listesinden Alpine ile okunur. Menü kökü (header'daki "menu" değeriyle açılan div) Blade'de kalır,
 * bu şablon onun içine x-html ile kurulur. Sınıflar eski Blade şablonuyla birebir aynı.
 */
window.tsMobileMenu = `
<div x-show="menu" x-transition.opacity.duration.300ms @click="menu = false"
    class="absolute inset-0 bg-slate-950/45 backdrop-blur-md"></div>

<aside x-show="menu"
    x-transition:enter="transition duration-300 ease-[cubic-bezier(0.22,1,0.36,1)]"
    x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
    x-transition:leave="transition duration-200 ease-in"
    x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
    class="absolute inset-y-0 right-0 isolate w-[86%] max-w-sm overflow-hidden bg-slate-950 text-white shadow-[-20px_0_60px_-20px_rgba(2,6,23,0.6)]">

    <img :src="m.bg" alt="" aria-hidden="true" loading="lazy" decoding="async" class="pointer-events-none absolute inset-0 -z-20 h-full w-full object-cover object-[30%_center]">
    <div class="pointer-events-none absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/80 via-slate-950/75 to-slate-950/95"></div>

    <div class="flex h-full flex-col overflow-y-auto overscroll-contain">

    <div class="flex items-center justify-between px-5 pt-5 pb-4">
        <a :href="m.home" class="flex items-center gap-2">
            <img :src="m.logo" alt="" width="140" height="160" class="h-10 w-auto">
            <span class="text-xl font-extrabold tracking-tight text-white">Trip<span class="text-[#C62E2E]">Spoiler</span></span>
        </a>
        <button type="button" @click="menu = false" :aria-label="m.close"
            class="grid size-10 place-items-center rounded-full bg-white/10 text-white ring-1 ring-white/15 backdrop-blur transition hover:bg-white/20">
            <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18" /></svg>
        </button>
    </div>

    <template x-if="m.camp">
        <div class="px-3 pb-2">
            <a :href="m.camp.u" @click="menu = false"
                class="campaign-shine relative flex items-center gap-3.5 overflow-hidden rounded-2xl bg-gradient-to-b from-amber-300 to-amber-400 px-3 py-3.5 text-[17px] font-bold text-slate-950 shadow-lg shadow-amber-900/30">
                <span class="grid size-10 place-items-center rounded-xl bg-white/40">
                    <svg class="campaign-wiggle size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19v4.5h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                </span>
                <span class="flex-1" x-text="m.camp.l"></span>
                <span class="grid min-w-6 place-items-center rounded-full bg-[#C62E2E] px-1.5 text-xs font-extrabold leading-6 text-white" x-text="m.camp.n"></span>
            </a>
        </div>
    </template>

    <nav class="px-3">
        <template x-for="l in m.links" :key="l.u">
            <a :href="l.u" @click="menu = false"
                class="flex items-center gap-3.5 rounded-2xl px-3 py-2.5 text-[16px] font-semibold transition"
                :class="l.a ? 'bg-white/15 text-white ring-1 ring-white/15 backdrop-blur' : 'text-white/90 hover:bg-white/10'">
                <span class="grid size-10 place-items-center rounded-xl" :class="l.a ? 'bg-[#C62E2E] text-white' : 'bg-white/10 text-white/80'">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" x-html="tsNavIcons[l.n]"></svg>
                </span>
                <span class="flex-1" x-text="l.l"></span>
                <svg class="size-4 text-white/40" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6" /></svg>
            </a>
        </template>
    </nav>

    <div class="px-5 pt-4">
        <a :href="m.act" @click="menu = false" x-text="m.cta"
            class="flex items-center justify-center rounded-2xl bg-[#C62E2E] px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-[#C62E2E]/20 transition hover:bg-[#A82424]"></a>
    </div>

    <div class="mt-6 border-t border-white/10 px-5 pt-5">
        <p class="mb-3 text-[11px] font-bold uppercase tracking-[0.14em] text-white/55" x-text="m.lang"></p>
        <div class="grid grid-cols-3 gap-2">
            <template x-for="l in tsLangs" :key="l.c">
                <a :href="l.u" :hreflang="l.c" x-text="l.n"
                    class="truncate rounded-xl px-2 py-2 text-center text-xs font-medium ring-1 transition"
                    :class="l.a ? 'bg-white text-slate-900 ring-white' : 'text-white/85 ring-white/20 bg-white/5 backdrop-blur hover:bg-white/15'"></a>
            </template>
        </div>
    </div>

    <div class="mt-auto flex flex-wrap items-center gap-2.5 px-5 pt-8 pb-6">
        <template x-for="s in tsSocials" :key="s.i">
            <a :href="s.u" target="_blank" rel="noopener" :aria-label="s.n" :title="s.n"
                class="grid size-9 place-items-center rounded-full text-white ring-1 ring-white/20 transition duration-300 hover:scale-110" :class="s.t">
                <svg class="size-[18px]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><use :href="'#' + s.i"/></svg>
            </a>
        </template>
        <span class="mt-2 w-full text-xs text-white/50" x-text="'© ' + m.year + ' TripSpoiler'"></span>
    </div>
    </div>
</aside>
`;
