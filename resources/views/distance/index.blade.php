@extends('layouts.app')

@section('title', __('distance.index_meta_title') . ' | TripSpoiler')
@section('meta_description', __('distance.index_meta_description', ['count' => $cities->count()]))

{{--
    Şehir karşılaştırma giriş sayfası (/distance): iki şehir seç, popüler karşılaştırmalar (büyük merkezler arası, günlük karışık).
--}}
@section('content')
    <section class="relative isolate overflow-hidden bg-slate-950 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 -z-10 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.28),transparent_65%)]"></div>
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10 opacity-[0.06] [background-image:radial-gradient(rgba(255,255,255,.9)_1px,transparent_1px)] [background-size:24px_24px]"></div>
        <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 md:pb-20 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('footer.home'), 'url' => route('home')],
                ['label' => __('distance.eyebrow')],
            ]" />
            <p class="mt-10 text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('distance.eyebrow') }}</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl">{{ __('distance.index_title') }}</h1>
            <p class="mt-4 max-w-2xl text-lg text-white/75">{{ __('distance.index_text') }}</p>
            <div class="mt-10 max-w-4xl rounded-3xl bg-white/[0.06] p-5 ring-1 ring-white/10 backdrop-blur sm:p-6">
                @include('distance.partials.picker', ['cities' => $cities, 'from' => $from, 'to' => null, 'dark' => true])
            </div>
        </div>
    </section>

    @if ($popular->isNotEmpty())
        <section class="bg-slate-50 py-12 md:py-16">
            <div class="mx-auto max-w-7xl px-4">
                <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">{{ __('distance.popular') }}</h2>
                <ul class="mt-7 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($popular as [$x, $y])
                        @php [$p, $q] = strcmp($x->slug, $y->slug) <= 0 ? [$x, $y] : [$y, $x]; $km = \App\Support\CityPairs::km($p, $q); @endphp
                        <li>
                            <a href="{{ route('distance.show', ['from' => $p->slug, 'to' => $q->slug]) }}" class="group flex items-center gap-3 rounded-2xl bg-white px-5 py-4 ring-1 ring-slate-200 transition hover:-translate-y-0.5 hover:shadow-[0_18px_40px_-24px_rgba(15,23,42,0.45)]">
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate font-bold text-slate-900 group-hover:text-[#C62E2E]">{{ $p->name }} <span class="text-slate-300">✈</span> {{ $q->name }}</span>
                                    <span class="text-sm text-slate-500">{{ number_format($km, 0, ',', '.') }} {{ __('distance.km') }}</span>
                                </span>
                                <svg class="size-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-[#C62E2E] rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                            </a>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-10 text-xs text-slate-400">{{ __('distance.note') }}</p>
            </div>
        </section>
    @endif
@endsection
