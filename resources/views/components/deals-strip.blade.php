{{--
    Aktivite listesinde filtrenin üstündeki kampanya şeridi: "Partnerlerimizle sizin için anlaştığımız kampanyalar" + kampanya etiketleri
    + "Kampanyaları gör". Panel › Kampanyalar'dan gelir; yayında kampanya yoksa hiç görünmez (bitiş günü geçince kendiliğinden kalkar).
--}}
@php
    $deals = rescue(fn () => \App\Models\Campaign::visible()->orderBy('sort_order')->orderByDesc('id')->get(), collect(), false);
    $ends = $deals->pluck('ends_at')->filter()->min();
@endphp
@if ($deals->isNotEmpty())
    <a href="{{ route('campaigns') }}" {{ $attributes->merge(['class' => 'group relative mb-4 flex flex-col gap-3 overflow-hidden rounded-[22px] bg-gradient-to-r from-emerald-50 via-white to-emerald-50 p-3.5 ring-1 ring-emerald-200/80 transition hover:ring-emerald-300 hover:shadow-[0_18px_40px_-28px_rgba(16,185,129,0.7)] sm:flex-row sm:items-center sm:gap-4 sm:px-4']) }}>
        {{-- arkada hafif parıltı --}}
        <span class="pointer-events-none absolute -right-10 -top-12 size-40 rounded-full bg-[radial-gradient(circle,rgba(16,185,129,0.18),transparent_65%)]" aria-hidden="true"></span>
        <span class="flex min-w-0 items-center gap-3">
            <span class="relative grid size-11 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-emerald-500 to-emerald-600 text-white shadow-[0_10px_22px_-10px_rgba(16,185,129,0.9)]">
                <svg class="size-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 12v8a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-8M2.5 7.5h19V12h-19zM12 21V7.5M12 7.5H8a2.5 2.5 0 1 1 0-5c2.5 0 4 5 4 5zM12 7.5h4a2.5 2.5 0 1 0 0-5c-2.5 0-4 5-4 5z"/></svg>
                <span class="absolute -right-1 -top-1 size-3 animate-ping rounded-full bg-emerald-400/70"></span>
                <span class="absolute -right-1 -top-1 size-3 rounded-full bg-emerald-400 ring-2 ring-white"></span>
            </span>
            <span class="min-w-0">
                <span class="block text-[15px] font-extrabold leading-snug tracking-[-0.01em] text-slate-900">{{ __('activities-page.deals_title') }}</span>
                @if ($ends)
                    <span class="mt-0.5 block text-xs font-medium text-emerald-700">{{ __('activities-page.deals_until', ['date' => $ends->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'de' ? 'Do MMMM' : 'D MMMM')]) }}</span>
                @endif
            </span>
        </span>
        <span class="flex flex-wrap items-center gap-1.5 sm:ms-auto">
            @foreach ($deals->take(3) as $deal)
                @if ($label = $deal->badge ?: $deal->title)
                    <span class="inline-flex items-center gap-1 rounded-full bg-white px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide text-emerald-700 ring-1 ring-emerald-200">
                        <svg class="size-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.2"/></svg>
                        {{ \Illuminate\Support\Str::limit($label, 40) }}
                    </span>
                @endif
            @endforeach
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-4 py-2 text-[13px] font-bold text-white shadow-[0_10px_22px_-12px_rgba(16,185,129,0.9)] transition group-hover:bg-emerald-700">
                {{ __('activities-page.deals_cta') }}
                <svg class="size-4 transition group-hover:translate-x-0.5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
        </span>
    </a>
@endif
