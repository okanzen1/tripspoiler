{{--
    Oteller alanı (panel: Sayfalar › sayfa › Bölümler): başlık, şehrin otel siteleri ve otel sayfamızın bağlantısı.
    Şehri olmayan sayfada ana sayfadaki "şehir şehir oteller". Oteller panelden kapalıysa ya da şehir gizliyse görünmez.
    all: "tümünü gör" adresi (ana sayfada /hotels); verilmezse şehrin otel sayfası.
--}}
@props(['city' => null, 'color' => 'bg-white', 'all' => null])
@if (!$city)
    <x-travel-cities :color="$color" />
@elseif (($url = \App\Support\TravelLinks::page('hotel', $city)) && ($cards = \App\Support\TravelLinks::hotelCards($city)))
    <section class="{{ $color }} py-14 md:py-20">
        <div class="mx-auto max-w-7xl px-4">
            <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                <div class="min-w-0 max-w-3xl">
                    <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ __('travel.hotel.eyebrow') }}</p>
                    <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ __('hotels.title_city', ['city' => $city->name]) }}</h2>
                    <p class="mt-3 max-w-2xl text-base text-slate-600 md:text-lg">{{ __('hotels.firms_lead', ['city' => $city->name]) }}</p>
                </div>
                <a href="{{ $all ?? $url }}" class="group inline-flex shrink-0 items-center gap-1.5 text-sm font-semibold text-slate-900">
                    <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __('travel.hotel.see_all') }}</span>
                    <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180">→</span>
                </a>
            </div>
            <x-hotel-firms :cards="$cards" :city="$city" class="mt-8" />
            <x-partner-note class="mt-6" />
        </div>
    </section>
@endif
