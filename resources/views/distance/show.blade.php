@extends('layouts.app')

@php
    $locale = app()->getLocale();
    $num = fn ($n) => class_exists(\NumberFormatter::class) ? (new \NumberFormatter($locale, \NumberFormatter::DECIMAL))->format(round($n)) : number_format($n);
    $dur = function (int $minutes) {
        $h = intdiv(abs($minutes), 60);
        $m = abs($minutes) % 60;

        return trim(($h ? $h . ' ' . __('time.h') : '') . ($m ? ' ' . $m . ' ' . __('time.m') : ''));
    };
    $country = fn ($city) => \App\Support\Holidays::name($city->country->code);
    $flag = fn ($city) => \App\Support\Holidays::flag($city->country->code);
    $diffText = $diff === 0 ? __('distance.same') : __($diff > 0 ? 'distance.ahead' : 'distance.behind', ['city' => $b->name, 'diff' => $dur($diff)]);
@endphp

@section('title', \App\Support\SeoTitle::pick(__('distance.meta_title', ['from' => $a->name, 'to' => $b->name]) . ' | TripSpoiler', __('distance.meta_title_short', ['from' => $a->name, 'to' => $b->name]) . ' | TripSpoiler', $a->name . ' – ' . $b->name))
@section('meta_description', __('distance.meta_description', ['from' => $a->name, 'to' => $b->name, 'km' => $num($km), 'mi' => $num($miles)]))
{{-- paylaşım resmi: iki şehirden birinin kendi banner'ı; yoksa layout'un zinciri (ana sayfa resmi) --}}
@if ($ogCity = \App\Models\PageBanner::cityImage([$a->id, $b->id]))
    @section('og_image', $ogCity)
