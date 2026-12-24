@extends('layouts.app')

@section('title', \App\Support\PageSeo::title('cities_index', __('cities-index.meta_title', ['count' => $total])))
@section('meta_description', \App\Support\PageSeo::description('cities_index', __('cities-index.meta_description', ['count' => $total, 'countries' => $countries])))

{{--
    Şehirler sayfası (/cities, App\Support\CityDirectory): sayfasında bir şey olan bütün şehirler kıta › ülke › şehir.
    Her şehir rehberine bağlanır; altında kısa sayılar (yer / yapılacak / yazı) ve varsa şehrin "yapılacaklar"
    (/activities/city/…) ve yazı listesi (/blog/city/…) bağlantıları. Hafif: metin bağlantıları + bayrak; resim yalnızca
    öne çıkan birkaç şehirde (şehrin kendi banner'ı, lazy). Arama kutusu yalnızca süzer (bağlantılar HTML'de).
--}}
@php
    $all = collect($groups)->flatten(1)->flatMap(fn ($country) => $country->cities);
    $stats = fn ($row) => collect([
        $row->places ? trans_choice('cities-index.places', $row->places, ['count' => $row->places]) : null,
        $row->things ? trans_choice('cities-index.things', $row->things, ['count' => $row->things]) : null,
        $row->guides ? trans_choice('cities-index.guides', $row->guides, ['count' => $row->guides]) : null,
    ])->filter()->implode(' · ');
    $search = fn ($row, $country) => \App\Support\Search::norm($row->city->name . ' ' . $country->name);
    $allNames = collect($groups)->flatten(1)->flatMap(fn ($country) => $country->cities->map(fn ($row) => $search($row, $country)))->implode('|');
@endphp

@section('content')
    <section class="relative isolate overflow-hidden bg-slate-950 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 -z-10 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.28),transparent_65%)]"></div>
        <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 md:pb-20 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('footer.home'), 'url' => route('home')],
                ['label' => __('cities-page.cities')],
            ]" />
            <p class="mt-10 text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('cities-index.eyebrow') }}</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl">{{ __('cities-index.title') }}</h1>
            <p class="mt-4 max-w-2xl text-lg text-white/75">{{ __('cities-index.text', ['count' => $total, 'countries' => $countries]) }}</p>
        </div>
    </section>

    <section class="bg-slate-50 py-12 md:py-16" x-data="{ q: '', all: @js($allNames), norm(s) { return (s || '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i') }, match(s) { return !this.q || s.includes(this.norm(this.q)) } }">
        <div class="mx-auto max-w-7xl px-4">
            <label class="flex max-w-xl items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200 focus-within:ring-2 focus-within:ring-[#C62E2E]/40">
                <svg class="size-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7" /><path d="M20 20l-3.5-3.5" /></svg>
                <input x-model="q" type="search" placeholder="{{ __('cities-index.search') }}" aria-label="{{ __('cities-index.search') }}" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none placeholder:text-slate-400">
            </label>

            {{-- öne çıkanlar: şehrin kendi banner'ı olan en dolu şehirler --}}
            @if ($featured->isNotEmpty())
                <div x-show="!q" class="mt-10">
                    <h2 class="text-xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('cities-index.featured') }}</h2>
                    <ul class="mt-4 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3">
                        @foreach ($featured as $row)
                            <li>
                                <a href="{{ route('cities.show', ['slug' => $row->city->slug]) }}" class="group relative isolate flex aspect-[16/10] flex-col justify-end overflow-hidden rounded-3xl bg-slate-900 p-4 text-white sm:p-5">
                                    <img src="{{ $row->image }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 -z-20 h-full w-full object-cover transition duration-500 group-hover:scale-105">
                                    <span class="absolute inset-0 -z-10 bg-gradient-to-t from-slate-950/85 via-slate-950/30 to-transparent" aria-hidden="true"></span>
                                    <span class="text-lg font-extrabold sm:text-2xl">{{ $row->city->name }}</span>
                                    <span class="mt-0.5 truncate text-xs text-white/75 sm:text-sm">{{ $stats($row) }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach ($groups as $continent => $countryList)
                <div class="mt-12" x-data="{ names: @js($countryList->flatMap(fn ($country) => $country->cities->map(fn ($row) => $search($row, $country)))->implode('|')) }" x-show="names.split('|').some(n => match(n))">
                    <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900">{{ __('holidays.continent_' . $continent) }}</h2>
                    @foreach ($countryList as $country)
                        <div class="mt-6" x-data="{ names: @js($country->cities->map(fn ($row) => $search($row, $country))->implode('|')) }" x-show="names.split('|').some(n => match(n))">
                            <h3 class="flex items-center gap-2 text-sm font-bold uppercase tracking-[0.14em] text-slate-500">
                                <span class="text-base leading-none" aria-hidden="true">{{ $country->flag }}</span>{{ $country->name }}
                                <span class="font-semibold text-slate-400">· {{ $country->cities->count() }}</span>
                            </h3>
                            <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($country->cities as $row)
                                    <li x-show="match(@js($search($row, $country)))" class="rounded-2xl bg-white px-4 py-3 ring-1 ring-slate-200">
                                        <a href="{{ route('cities.show', ['slug' => $row->city->slug]) }}" class="text-[15px] font-bold text-slate-900 transition hover:text-[#C62E2E]">{{ $row->city->name }}</a>
                                        @if ($line = $stats($row))
                                            <p class="mt-0.5 text-xs text-slate-500">{{ $line }}</p>
                                        @endif
                                        @if ($row->things || $row->guides)
                                            <p class="mt-1.5 flex flex-wrap gap-x-4 gap-y-1 text-xs font-semibold">
                                                @if ($row->things)
                                                    <a href="{{ \App\Support\InternalLinks::activitiesUrl($row->city) }}" class="text-[#C62E2E] hover:underline">{{ __('cities-index.things_link') }}</a>
                                                @endif
                                                @if ($row->guides)
                                                    <a href="{{ route('blog.city', ['city' => $row->city->slug]) }}" class="text-[#C62E2E] hover:underline">{{ __('cities-index.guides_link') }}</a>
                                                @endif
                                            </p>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endforeach
            <p x-show="q && !all.split('|').some(n => match(n))" x-cloak class="mt-10 text-slate-500">{{ __('cities-index.no_match') }}</p>
        </div>
    </section>

    {{-- yapısal veri: şehir listesi (CollectionPage + ItemList, sayfadaki sırayla) --}}
    @jsonld(\App\Support\Schema::webPage('CollectionPage', __('cities-index.title'), __('cities-index.text', ['count' => $total, 'countries' => $countries]), [
        'mainEntity' => \App\Support\Schema::itemList($all->map(fn ($row) => [$row->city->name, route('cities.show', ['slug' => $row->city->slug])])),
    ]))
@endsection
