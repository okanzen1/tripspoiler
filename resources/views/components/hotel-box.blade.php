{{-- Şehrin otelleri kutusu (şehir sayfası, "nerede kalınır" yazıları): bizim şehir otel sayfamıza götürür. Panelden kapalıysa
     ya da şehir gizliyse hiçbir şey yazmaz (App\Support\TravelLinks::page) --}}
@props(['city' => null])
@php $hotelsUrl = \App\Support\TravelLinks::page('hotel', $city); @endphp
@if ($hotelsUrl)
    <section class="bg-white py-8 md:py-10">
        <div class="mx-auto max-w-7xl px-4">
            <div class="flex flex-col gap-5 rounded-[24px] bg-slate-900 p-6 text-white sm:p-8 md:flex-row md:items-center md:justify-between">
                <div class="flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-white/10 ring-1 ring-white/15">
                        <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/></svg>
                    </span>
                    <div>
                        <p class="text-xl font-extrabold tracking-tight">{{ __('hotels.box_title', ['city' => $city->name]) }}</p>
                        <p class="mt-1 max-w-xl text-sm leading-relaxed text-white/70">{{ __('hotels.box_text') }}</p>
                    </div>
                </div>
                <a href="{{ $hotelsUrl }}"
                    class="inline-flex min-h-[48px] shrink-0 items-center justify-center gap-2 rounded-full bg-[#C62E2E] px-6 py-3 text-sm font-bold text-white transition hover:bg-[#A82424]">
                    {{ __('hotels.see') }}
                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            </div>
        </div>
    </section>
@endif