@endif
{{-- Google'a yalnızca seçilmiş çiftler, tek yönde (alfabetik): diğerleri açılır ama dizine girmez --}}
@if (!$indexed || $canonicalReversed)
    @section('robots', 'noindex, follow')
@endif

{{--
    Şehir karşılaştırma (/distance/{a}/{b}): iki şehrin fotoğrafı yan yana, aralarında uçak yayı ve mesafe, iki canlı saat;
    mesafe / uçuş süresi / saat farkı kartları, 24 saatlik "aramak için uygun saat" şeridi, şehir değiştirme formu,
    iki şehrin turları ve gezi yazıları (kaydırıcı), iki şehirden başka mesafeler. Hesaplama: App\Support\CityPairs.
--}}
@section('content')
    <div x-data="{
            now: new Date(), locale: @js($locale), timer: null,
            init() { this.timer = setInterval(() => this.now = new Date(), 1000) },
            destroy() { clearInterval(this.timer) },
            clock(tz) { const p = window.tsTime.parts(tz, this.now); return window.tsTime.pad(p.h) + ':' + window.tsTime.pad(p.mi) },
            date(tz) { return window.tsTime.format(this.now, tz, this.locale, { weekday: 'long', day: 'numeric', month: 'long' }) },
        }">

        {{-- ÜST: iki şehrin fotoğrafı, uçak yayı, canlı saatler --}}
        <section class="relative isolate overflow-hidden bg-slate-950 text-white">
            <div class="absolute inset-0 -z-20 grid grid-cols-2">
                @foreach ([$imageA, $imageB] as $img)
                    <div class="relative overflow-hidden">
                        @if ($img)<img src="{{ $img }}" alt="{{ $loop->first ? $a->name : $b->name }}" class="h-full w-full object-cover" fetchpriority="high">@endif
                    </div>
                @endforeach
            </div>
            <div aria-hidden="true" class="absolute inset-0 -z-10 bg-slate-950/70"></div>
            <div aria-hidden="true" class="absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/60 via-transparent to-slate-950"></div>

            <div class="mx-auto max-w-7xl px-4 pb-24 pt-6 md:pb-32 md:pt-8">
                <x-breadcrumbs dark :items="[
                    ['label' => __('footer.home'), 'url' => route('home')],
                    ['label' => __('distance.eyebrow'), 'url' => route('distance.index')],
                    ['label' => __('distance.title', ['from' => $a->name, 'to' => $b->name])],
                ]" />

                <div class="mt-10 text-center">
                    <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('distance.eyebrow') }}</p>
                    <h1 class="mx-auto mt-3 max-w-4xl text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl lg:text-6xl">{{ __('distance.title', ['from' => $a->name, 'to' => $b->name]) }}</h1>
                </div>

                <div class="mx-auto mt-10 grid max-w-5xl grid-cols-[1fr_auto_1fr] items-center gap-3 sm:gap-6">
                    @foreach ([[$a, $tzA], 'arc', [$b, $tzB]] as $item)
                        @if ($item === 'arc')
                            {{-- uçak yayı + mesafe --}}
                            <div class="relative w-20 text-center sm:w-56">
                                <svg viewBox="0 0 220 70" class="hidden w-full sm:block" aria-hidden="true">
                                    <path d="M8 62 Q110 -18 212 62" fill="none" stroke="rgba(255,255,255,.55)" stroke-width="2" stroke-dasharray="5 7" />
                                    <circle cx="8" cy="62" r="5" fill="#E0393E" /><circle cx="212" cy="62" r="5" fill="#E0393E" />
                                </svg>
                                <span class="mx-auto -mt-2 grid size-12 place-items-center rounded-full bg-[#C62E2E] shadow-lg shadow-[#C62E2E]/40 sm:-mt-14">
                                    <svg class="size-6 rotate-45 rtl:-rotate-45" viewBox="0 0 24 24" fill="currentColor"><path d="M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5z"/></svg>
                                </span>
                                <p class="mt-3 text-lg font-extrabold tabular-nums sm:text-2xl">{{ $num($km) }} {{ __('distance.km') }}</p>
                                <p class="text-xs text-white/60">{{ __('distance.straight') }}</p>
                            </div>
                        @else
                            @php [$city, $tz] = $item; @endphp
                            <a href="{{ route('cities.show', $city->slug) }}" class="group rounded-3xl bg-white/[0.08] p-4 text-center ring-1 ring-white/15 backdrop-blur-md transition hover:bg-white/[0.14] sm:p-6">
                                <p class="text-2xl leading-none sm:text-3xl">{{ $flag($city) }}</p>
                                <p class="mt-2 truncate text-lg font-extrabold sm:text-2xl">{{ $city->name }}</p>
                                <p class="truncate text-xs text-white/60 sm:text-sm">{{ $country($city) }}</p>
                                <p class="mt-3 font-mono text-3xl font-bold tabular-nums tracking-tight sm:text-5xl" x-text="clock(@js($tz))">{{ \Illuminate\Support\Carbon::now($tz)->format('H:i') }}</p>
                                <p class="mt-1 truncate text-xs capitalize text-white/60 sm:text-sm" x-text="date(@js($tz))"></p>
                            </a>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>

        {{-- KARTLAR: mesafe, uçuş, saat farkı --}}
        <section class="relative z-10 -mt-14 md:-mt-20">
            <div class="mx-auto grid max-w-5xl gap-4 px-4 sm:grid-cols-3">
                @foreach ([
                    ['distance', __('distance.distance'), $num($km) . ' ' . __('distance.km'), $num($miles) . ' ' . __('distance.mi') . ' · ' . __('distance.straight'), 'M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4'],
                    ['flight', __('distance.flight'), $flight ? __('distance.approx', ['time' => $dur($flight)]) : '—', $flight ? __('distance.flight_note') : __('distance.no_flight'), 'M21 16v-2l-8-5V3.5a1.5 1.5 0 0 0-3 0V9l-8 5v2l8-2.5V19l-2 1.5V22l3.5-1 3.5 1v-1.5L13 19v-5.5z'],
                    ['time', __('distance.time_diff'), $diff === 0 ? __('distance.same') : ($diff > 0 ? '+' : '−') . $dur($diff), $diffText, 'M12 7v5l3 2M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'],
                ] as [$key, $label, $value, $sub, $icon])
                    <div class="rounded-3xl bg-white p-6 shadow-[0_24px_60px_-30px_rgba(15,23,42,0.45)] ring-1 ring-slate-200">
                        <span @class(['grid size-11 place-items-center rounded-2xl', 'bg-red-50 text-[#C62E2E]' => $key === 'distance', 'bg-sky-50 text-sky-600' => $key === 'flight', 'bg-amber-50 text-amber-600' => $key === 'time'])>
                            <svg class="size-5" viewBox="0 0 24 24" @if ($key === 'flight') fill="currentColor" @else fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" @endif><path d="{{ $icon }}" /></svg>
                        </span>
                        <p class="mt-4 text-xs font-bold uppercase tracking-[0.16em] text-slate-500">{{ $label }}</p>
                        <p class="mt-1 text-3xl font-extrabold tracking-tight text-slate-900">{{ $value }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ $sub }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- kartların hemen altında iki şehrin öne çıkan ürünleri (alttaki kaydırıcının ilk 3'ü) --}}
        <x-activity-strip :activities="$activities" :title="__('distance.tours_title', ['a' => $a->name, 'b' => $b->name])" :link="$tourCity ? route('activities.city', ['city' => $tourCity->slug]) : route('activities.index')" />

        {{-- KARŞILAŞTIRMA TABLOSU: iki şehir yan yana --}}
        <section class="bg-white py-12 md:py-16">
            <div class="mx-auto max-w-5xl px-4">
                <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">{{ __('distance.compare_title', ['a' => $a->name, 'b' => $b->name]) }}</h2>
                @php
                    $money = fn ($code) => $code ? $code . ' · ' . (class_exists(\NumberFormatter::class) ? (new \NumberFormatter($locale . '@currency=' . $code, \NumberFormatter::CURRENCY))->getSymbol(\NumberFormatter::CURRENCY_SYMBOL) : '') : '—';
                    $fx = function ($amount, $code) use ($locale) {
                        $f = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
                        $digits = $amount < 10 && $amount != 1 ? 2 : 0;
                        $f->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $digits);
                        $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $digits);

                        return $f->formatCurrency($amount, $code);
                    };
                    $rows = [
                        ['row_country', fn ($c, $i) => e($flag($c) . ' ' . $country($c))],
                        ['row_population', fn ($c, $i) => $c->population ? e($num($c->population)) : '—'],
                        ['row_weather', fn ($c, $i) => $i['weather']
                            ? '<span class="inline-flex items-center gap-2"><span class="inline-block size-7">' . \Illuminate\Support\Facades\Blade::render('<x-weather-icon :condition="$c" class="size-7" />', ['c' => $i['weather']['condition']]) . '</span><strong class="text-slate-900">' . e($i['weather']['temp']) . '°</strong> ' . e(__('weather.c_' . $i['weather']['condition'])) . '</span>'
                            : '—'],
                        ['row_time', fn ($c, $i) => '<span class="font-semibold text-slate-900" x-text="clock(' . e(json_encode($i['facts']['tz'])) . ')"></span> <span class="text-slate-500">' . e($i['facts']['offset']) . '</span>'],
                        ['row_sun', fn ($c, $i) => e(($i['sun']['sunrise'] ?? '—') . ' · ' . ($i['sun']['sunset'] ?? '—'))],
                        ['row_day', fn ($c, $i) => $i['day'] ? e($dur($i['day'])) : '—'],
                        ['row_currency', fn ($c, $i) => e($money($i['currency']))],
                        ['row_holiday', fn ($c, $i) => $i['holiday']
                            ? '<a href="' . e($i['holiday']->url) . '" class="font-semibold text-slate-900 underline decoration-slate-300 underline-offset-2 hover:text-[#C62E2E]">' . e($i['holiday']->label) . '</a><span class="block text-xs text-slate-500">' . e($i['holiday']->day->copy()->locale($locale)->isoFormat('LL')) . '</span>'
                            : '—'],
                        ['row_site', fn ($c, $i) => '<a href="' . e(route('cities.show', $c->slug)) . '" class="font-semibold text-[#C62E2E] hover:underline">' . e(__('distance.open_city')) . ' →</a><span class="block text-xs text-slate-500">' . e(__('distance.tours_count', ['count' => $i['tours']])) . ' · ' . e(__('distance.guides_count', ['count' => $i['guides']])) . '</span>'],
                    ];
                    // Oteller satırı: iki şehrin otel sayfası (panelden kapalıysa satır yok)
                    $stays = [$a->id => \App\Support\TravelLinks::page('hotel', $a), $b->id => \App\Support\TravelLinks::page('hotel', $b)];
                    if (array_filter($stays)) {
                        $rows[] = ['hotels', fn ($c, $i) => $stays[$c->id] ? '<a href="' . e($stays[$c->id]) . '" class="font-semibold text-[#C62E2E] hover:underline">' . e(__('hotels.see')) . ' →</a>' : '—'];
                    }
                @endphp
                <div class="mt-7 overflow-hidden rounded-3xl ring-1 ring-slate-200">
                    <table class="w-full table-fixed text-left text-[15px]">
                        <thead>
                            <tr class="bg-slate-950 text-white">
                                <th class="w-[28%] px-4 py-4 sm:px-6"><span class="sr-only">{{ __('distance.compare') }}</span></th>
                                @foreach ([$a, $b] as $c)
                                    <th class="px-4 py-4 sm:px-6"><span class="text-lg font-extrabold">{{ $c->name }}</span></th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rows as [$key, $cell])
                                <tr class="align-top odd:bg-white even:bg-slate-50/70">
                                    <th class="px-4 py-3.5 text-xs font-bold uppercase tracking-[0.12em] text-slate-500 sm:px-6">{{ $key === 'hotels' ? __('hotels.nav') : __('distance.' . $key) }}</th>
                                    <td class="px-4 py-3.5 text-slate-700 sm:px-6">{!! $cell($a, $infoA) !!}</td>
                                    <td class="px-4 py-3.5 text-slate-700 sm:px-6">{!! $cell($b, $infoB) !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- KUR + ARAMA SAATİ --}}
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @if ($rate)
                        <a href="{{ route('rates') }}" class="group flex items-center gap-4 rounded-3xl bg-emerald-50 p-5 ring-1 ring-emerald-200 transition hover:bg-emerald-100/70">
                            <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white text-xl">💱</span>
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.14em] text-emerald-800">{{ __('distance.row_currency') }}</p>
                                <p class="mt-0.5 text-lg font-extrabold text-emerald-950">{{ $rate >= 1 ? $fx(1, $infoA['currency']) . ' = ' . $fx($rate, $infoB['currency']) : $fx(1, $infoB['currency']) . ' = ' . $fx(1 / $rate, $infoA['currency']) }}</p>
                                <p class="mt-1 text-xs font-semibold text-emerald-700 group-hover:underline">{{ __('distance.all_rates') }} →</p>
                            </div>
                        </a>
                    @endif
                    <a href="{{ route('time', ['city' => $a->slug]) }}" class="group flex items-center gap-4 rounded-3xl bg-amber-50 p-5 ring-1 ring-amber-200 transition hover:bg-amber-100/70">
                        <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white text-xl">📞</span>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.14em] text-amber-800">{{ __('distance.call_title') }}</p>
                            <p class="mt-0.5 text-sm font-semibold text-amber-950">{{ $call ? __('distance.call_text', ['start' => $call[0], 'end' => $call[1], 'city' => $a->name]) : __('distance.call_none') }}</p>
                            <p class="mt-1 text-xs font-semibold text-amber-700 group-hover:underline">{{ __('time.details') }} →</p>
                        </div>
                    </a>
                </div>

                {{-- ŞEHİR DEĞİŞTİR --}}
                <div class="mt-8 rounded-3xl bg-slate-50 p-5 ring-1 ring-slate-200 sm:p-6">
                    @include('distance.partials.picker', ['cities' => $cities, 'from' => $a, 'to' => $b])
                </div>
            </div>
        </section>

        @include('embed.box', ['type' => 'distance', 'values' => ['a' => [$a->slug, $a->name], 'b' => [$b->slug, $b->name]], 'indexed' => $indexed ? [\App\Support\CityPairs::key($a->slug, $b->slug)] : []])

        <x-activity-slider :activities="$activities" :eyebrow="__('distance.eyebrow')" :title="__('distance.tours_title', ['a' => $a->name, 'b' => $b->name])" :link="$tourCity ? route('activities.city', ['city' => $tourCity->slug]) : route('activities.index')" />

        <x-blog-slider :blogs="$blogs" :title="__('distance.blogs_title', ['a' => $a->name, 'b' => $b->name])" />

        {{-- BAŞKA MESAFELER --}}
        <section class="bg-slate-50 py-12 md:py-16">
            <div class="mx-auto grid max-w-7xl gap-10 px-4 md:grid-cols-2">
                @foreach ([[$a, $moreA], [$b, $moreB]] as [$city, $more])
                    @continue($more->isEmpty())
                    <div>
                        <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('distance.more_from', ['city' => $city->name]) }}</h2>
                        <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                            @foreach ($more as $other)
                                @php [$p, $q] = strcmp($city->slug, $other->slug) <= 0 ? [$city, $other] : [$other, $city]; @endphp
                                <li>
                                    <a href="{{ route('distance.show', ['from' => $p->slug, 'to' => $q->slug]) }}" class="group flex items-center justify-between gap-2 rounded-xl bg-white px-4 py-2.5 text-sm ring-1 ring-slate-200 transition hover:ring-[#C62E2E]/40">
                                        <span class="truncate font-semibold text-slate-800 group-hover:text-[#C62E2E]">{{ $flag($other) }} {{ $other->name }}</span>
                                        <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ $num(\App\Support\CityPairs::km($city, $other)) }} {{ __('distance.km') }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            <p class="mx-auto mt-10 max-w-7xl px-4 text-xs text-slate-400">{{ __('distance.note') }}</p>
        </section>
    </div>
@endsection
