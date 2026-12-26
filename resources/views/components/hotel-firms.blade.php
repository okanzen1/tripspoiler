{{-- Şehrin otellerini açan firma kartları (App\Support\TravelLinks::hotelCards): Oteller sayfası ve Oteller alanı. Bilgisayarda 4, telefonda 2 yan yana --}}
@props(['cards', 'city'])

<ul {{ $attributes->class('grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4') }}>
    @foreach ($cards as $card)
        <li>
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
                    <span class="mt-1.5 block text-[11px] leading-snug text-white/75 sm:text-xs">{{ __('hotels.more_text', ['city' => $city->name]) }}</span>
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
