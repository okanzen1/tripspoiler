@extends('layouts.app')

@section('title', ($query !== '' ? __('search-modal.results_for', ['q' => $query]) . ' | ' : '') . __('search-modal.results_title') . ' | TripSpoiler')
@section('meta_description', __('search-modal.placeholder_input'))
@section('robots', 'noindex, follow')

{{--
    Arama sonuç sayfası (SearchController::results): arama kutusunda Enter ya da "Tüm sonuçlar".
    Üstte arama kutusu (yeniden aramak için), türe göre sekmeler (sayılarıyla), yazım düzeltmesi notu, kartlar.
    Google'a kapalı: noindex + robots.txt (/*/search).
--}}
@php
    $labels = \App\Support\TravelSearch::groups() + [
        'activity' => __('search-modal.group_activities'),
        'attraction' => __('search-modal.group_places'),
        'blog' => __('search-modal.group_guides'),
        'city' => __('search-modal.group_cities'),
    ];
    $icons = [
        'hotel' => '<path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/>',
        'city' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 10h.01M15 10h.01M9 14h.01M15 14h.01"/>',
        'attraction' => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'activity' => '<path d="M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1.5a2.5 2.5 0 0 0 0 5V16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-1.5a2.5 2.5 0 0 0 0-5z"/>',
        'blog' => '<path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"/><path d="M8 7h6M8 11h4"/>',
    ];
    $tab = fn (?string $t) => route('search.results', array_filter(['q' => $query, 'type' => $t]));
@endphp

@section('content')
    <section class="bg-slate-950 text-white">
        <div class="mx-auto max-w-5xl px-4 pb-10 pt-8 md:pb-14 md:pt-12">
            <h1 class="text-2xl font-extrabold tracking-tight md:text-4xl">
                {{ $query !== '' ? __('search-modal.results_for', ['q' => $query]) : __('search-modal.results_title') }}
            </h1>
            @if ($query !== '' && $total)
                <p class="mt-2 text-sm text-white/60">{{ __('search-modal.count', ['count' => $total]) }}</p>
            @endif

            <form action="{{ route('search.results') }}" method="get" role="search" class="mt-6 flex items-center gap-2 rounded-2xl bg-white p-1.5 shadow-xl">
                <label for="search-page-q" class="sr-only">{{ __('search-modal.placeholder_input') }}</label>
                <svg class="ml-3 size-5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input id="search-page-q" type="search" name="q" value="{{ $query }}" maxlength="120" autocomplete="off" enterkeyhint="search"
                    placeholder="{{ __('search-modal.placeholder_input') }}"
                    class="h-12 min-w-0 flex-1 bg-transparent text-base text-slate-900 outline-none placeholder:text-slate-400">
                <button type="submit" class="h-11 shrink-0 rounded-xl bg-[#C62E2E] px-5 text-sm font-semibold text-white transition hover:bg-[#a92626]">
                    {{ __('search-modal.search_again') }}
                </button>
            </form>
        </div>
    </section>

    <section class="bg-slate-50 py-8 md:py-12">
        <div class="mx-auto max-w-5xl px-4">
            @if ($query !== '' && $total)
                {{-- yazım düzeltmesi / kısmi eşleşme notu --}}
                @if ($corrected && \App\Support\SearchEngine::flat($corrected) !== \App\Support\SearchEngine::flat($query))
                    <p class="mb-4 text-sm text-slate-600">{!! str_replace(':q', '<strong class="text-slate-900">' . e($corrected) . '</strong>', e(__('search-modal.showing_for'))) !!}</p>
                @endif
                @if ($partial)
                    <p class="mb-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900 ring-1 ring-amber-200">{{ __('search-modal.partial') }}</p>
                @endif

                {{-- SEKMELER --}}
                <nav class="-mx-4 mb-6 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none]" aria-label="{{ __('search-modal.results_title') }}">
                    <a href="{{ $tab(null) }}" @if (!$type) aria-current="page" @endif
                        @class(['shrink-0 rounded-full px-4 py-2 text-sm font-semibold ring-1 transition',
                                'bg-slate-900 text-white ring-slate-900' => !$type, 'bg-white text-slate-700 ring-slate-200 hover:ring-slate-400' => $type])>
                        {{ __('search-modal.tab_all') }} <span class="opacity-60">{{ $total }}</span>
                    </a>
                    @foreach ($counts as $t => $count)
                        @if ($count)
                            <a href="{{ $tab($t) }}" @if ($type === $t) aria-current="page" @endif
                                @class(['shrink-0 rounded-full px-4 py-2 text-sm font-semibold ring-1 transition',
                                        'bg-slate-900 text-white ring-slate-900' => $type === $t, 'bg-white text-slate-700 ring-slate-200 hover:ring-slate-400' => $type !== $t])>
                                {{ $labels[$t] }} <span class="opacity-60">{{ $count }}</span>
                            </a>
                        @endif
                    @endforeach
                </nav>

                {{-- SONUÇLAR --}}
                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach ($items as $item)
                        <li>
                            <a href="{{ $item['url'] }}" class="group flex h-full items-center gap-4 rounded-2xl bg-white p-3 ring-1 ring-slate-200/80 transition hover:shadow-lg hover:ring-slate-300">
                                <span class="relative grid size-20 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 text-slate-900">
                                    @if ($item['image'])
                                        <img src="{{ $item['image'] }}" alt="" loading="lazy" decoding="async" class="absolute inset-0 h-full w-full object-cover">
                                    @else
                                        <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$item['type']] !!}</svg>
                                    @endif
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-[#C62E2E]">{{ $labels[$item['type']] }}</span>
                                    <span class="mt-0.5 block font-semibold leading-snug text-slate-900 line-clamp-2 group-hover:underline">{{ $item['name'] }}</span>
                                    @if ($item['subtitle'])
                                        <span class="mt-0.5 block truncate text-sm text-slate-500">{{ $item['subtitle'] }}</span>
                                    @endif
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @elseif ($query !== '')
                <div class="rounded-3xl bg-white px-6 py-14 text-center ring-1 ring-slate-200">
                    <p class="text-lg font-bold text-slate-900">{{ __('search-modal.empty_title', ['q' => $query]) }}</p>
                    <p class="mt-2 text-sm text-slate-500">{{ __('search-modal.empty_hint') }}</p>
                    <div class="mt-6 flex flex-wrap justify-center gap-3">
                        <a href="{{ route('activities.index') }}" class="rounded-full bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#C62E2E]">{{ __('search-modal.group_activities') }}</a>
                        @if (\App\Support\TravelLinks::available('hotel'))
                            <a href="{{ route('hotels.index') }}" class="rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-slate-900 ring-1 ring-slate-200 hover:ring-slate-400">{{ __('hotels.nav') }}</a>
                        @endif
                        <a href="{{ route('blog.index') }}" class="rounded-full bg-white px-5 py-2.5 text-sm font-semibold text-slate-900 ring-1 ring-slate-200 hover:ring-slate-400">{{ __('search-modal.group_guides') }}</a>
                    </div>
                </div>
            @endif
        </div>
    </section>
@endsection
