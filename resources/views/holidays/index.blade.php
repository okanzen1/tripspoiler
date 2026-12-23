@extends('layouts.app')

@section('title', __('holidays.index_meta_title', ['year' => $year]) . ' | TripSpoiler')
@section('meta_description', __('holidays.index_meta_description', ['year' => $year, 'count' => $countries->count()]))

{{--
    Tatil Takvimi giriş sayfası (/holidays): ülke arama kutusu, sitede şehri olan ülkeler üstte, sonra kıtalara göre bütün ülkeler.
    Her ülke kendi sayfasına (/holidays/{ülke}/{yıl}) bağlanır; Google bu listeden bütün ülke sayfalarını bulur.
--}}
@section('content')
    <section class="relative isolate overflow-hidden bg-slate-950 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 -z-10 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.28),transparent_65%)]"></div>
        <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 md:pb-20 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('footer.home'), 'url' => route('home')],
                ['label' => __('holidays.eyebrow')],
            ]" />
            <p class="mt-10 text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('holidays.eyebrow') }}</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl">{{ __('holidays.index_title', ['year' => $year]) }}</h1>
            <p class="mt-4 max-w-2xl text-lg text-white/75">{{ __('holidays.index_text', ['count' => $countries->count()]) }}</p>
        </div>
    </section>

    <section class="bg-slate-50 py-12 md:py-16" x-data="{ q: '', norm(s) { return (s || '').toLocaleLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '') }, match(s) { return !this.q || this.norm(s).includes(this.norm(this.q)) } }">
        <div class="mx-auto max-w-7xl px-4">
            <label class="flex max-w-xl items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200 focus-within:ring-2 focus-within:ring-[#C62E2E]/40">
                <svg class="size-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
                <input x-model="q" type="search" placeholder="{{ __('holidays.search') }}" aria-label="{{ __('holidays.search') }}" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-slate-400">
            </label>

            @if ($popular->isNotEmpty())
                <div x-show="!q" class="mt-10">
                    <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('holidays.popular') }}</h2>
                    <ul class="mt-4 flex flex-wrap gap-2">
                        @foreach ($popular as $c)
                            <li><a href="{{ route('holidays.show', ['country' => $c->slug, 'year' => in_array($year, $c->years, true) ? $year : end($c->years)]) }}" class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-sm font-semibold text-slate-800 shadow-sm ring-1 ring-slate-200 transition hover:text-[#C62E2E] hover:ring-[#C62E2E]/40"><span class="text-base leading-none">{{ $c->flag }}</span>{{ $c->name }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach (['europe', 'asia', 'north_america', 'south_america', 'africa', 'oceania', 'other'] as $key)
                @continue(empty($groups[$key]))
                <div class="mt-10" x-data="{ names: @js($groups[$key]->pluck('name')->implode('|')) }" x-show="names.split('|').some(n => match(n))">
                    <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('holidays.continent_' . $key) }}</h2>
                    <ul class="mt-4 grid grid-cols-2 gap-x-6 gap-y-1 sm:grid-cols-3 lg:grid-cols-4">
                        @foreach ($groups[$key] as $c)
                            <li x-show="match(@js($c->name))">
                                <a href="{{ route('holidays.show', ['country' => $c->slug, 'year' => in_array($year, $c->years, true) ? $year : end($c->years)]) }}" class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-[15px] text-slate-700 transition hover:bg-white hover:text-[#C62E2E]">
                                    <span class="text-base leading-none">{{ $c->flag }}</span><span class="truncate">{{ $c->name }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            <p x-show="q && !{{ \Illuminate\Support\Js::from($countries->pluck('name')) }}.some(n => match(n))" x-cloak class="mt-10 text-slate-500">{{ __('holidays.no_match') }}</p>

            <p class="mt-12 text-xs text-slate-400">{{ __('holidays.source') }}</p>
        </div>
    </section>
@endsection
