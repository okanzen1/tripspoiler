{{--
    Koyu banner'larda şehir seçici (cam kutu + açılır liste). Şehir seçimi sayfalar arasında ortaktır (session).
    $cities, $current (City), $url (fn (City) => adres), $meta (fn (City) => alt satır), $label (kutudaki küçük başlık).
    İsteğe bağlı $group (fn (City) => grup adı): grup değişince listede ara başlık çıkar (ör. hava durumu: sitedeki / dünya şehirleri).
    Banner'da x-data="{ picker: false }" varsa menü açıkken banner üste çıkar (yapışkan çubukların arkasında kalmasın).
    İsteğe bağlı $lazy = true: liste satırları HTML yerine kısa JSON'dan çizilir (hava durumu: yüzlerce şehir, her satır ~1 KB);
    görünüm aynı. Bağlantılar yalnızca tarayıcıda oluşur: yalnızca dizine girmeyen (?city=) adresler için kullanılır.
--}}
@php
    $flagOf = fn ($c) => $c?->country?->code ? implode('', array_map(fn ($ch) => mb_chr(0x1F1E6 + ord($ch) - 65), str_split(strtoupper($c->country->code)))) : '';
@endphp

<div x-data="{ open: false, q: '',
        norm(t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i') },
        match(s) { return !this.q || s.includes(this.norm(this.q)) },
        get none() { return !!this.q && ![...this.$refs.items.querySelectorAll('[data-search]')].some((el) => this.match(el.dataset.search)) } }"
    x-effect="if ('picker' in $data) picker = open; document.documentElement.classList.toggle('sheet-open', open); if (open) { q = ''; $nextTick(() => { if (matchMedia('(min-width: 1024px)').matches) $refs.q?.focus() }) }"
    @click.outside="open = false" @keydown.escape.window="open = false" class="relative w-full">
    <button type="button" @click="open = !open" :aria-expanded="open"
        :class="open ? 'bg-white/[0.16] ring-white/40' : 'ring-white/15 hover:ring-white/30'"
        class="flex w-full items-center gap-3 rounded-2xl bg-white/[0.08] px-4 py-3 text-left text-white ring-1 backdrop-blur-md transition">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/10 text-xl leading-none ring-1 ring-white/15" aria-hidden="true">{{ $flagOf($current) ?: '📍' }}</span>
        <span class="min-w-0 flex-1">
            <span class="block text-[10px] font-bold uppercase tracking-[0.16em] text-white/50">{{ $label }}</span>
            <span class="block truncate text-sm font-bold">{{ $current->name }}</span>
        </span>
        <svg class="size-4 shrink-0 text-white/60 transition duration-300" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
    </button>
    <div x-show="open" x-cloak
        x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 -translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0 -translate-y-1"
        class="absolute left-0 top-full z-50 mt-2 w-full min-w-[18rem] origin-top overflow-hidden rounded-3xl bg-white text-slate-900 shadow-[0_30px_70px_-20px_rgba(2,6,23,0.6)] ring-1 ring-slate-200 rtl:left-auto rtl:right-0">
        <p class="border-b border-slate-100 px-5 py-3 text-[11px] font-bold uppercase tracking-[0.16em] text-slate-400">{{ $label }} · {{ __('cities-page.cities_count', ['count' => $cities->count()]) }}</p>
        @if ($cities->count() > 5)
            <label class="mx-3 mt-3 flex items-center gap-3 rounded-2xl bg-slate-100 px-4 py-2.5 ring-1 ring-transparent focus-within:bg-white focus-within:ring-[#C62E2E]/40">
                <svg class="size-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6"/><path d="m19.5 19.5-4.2-4.2"/></svg>
                <input x-ref="q" x-model="q" type="search" autocomplete="off" autocorrect="off" spellcheck="false" enterkeyhint="search" placeholder="{{ __('activities-page.search_city') }}" class="min-w-0 flex-1 bg-transparent text-base sm:text-[15px] font-medium outline-none placeholder:font-normal placeholder:text-slate-400 [&::-webkit-search-cancel-button]:hidden">
            </label>
        @endif
        <div x-ref="items" class="max-h-80 touch-pan-y overflow-y-auto overscroll-contain p-2">
            @if ($lazy ?? false)
                @php
                    // [adres, arama metni, bayrak, ad, alt satır, seçili mi, grup]
                    $pickerItems = $cities->map(fn ($c) => [$url($c), $c->searchText(), $flagOf($c) ?: '📍', $c->name, $meta($c), $c->is($current), isset($group) ? $group($c) : null])->values();
                    $pickerId = 'city-picker-' . substr(md5($label), 0, 6);
                @endphp
                <script type="application/json" id="{{ $pickerId }}">{!! json_encode($pickerItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
                <div x-data="{ items: JSON.parse(document.getElementById('{{ $pickerId }}').textContent) }">
                    <template x-for="(c, i) in items" :key="c[0]">
                        <div>
                            <template x-if="c[6] && (i === 0 || items[i - 1][6] !== c[6])">
                                <p x-show="!q" :class="i > 0 && 'mt-1 border-t border-slate-100 pt-3'" class="px-3 pb-1.5 pt-2 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400" x-text="c[6]"></p>
                            </template>
                            <a :href="c[0]" :data-search="c[1]" x-show="match(c[1])"
                                :class="c[5] ? 'bg-slate-50 ring-1 ring-slate-200' : 'hover:bg-slate-50'" class="group flex items-center gap-3.5 rounded-2xl p-2.5 transition">
                                <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-2xl leading-none" x-text="c[2]"></span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-[15px] font-bold" x-text="c[3]"></span>
                                    <span class="block truncate text-xs text-slate-500" x-text="c[4]"></span>
                                </span>
                                <template x-if="c[5]">
                                    <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#C62E2E] text-white">
                                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                    </span>
                                </template>
                                <template x-if="!c[5]">
                                    <svg class="size-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                                </template>
                            </a>
                        </div>
                    </template>
                </div>
            @else
            @php $lastGroup = null; @endphp
            @foreach ($cities as $c)
                @if (isset($group) && ($g = $group($c)) !== $lastGroup)
                    <p x-show="!q" @class(['px-3 pb-1.5 pt-2 text-[10px] font-bold uppercase tracking-[0.16em] text-slate-400', 'mt-1 border-t border-slate-100 pt-3' => $lastGroup !== null])>{{ $g }}</p>
                    @php $lastGroup = $g; @endphp
                @endif
                <a href="{{ $url($c) }}" data-search="{{ $c->searchText() }}" x-show="match($el.dataset.search)"
                    @class(['group flex items-center gap-3.5 rounded-2xl p-2.5 transition', 'bg-slate-50 ring-1 ring-slate-200' => $c->is($current), 'hover:bg-slate-50' => !$c->is($current)])>
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-slate-100 text-2xl leading-none">{{ $flagOf($c) ?: '📍' }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[15px] font-bold">{{ $c->name }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ $meta($c) }}</span>
                    </span>
                    @if ($c->is($current))
                        <span class="grid size-7 shrink-0 place-items-center rounded-full bg-[#C62E2E] text-white">
                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                        </span>
                    @else
                        <svg class="size-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-slate-500 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    @endif
                </a>
            @endforeach
            @endif
            <p x-show="none" x-cloak class="px-4 py-8 text-center text-sm text-slate-500">{{ __('activities-page.no_city') }}</p>
        </div>
    </div>
</div>
