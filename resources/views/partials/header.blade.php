@php
    // Anasayfada header, tam ekran hero görselinin üstünde şeffaf başlar; kaydırınca beyaza döner
    $transparentHeader = request()->routeIs('home');
    // Yayında kampanya varsa menüde parlak "Kampanyalar" düğmesi (yoksa hiç görünmez)
    $campaignCount = \App\Models\Campaign::liveCount();
@endphp
<header x-data="{ top: {{ $transparentHeader ? 'true' : 'false' }}, menu: false }"
    x-effect="document.documentElement.classList.toggle('overflow-hidden', menu); document.documentElement.classList.toggle('overlay-open', menu)"
    @if ($transparentHeader) x-init="top = window.scrollY < 24" @scroll.window="top = window.scrollY < 24"
    :data-transparent="top" data-transparent="true" @endif
    class="group sticky top-0 z-50 lg:relative border-b border-slate-200/70 bg-white/90 backdrop-blur transition-colors duration-300
           data-[transparent=true]:border-white/10 data-[transparent=true]:bg-transparent data-[transparent=true]:backdrop-blur-none">
    <div class="max-w-7xl mx-auto px-4 h-[68px] md:h-20 flex items-center justify-between gap-6">

        {{-- LOGO --}}
        <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0">
            <img src="{{ asset('images/logo-mark.webp') }}" alt="" width="140" height="160" class="h-11 md:h-14 w-auto">
            <span class="text-xl md:text-2xl font-extrabold tracking-tight text-slate-900 group-data-[transparent=true]:text-white">
                Trip<span class="text-[#C62E2E]">Spoiler</span>
            </span>
        </a>

        {{-- NAV --}}
        <nav class="hidden xl:flex flex-1 items-center justify-center gap-8 text-[15px] font-semibold text-slate-700 group-data-[transparent=true]:text-white">

            {{-- Oteller açıkken "Anasayfa" kalkar (logo zaten anasayfaya götürür): Aktiviteler başta, Oteller hemen yanında --}}
            @php $hotelsOpen = \App\Support\TravelLinks::available('hotel'); @endphp
            @unless ($hotelsOpen)
            <a href="{{ route('home') }}"
                class="{{ request()->routeIs('home') ? 'text-[#C62E2E] group-data-[transparent=true]:text-[#FF6B6E]' : 'hover:text-[#C62E2E] group-data-[transparent=true]:hover:text-[#FF6B6E]' }}">
                {{ __('navbar.home') }}
            </a>
            @endunless

            {{-- Aktiviteler: boşken çerçeveli hap, üstüne gelince kırmızı çerçeve, seçiliyken kırmızı dolu --}}
            <a href="{{ route('activities.index') }}"
                @class(['-mx-1 inline-flex h-10 items-center rounded-full px-4 ring-1 transition',
                    'bg-[#C62E2E] text-white ring-[#C62E2E] shadow-[0_8px_20px_-10px_rgba(198,46,46,0.9)] hover:bg-[#A82424] group-data-[transparent=true]:text-white' => request()->routeIs('activities.*'),
                    'ring-slate-200 hover:text-[#C62E2E] hover:ring-[#C62E2E]/50 group-data-[transparent=true]:ring-white/30 group-data-[transparent=true]:hover:bg-white/10 group-data-[transparent=true]:hover:text-white group-data-[transparent=true]:hover:ring-white/60' => !request()->routeIs('activities.*')])>
                {{ __('navbar.activities') }}
            </a>

            {{-- Oteller: Aktiviteler'le aynı hap --}}
            @if ($hotelsOpen)
                <a href="{{ route('hotels.index') }}"
                    @class(['-mx-1 inline-flex h-10 items-center rounded-full px-4 ring-1 transition',
                        'bg-[#C62E2E] text-white ring-[#C62E2E] shadow-[0_8px_20px_-10px_rgba(198,46,46,0.9)] hover:bg-[#A82424] group-data-[transparent=true]:text-white' => request()->routeIs('hotels.*'),
                        'ring-slate-200 hover:text-[#C62E2E] hover:ring-[#C62E2E]/50 group-data-[transparent=true]:ring-white/30 group-data-[transparent=true]:hover:bg-white/10 group-data-[transparent=true]:hover:text-white group-data-[transparent=true]:hover:ring-white/60' => !request()->routeIs('hotels.*')])>
                    {{ __('hotels.nav') }}
                </a>
            @endif

            {{-- Mağaza: yayında ürün yoksa hiç görünmez (App\Support\Shop) --}}
            @if (\App\Support\Shop::available())
                <a href="{{ route('shop.index') }}"
                    class="{{ request()->routeIs('shop.*') ? 'text-[#C62E2E] group-data-[transparent=true]:text-[#FF6B6E]' : 'hover:text-[#C62E2E] group-data-[transparent=true]:hover:text-[#FF6B6E]' }}">
                    {{ __('navbar.shop') }}
                </a>
            @endif

            <a href="{{ route('cities.index') }}"
                class="{{ request()->routeIs('cities.*') ? 'text-[#C62E2E] group-data-[transparent=true]:text-[#FF6B6E]' : 'hover:text-[#C62E2E] group-data-[transparent=true]:hover:text-[#FF6B6E]' }}">
                {{ __('navbar.cities') }}
            </a>

            <a href="{{ route('blog.index') }}"
                class="{{ request()->routeIs('blog.*') ? 'text-[#C62E2E] group-data-[transparent=true]:text-[#FF6B6E]' : 'hover:text-[#C62E2E] group-data-[transparent=true]:hover:text-[#FF6B6E]' }}">
                {{ __('navbar.blog') }}
            </a>




        </nav>

        {{-- RIGHT --}}
        <div class="hidden xl:flex items-center gap-3 shrink-0">

            {{-- Gezi planı (sağda, Fırsatlar'ın yanında; beyaz menüde koyu lacivert + altın yazı, resimli üstte şeffaf): ziyaretçi ne istediğini anlatır (PlanController); tablo kurulmadan görünmez --}}
            @if (\App\Support\PlanTrip::available())
                <a href="{{ route('plan') }}"
                    @class(['group/plan inline-flex h-10 items-center gap-1.5 rounded-full px-4 text-sm ring-1 transition',
                        'bg-gradient-to-r from-amber-300 via-amber-400 to-amber-500 text-slate-950 ring-amber-400 shadow-[0_8px_20px_-10px_rgba(245,158,11,0.9)]' => request()->routeIs('plan'),
                        'bg-slate-900 ring-slate-900 shadow-[0_8px_20px_-12px_rgba(15,23,42,0.7)] hover:bg-slate-800 group-data-[transparent=true]:bg-white/5 group-data-[transparent=true]:shadow-none group-data-[transparent=true]:ring-amber-300/50 group-data-[transparent=true]:hover:bg-white/10' => !request()->routeIs('plan')])>
                    <svg @class(['size-4 transition-transform group-hover/plan:rotate-12', 'text-slate-950' => request()->routeIs('plan'), 'text-amber-300' => !request()->routeIs('plan')]) viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4z"/><path d="M19 15l.8 2 2 .8-2 .8L19 21l-.8-2.4-2-.8 2-.8z"/></svg>
                    <span @class(['bg-gradient-to-r from-amber-200 via-amber-300 to-amber-400 bg-clip-text font-semibold text-transparent' => !request()->routeIs('plan'), 'font-semibold' => request()->routeIs('plan')])>{{ __('navbar.plan') }}</span>
                </a>
            @endif

            {{-- KAMPANYALAR: sıcak renkli, parlayan hap; köşede kampanya sayısı --}}
            @if ($campaignCount)
                <a href="{{ route('campaigns') }}" @if (request()->routeIs('campaigns')) aria-current="page" @endif
                    class="campaign-shine group/deal relative inline-flex h-10 items-center gap-2 overflow-hidden rounded-full bg-gradient-to-b from-amber-300 to-amber-400 pl-3.5 pr-4 text-sm font-bold text-slate-950 shadow-[0_10px_24px_-10px_rgba(245,158,11,0.9)] ring-1 ring-amber-500/40 transition hover:scale-[1.04] hover:from-amber-200 hover:to-amber-300">
                    <svg class="campaign-wiggle size-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19v4.5h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                    {{ __('navbar.campaigns') }}
                    <span class="grid min-w-5 place-items-center rounded-full bg-[#C62E2E] px-1.5 text-[11px] font-extrabold leading-5 text-white">{{ $campaignCount }}</span>
                </a>
            @endif

            {{-- LANGUAGE SWITCHER --}}
            <div class="relative">
                <input id="langToggle" type="checkbox" class="peer hidden">

                {{-- yan menüdeki (site kılavuzu) dil yuvarlağı gibi: seçili dilin renkleriyle dolu zemin, beyaz yazı --}}
                <label for="langToggle" style="{{ \App\Support\LocaleColors::gradient(app()->getLocale()) }}"
                    class="cursor-pointer flex items-center gap-1.5 h-10 px-3.5 rounded-full ring-1 ring-white
                           text-sm font-bold text-white select-none transition duration-300 [text-shadow:0_1px_2px_rgba(0,0,0,0.45)]
                           shadow-[0_10px_26px_-10px_rgba(15,23,42,0.6)] hover:-translate-y-0.5 peer-checked:ring-2 peer-checked:ring-[#C62E2E] peer-checked:ring-offset-2
                           group-data-[transparent=true]:ring-white/40">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" />
                    </svg>
                    {{ strtoupper(app()->getLocale()) }}

                    <svg class="w-3 h-3 mt-[1px]" fill="none" stroke="currentColor" stroke-width="2"
                        viewBox="0 0 24 24">
                        <path d="M6 9l6 6 6-6" />
                    </svg>
                </label>

                {{-- 12 dil iki sütunda, kaydırmadan hepsi görünür (eskiden kutu ~5 dil gösteriyordu, gerisi gizli kalıyordu) --}}
                <div
                    class="absolute right-0 mt-2 w-80 bg-white border border-slate-200 rounded-xl shadow-lg
                            hidden peer-checked:block">

                    <div class="grid grid-cols-2 gap-0.5 p-1.5">

                        {{-- diller layouts/app'teki tek listeden (window.tsLangs); footer'da gerçek bağlantılar var --}}
                        <template x-for="l in tsLangs" :key="l.c">
                            <a :href="l.u" :hreflang="l.c" :lang="l.c"
                                class="flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm hover:bg-slate-50"
                                :class="l.a ? 'bg-red-50 font-semibold text-[#C62E2E]' : 'text-slate-700'">
                                <span class="flex min-w-0 items-center gap-2"><span class="size-2.5 shrink-0 rounded-full ring-1 ring-black/10" :style="l.g"></span><span class="truncate" x-text="l.N"></span></span>
                                <span class="text-[10px] font-semibold uppercase text-slate-400" x-text="l.c"></span>
                            </a>
                        </template>

                    </div>

                </div>

            </div>

            {{-- İletişim düğmesi: koyu; iletişim sayfasındayken kırmızı --}}
            <a href="{{ route('contact') }}"
                @class(['group/contact inline-flex h-10 items-center gap-2 rounded-full pl-4 pr-5 text-sm font-semibold transition',
                    'bg-[#C62E2E] text-white hover:bg-[#A82424]' => request()->routeIs('contact'),
                    'bg-slate-900 text-white hover:bg-[#C62E2E] group-data-[transparent=true]:bg-white group-data-[transparent=true]:text-slate-900 group-data-[transparent=true]:hover:bg-[#C62E2E] group-data-[transparent=true]:hover:text-white' => !request()->routeIs('contact')])>
                <svg class="size-4 transition group-hover/contact:-rotate-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/></svg>
                {{ __('footer.contact') }}
            </a>

        </div>

        {{-- MOBILE --}}
        {{-- dil: tek dokunuşla açılan liste (masaüstündeki gibi) --}}
        <div x-data="{ lang: false }" @click.outside="lang = false" @keydown.escape.window="lang = false" class="relative ml-auto xl:hidden">
            <button type="button" @click="lang = !lang" :aria-expanded="lang" aria-label="{{ __('navbar.language') }}"
                class="flex h-10 items-center gap-1 rounded-full border border-slate-200 px-2.5 text-sm font-semibold text-slate-700 transition group-data-[transparent=true]:border-white/30 group-data-[transparent=true]:text-white">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" /><path d="M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z" /></svg>
                {{ strtoupper(app()->getLocale()) }}
                <svg class="size-3 transition" :class="lang && 'rotate-180'" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6" /></svg>
            </button>
            <div x-show="lang" x-cloak x-transition.opacity.duration.150ms
                class="absolute right-0 top-full z-50 mt-2 w-72 rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl rtl:left-0 rtl:right-auto">
                <div class="grid grid-cols-2 gap-0.5">
                    <template x-for="l in tsLangs" :key="l.c">
                        <a :href="l.u" :hreflang="l.c" :lang="l.c"
                            class="flex items-center justify-between gap-2 rounded-xl px-3 py-2.5 text-sm"
                            :class="l.a ? 'bg-red-50 font-semibold text-[#C62E2E]' : 'text-slate-700 active:bg-slate-50'">
                            <span class="flex min-w-0 items-center gap-2"><span class="size-2.5 shrink-0 rounded-full ring-1 ring-black/10" :style="l.g"></span><span class="truncate" x-text="l.N"></span></span>
                            <span class="text-[10px] font-semibold uppercase text-slate-400" x-text="l.c"></span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
        @if ($campaignCount)
            <a href="{{ route('campaigns') }}" aria-label="{{ __('navbar.campaigns') }}"
                class="relative ml-2 -mr-3 grid size-10 place-items-center rounded-full bg-gradient-to-b from-amber-300 to-amber-400 text-slate-950 shadow-[0_8px_20px_-8px_rgba(245,158,11,0.9)] xl:hidden">
                <span class="campaign-shine absolute inset-0 overflow-hidden rounded-full" aria-hidden="true"></span>
                <svg class="campaign-wiggle size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19v4.5h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                <span class="absolute -right-1 -top-1 grid size-[18px] place-items-center rounded-full bg-[#C62E2E] text-[10px] font-extrabold leading-none text-white ring-2 ring-white">{{ $campaignCount }}</span>
            </a>
        @endif
        <button type="button" class="xl:hidden -mr-2 p-2 text-slate-800 group-data-[transparent=true]:text-white" aria-label="Menu"
            @click="menu = true" :aria-expanded="menu">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24">
                <path d="M4 7h16M4 12h16M4 17h16" />
            </svg>
        </button>

    </div>

    @include('partials.mobile-menu')
</header>
