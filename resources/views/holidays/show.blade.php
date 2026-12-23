@extends('layouts.app')

@php
    $locale = app()->getLocale();
    $date = fn ($d) => $d->copy()->locale($locale)->isoFormat('LL');
    $weekday = fn ($d) => $d->copy()->locale($locale)->isoFormat('dddd');
    $range = fn ($a, $b) => $a->copy()->locale($locale)->isoFormat('LL') . ' – ' . $b->copy()->locale($locale)->isoFormat('LL');
    $count = $holidays->where('global', true)->count() ?: $holidays->count();
    $hasTentative = $holidays->contains('tentative', true);
    $hasRegional = $holidays->contains('global', false);
    $today = now()->startOfDay();
@endphp

@section('title', __('holidays.meta_title', ['country' => $name, 'year' => $year]) . ' | TripSpoiler')
@section('meta_description', __('holidays.meta_description', ['country' => $name, 'year' => $year, 'count' => $count]))

{{--
    Ülkenin tatil sayfası (/holidays/{ülke}/{yıl}): sıradaki tatil, yıl düğmeleri, tatil tablosu (tarih, gün, ad; tahmini ve
    bölgesel işaretleri), uzun hafta sonları (köprü günleriyle), gezgin notu, o ülkedeki turlarımız ve şehirlerimiz, aynı kıtadaki
    diğer ülkeler. Bilgi panelden (App\Support\Holidays); tatil adları panelde sitenin dillerine çevrilir.
--}}
@section('content')
    <section class="relative isolate overflow-hidden bg-slate-950 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 -z-10 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.28),transparent_65%)]"></div>
        <div class="mx-auto max-w-7xl px-4 pb-12 pt-6 md:pb-16 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('footer.home'), 'url' => route('home')],
                ['label' => __('holidays.eyebrow'), 'url' => route('holidays.index')],
                ['label' => __('holidays.title', ['country' => $name, 'year' => $year])],
            ]" />
            <div class="mt-10 flex flex-wrap items-end justify-between gap-6">
                <div class="max-w-3xl">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('holidays.eyebrow') }}</p>
                    <h1 class="mt-3 text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl"><span class="me-2">{{ $flag }}</span>{{ __('holidays.title', ['country' => $name, 'year' => $year]) }}</h1>
                    <p class="mt-4 text-lg text-white/75">{{ __('holidays.intro', ['country' => $name, 'year' => $year, 'count' => $count]) }}</p>
                </div>
                @if (count($country->years) > 1)
                    <nav class="flex gap-2" aria-label="{{ __('holidays.col_date') }}">
                        @foreach ($country->years as $y)
                            <a href="{{ route('holidays.show', ['country' => $country->slug, 'year' => $y]) }}" @class(['rounded-full px-5 py-2.5 text-sm font-bold transition', 'bg-white text-slate-900' => $y === $year, 'bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20' => $y !== $year])>{{ $y }}</a>
                        @endforeach
                    </nav>
                @endif
            </div>

            @if ($next)
                @php $left = (int) $today->diffInDays($next->day->copy()->startOfDay()); @endphp
                <div class="mt-8 inline-flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-white/10 px-5 py-4 ring-1 ring-white/15">
                    <span class="text-xs font-bold uppercase tracking-[0.16em] text-white/60">{{ __('holidays.next') }}</span>
                    <span class="text-lg font-bold">{{ $next->label }}</span>
                    <span class="text-white/80">{{ $date($next->day) }} · {{ $weekday($next->day) }}</span>
                    <span class="rounded-full bg-[#C62E2E] px-3 py-1 text-xs font-bold">{{ $left === 0 ? __('holidays.today') : ($left === 1 ? __('holidays.tomorrow') : __('holidays.in_days', ['count' => $left])) }}</span>
                </div>
            @endif
        </div>
    </section>

    <section class="bg-white py-12 md:py-16">
        <div class="mx-auto grid max-w-7xl gap-10 px-4 lg:grid-cols-12">
            {{-- TATİLLER --}}
            <div class="lg:col-span-7">
                <div class="overflow-hidden rounded-3xl ring-1 ring-slate-200">
                    <table class="w-full text-left text-[15px]">
                        <thead class="bg-slate-50 text-xs font-bold uppercase tracking-[0.12em] text-slate-500">
                            <tr>
                                <th class="px-4 py-3 sm:px-5">{{ __('holidays.col_date') }}</th>
                                <th class="hidden px-4 py-3 sm:table-cell">{{ __('holidays.col_day') }}</th>
                                <th class="px-4 py-3 sm:px-5">{{ __('holidays.col_holiday') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($holidays as $h)
                                <tr @class(['bg-red-50/60' => $next && $h->date === $next->date && $h->name === $next->name, 'text-slate-400' => $h->day->lt($today)])>
                                    <td class="whitespace-nowrap px-4 py-3 align-top font-semibold sm:px-5">{{ $date($h->day) }}<span class="block text-xs font-normal text-slate-500 sm:hidden">{{ $weekday($h->day) }}</span></td>
                                    <td class="hidden px-4 py-3 align-top sm:table-cell">{{ $weekday($h->day) }}</td>
                                    <td class="px-4 py-3 align-top sm:px-5">
                                        <span @class(['font-semibold', 'text-slate-900' => !$h->day->lt($today)])>{{ $h->label }}</span>
                                        @if ($h->local_name && $h->local_name !== $h->label)<span class="block text-xs text-slate-500">{{ $h->local_name }}</span>@endif
                                        @if ($h->tentative)<span class="mt-1 inline-block rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-800">{{ __('holidays.tentative') }}</span>@endif
                                        @unless ($h->global)<span class="mt-1 inline-block rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-bold text-slate-600">{{ __('holidays.regional') }}</span>@endunless
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($hasTentative || $hasRegional)
                    <ul class="mt-3 space-y-1 text-xs text-slate-500">
                        @if ($hasTentative)<li>{{ __('holidays.tentative_note') }}</li>@endif
                        @if ($hasRegional)<li>{{ __('holidays.regional_note') }}</li>@endif
                    </ul>
                @endif
            </div>

            {{-- UZUN HAFTA SONLARI + NOT --}}
            <aside class="space-y-6 lg:col-span-5">
                <div class="rounded-3xl bg-slate-950 p-6 text-white">
                    <h2 class="text-xl font-extrabold tracking-[-0.02em]">{{ __('holidays.long_title', ['country' => $name, 'year' => $year]) }}</h2>
                    <p class="mt-1 text-sm text-white/65">{{ __('holidays.long_text') }}</p>
                    @if ($weekends->isNotEmpty())
                        <ul class="mt-5 space-y-2">
                            @foreach ($weekends as $w)
                                <li class="flex items-center justify-between gap-3 rounded-2xl bg-white/[0.07] px-4 py-3 ring-1 ring-white/10">
                                    <span class="min-w-0">
                                        <span class="block font-semibold">{{ $range($w->start, $w->end) }}</span>
                                        @if ($w->bridges->isNotEmpty())<span class="block text-xs text-amber-300">{{ __('holidays.bridge', ['days' => $w->bridges->map(fn ($d) => $date($d))->implode(', ')]) }}</span>@endif
                                    </span>
                                    <span class="shrink-0 rounded-full bg-[#C62E2E] px-3 py-1 text-xs font-bold">{{ __('holidays.days', ['count' => $w->day_count]) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="mt-5 text-sm text-white/65">{{ __('holidays.no_long') }}</p>
                    @endif
                </div>
                <div class="rounded-3xl bg-amber-50 p-6 ring-1 ring-amber-200">
                    <h2 class="font-extrabold text-amber-950">✈️ {{ __('holidays.tip_title') }}</h2>
                    <p class="mt-2 text-sm leading-relaxed text-amber-900">{{ __('holidays.tip_text') }}</p>
                </div>
            </aside>
        </div>
    </section>

    {{-- TURLAR: kaydırıcı (ana sayfadaki popüler aktivitelerle aynı tasarım); ülke → kıta → sitenin popülerleri --}}
    @if ($activities->isNotEmpty())
        @php $typeLabel = fn ($type) => match ($type) { 'pass' => __('activities.type_pass'), 'package' => __('activities.type_package'), default => __('activities.type_product') }; @endphp
        <section class="bg-slate-50 pb-6 pt-14 md:pt-20" x-data="{
                atStart: true, atEnd: false,
                update() { const s = this.$refs.track; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
                go(dir) { const s = this.$refs.track; const card = s.querySelector('li'); const rtl = getComputedStyle(s).direction === 'rtl';
                    s.scrollBy({ left: (card.offsetWidth + 20) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
            }" x-init="update()">
            <div class="mx-auto max-w-7xl px-4">
                <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ __('holidays.eyebrow') }}</p>
                        <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ match ($activityScope) {
                            'country' => __('holidays.things_title', ['country' => $name]),
                            'continent' => __('holidays.popular_region', ['region' => __('holidays.continent_' . $continent)]),
                            default => __('holidays.popular_all'),
                        } }}</h2>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ route('activities.index', $activityScope === 'country' && $cities->count() === 1 ? ['city' => $cities->first()->slug] : []) }}" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __('holidays.all_activities') }}</span>
                            <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180">→</span>
                        </a>
                        <div class="ml-2 hidden items-center gap-2 md:flex">
                            @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                                <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}" aria-label="{{ __('most-popular-activities.' . $label) }}"
                                    class="grid size-11 place-items-center rounded-full bg-white text-slate-900 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <ul x-ref="track" @scroll.debounce.50ms="update()" class="-mx-2 mt-8 flex snap-x snap-mandatory scroll-px-2 gap-5 overflow-x-auto px-2 pb-10 pt-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($activities as $activity)
                        <li class="w-[82%] shrink-0 snap-start sm:w-[calc((100%-1.25rem)/2)] lg:w-[calc((100%-3*1.25rem)/4)]">
                            <a href="{{ route('activities.show', $activity->localSlug()) }}" class="group flex h-full flex-col overflow-hidden rounded-3xl bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_14px_36px_-24px_rgba(15,23,42,0.3)] ring-1 ring-slate-200/80 transition duration-500 hover:shadow-[0_28px_60px_-28px_rgba(15,23,42,0.45)]">
                                <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
                                    @if ($activity->cover)
                                        <x-cover-fit :src="$activity->cover->url('sm')" :alt="$activity->name" loading="lazy" decoding="async" class="h-full w-full transition duration-700 group-hover:scale-[1.06]" />
                                    @endif
                                    <div class="pointer-events-none absolute inset-x-0 top-0 h-16 bg-gradient-to-b from-black/30 to-transparent"></div>
                                    <span @class(['absolute left-3 top-3 rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide shadow-sm rtl:left-auto rtl:right-3', 'bg-[#C62E2E] text-white' => $activity->type === 'pass', 'bg-white/95 text-slate-900' => $activity->type !== 'pass'])>{{ $typeLabel($activity->type) }}</span>
                                </div>
                                <div class="flex flex-1 flex-col p-5">
                                    @if ($activity->city)
                                        <p class="inline-flex items-center gap-1 text-xs font-medium text-slate-500">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                                            {{ $activity->city->name }}
                                        </p>
                                    @endif
                                    <h3 class="mt-1.5 line-clamp-2 text-base font-bold leading-snug text-slate-900">{{ $activity->name }}</h3>
                                    <span class="mt-auto flex items-center justify-between border-t border-slate-100 pt-4 text-sm font-semibold">
                                        <span class="text-[#C62E2E]">{{ __('most-popular-activities.cta') }}</span>
                                        <span class="grid size-8 place-items-center rounded-full bg-slate-100 text-slate-700 transition duration-300 group-hover:bg-[#C62E2E] group-hover:text-white">
                                            <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                                        </span>
                                    </span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- GEZİ YAZILARI: kaydırıcı (ülke → kıta → en yeniler) --}}
    @if ($blogs->isNotEmpty())
        <section class="bg-white pb-6 pt-14 md:pt-20" x-data="{
                atStart: true, atEnd: false,
                update() { const s = this.$refs.track; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
                go(dir) { const s = this.$refs.track; const card = s.querySelector('li'); const rtl = getComputedStyle(s).direction === 'rtl';
                    s.scrollBy({ left: (card.offsetWidth + 20) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
            }" x-init="update()">
            <div class="mx-auto max-w-7xl px-4">
                <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ __('blog.blog') }}</p>
                        <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ match ($blogScope) {
                            'country' => __('holidays.blogs_title', ['country' => $name]),
                            'continent' => __('holidays.blogs_region', ['region' => __('holidays.continent_' . $continent)]),
                            default => __('holidays.blogs_all'),
                        } }}</h2>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ route('blog.index') }}" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __('holidays.all_blogs') }}</span>
                            <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180">→</span>
                        </a>
                        <div class="ml-2 hidden items-center gap-2 md:flex">
                            @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                                <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}" aria-label="{{ __('most-popular-activities.' . $label) }}"
                                    class="grid size-11 place-items-center rounded-full bg-white text-slate-900 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <ul x-ref="track" @scroll.debounce.50ms="update()" class="-mx-2 mt-8 flex snap-x snap-mandatory scroll-px-2 gap-5 overflow-x-auto px-2 pb-10 pt-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($blogs as $post)
                        <li class="w-[82%] shrink-0 snap-start sm:w-[calc((100%-1.25rem)/2)] lg:w-[calc((100%-2*1.25rem)/3)]">
                            <a href="{{ route('blog.show', $post->localSlug()) }}" class="group block">
                                <div class="relative aspect-[4/3] overflow-hidden rounded-[22px] bg-slate-200 ring-1 ring-slate-900/5">
                                    <img src="{{ $post->coverUrl('sm') }}" alt="{{ $post->title }}" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-700 group-hover:scale-[1.06]">
                                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/55 via-transparent to-transparent opacity-80 transition group-hover:opacity-100"></div>
                                    <span class="absolute bottom-3 left-3 inline-flex items-center gap-1 text-[11px] font-semibold text-white/90 rtl:left-auto rtl:right-3">
                                        <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>
                                        {{ __('blog-page.min_read', ['count' => $post->readingMinutes()]) }}
                                    </span>
                                </div>
                                <h3 class="mt-3.5 line-clamp-2 text-[17px] font-extrabold leading-snug tracking-[-0.01em] text-slate-900 transition group-hover:text-[#C62E2E]">{{ $post->title }}</h3>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ŞEHİRLER + DİĞER ÜLKELER --}}
    <section class="bg-slate-50 py-12 md:py-16">
        <div class="mx-auto max-w-7xl space-y-10 px-4">
            @if ($cities->isNotEmpty())
                <div>
                    <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('holidays.cities_title', ['country' => $name]) }}</h2>
                    <ul class="mt-4 flex flex-wrap gap-2">
                        @foreach ($cities as $c)
                            <li><a href="{{ route('cities.show', $c->slug) }}" class="inline-flex rounded-full bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-800 transition hover:bg-[#C62E2E] hover:text-white">{{ $c->name }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($others->isNotEmpty())
                <div>
                    <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('holidays.other_countries') }}</h2>
                    <ul class="mt-4 grid grid-cols-2 gap-x-6 gap-y-1 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($others as $c)
                            <li><a href="{{ route('holidays.show', ['country' => $c->slug, 'year' => in_array($year, $c->years, true) ? $year : end($c->years)]) }}" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[15px] text-slate-700 transition hover:bg-slate-50 hover:text-[#C62E2E]"><span class="text-base leading-none">{{ $c->flag }}</span><span class="truncate">{{ $c->name }}</span></a></li>
                        @endforeach
                    </ul>
                    <a href="{{ route('holidays.index') }}" class="mt-4 inline-block text-sm font-bold text-[#C62E2E] hover:underline">{{ __('holidays.back') }} →</a>
                </div>
            @endif
            <p class="text-xs text-slate-400">{{ __('holidays.source') }}</p>
        </div>
    </section>
@endsection
