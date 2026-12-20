@extends('layouts.app')

@section('title', \App\Support\PageSeo::title('collaborate', __('collaborate-page.meta_title')))
@section('meta_description', \App\Support\PageSeo::description('collaborate', __('collaborate-page.meta_description')))

{{--
    İş birliği (/collaborate): tur/aktivite listeleme, misafir yazı, mağaza ürünü, fotoğraf/ipucu.
    Para yok (ücretsiz, iş ilanı değil). Her kart iletişim formuna konu "Partnership" seçili ve mesajın başı yazılı gider
    (/contact?topic=partner&about=tours). Yazılar lang/*/collaborate-page.php; SEO panelden (Sayfalar › İş birliği).
--}}
@php
    $ways = [
        'tours' => ['ticket', 'from-rose-400 to-red-600', 'shadow-[0_14px_30px_-14px_rgba(225,29,72,0.9)]', 'bg-rose-50'],
        'write' => ['book', 'from-sky-400 to-indigo-600', 'shadow-[0_14px_30px_-14px_rgba(79,70,229,0.9)]', 'bg-sky-50'],
        'shop' => ['bag', 'from-amber-300 to-orange-600', 'shadow-[0_14px_30px_-14px_rgba(234,88,12,0.9)]', 'bg-amber-50'],
        'creators' => ['camera', 'from-emerald-300 to-teal-600', 'shadow-[0_14px_30px_-14px_rgba(13,148,136,0.9)]', 'bg-emerald-50'],
    ];
    $texts = trans('collaborate-page.ways');
    $contactUrl = fn (string $about) => route('contact', ['topic' => 'partner', 'about' => $about]) . '#form';
    $faqs = trans('collaborate-page.faqs');
@endphp

@section('content')
    {{-- BANNER --}}
    <section class="relative isolate overflow-hidden bg-gradient-to-b from-rose-50/70 via-white to-white">
        <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
            <div class="absolute -right-32 -top-40 size-[40rem] rounded-full bg-[radial-gradient(circle,rgba(224,57,62,0.14),transparent_65%)]"></div>
            <div class="absolute -left-40 top-40 size-[36rem] rounded-full bg-[radial-gradient(circle,rgba(14,165,233,0.10),transparent_65%)]"></div>
        </div>

        <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 md:pb-20 md:pt-8">
            <x-breadcrumbs :items="[
                ['label' => __('activity-show.home'), 'url' => route('home')],
                ['label' => __('footer.collaborate'), 'url' => route('collaborate')],
            ]" />

            <div class="mt-10 grid items-center gap-12 lg:mt-14 lg:grid-cols-12">
                <div class="lg:col-span-7">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold uppercase tracking-[0.16em] text-[#C62E2E] shadow-sm ring-1 ring-rose-100">
                        <span class="size-1.5 rounded-full bg-[#E0393E]"></span>{{ __('collaborate-page.eyebrow') }}
                    </span>
                    <h1 class="mt-6 text-[44px] font-extrabold leading-[0.98] tracking-[-0.045em] text-slate-900 sm:text-6xl lg:text-[76px]">
                        {{ __('collaborate-page.title') }}
                        <span class="bg-gradient-to-r from-[#E0393E] to-orange-500 bg-clip-text text-transparent">{{ __('collaborate-page.title_sub') }}</span>
                    </h1>
                    <p class="mt-6 max-w-xl text-base leading-relaxed text-slate-600 md:text-lg">{{ __('collaborate-page.desc') }}</p>

                    <ul class="mt-6 flex flex-wrap gap-2">
                        @foreach (trans('collaborate-page.chips') as $chip)
                            <li class="inline-flex items-center gap-1.5 rounded-full bg-white px-3.5 py-1.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200">
                                <svg class="size-4 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                {{ $chip }}
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-8 flex flex-wrap gap-3">
                        <a href="{{ route('contact', ['topic' => 'partner']) }}#form" class="inline-flex items-center gap-2 rounded-full bg-slate-900 px-6 py-3.5 text-sm font-bold text-white shadow-lg transition hover:bg-[#C62E2E]">
                            {{ __('collaborate-page.cta') }}
                            <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </a>
                        <a href="#ways" class="inline-flex items-center rounded-full bg-white px-6 py-3.5 text-sm font-bold text-slate-800 ring-1 ring-slate-200 transition hover:ring-slate-400">{{ __('collaborate-page.cta_secondary') }}</a>
                    </div>
                </div>

                {{-- sağda: dört yolun küçük renkli mozaiği --}}
                <div class="hidden lg:col-span-5 lg:block" aria-hidden="true">
                    <div class="grid grid-cols-2 gap-4">
                        @foreach ($ways as $key => [$icon, $gradient, $shadow])
                            <div @class(['rounded-[28px] bg-white p-6 ring-1 ring-slate-200/80 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.45)]', 'translate-y-8' => $loop->even])>
                                <span class="grid size-12 place-items-center rounded-2xl bg-gradient-to-br {{ $gradient }} text-white {{ $shadow }}">{!! \App\Support\FeatureIcons::svg($icon, 'size-6') !!}</span>
                                <p class="mt-5 text-[15px] font-bold leading-snug text-slate-900">{{ $texts[$key][0] }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- YOLLAR --}}
    <section id="ways" class="scroll-mt-24 bg-white py-14 md:py-20">
        <div class="mx-auto max-w-7xl px-4">
            <div class="max-w-2xl">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('collaborate-page.ways_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-slate-900 md:text-[44px] md:leading-[1.05]">{{ __('collaborate-page.ways_title') }}</h2>
                <p class="mt-4 text-base leading-relaxed text-slate-600">{{ __('collaborate-page.ways_desc') }}</p>
            </div>

            <div class="mt-10 grid gap-5 sm:grid-cols-2">
                @foreach ($ways as $key => [$icon, $gradient, $shadow, $soft])
                    <a href="{{ $contactUrl($key) }}" class="group relative flex flex-col overflow-hidden rounded-[28px] bg-white p-7 ring-1 ring-slate-200 transition duration-300 hover:-translate-y-1 hover:shadow-[0_30px_60px_-30px_rgba(15,23,42,0.35)] hover:ring-slate-300 md:p-8">
                        <span class="pointer-events-none absolute -right-10 -top-10 size-40 rounded-full {{ $soft }} transition duration-500 group-hover:scale-125"></span>
                        <span class="relative grid size-14 place-items-center rounded-2xl bg-gradient-to-br {{ $gradient }} text-white {{ $shadow }}">{!! \App\Support\FeatureIcons::svg($icon, 'size-7') !!}</span>
                        <h3 class="relative mt-6 text-xl font-extrabold tracking-tight text-slate-900 md:text-2xl">{{ $texts[$key][0] }}</h3>
                        <p class="relative mt-3 flex-1 text-[15px] leading-relaxed text-slate-600">{{ $texts[$key][1] }}</p>
                        <span class="relative mt-6 inline-flex items-center gap-2 text-sm font-bold text-slate-900 transition group-hover:text-[#C62E2E]">
                            {{ $texts[$key][2] }}
                            <svg class="size-4 transition group-hover:translate-x-1 rtl:rotate-180 rtl:group-hover:-translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    </section>

    {{-- NASIL ÇALIŞIR + NE ARIYORUZ --}}
    <section class="bg-slate-50 py-14 md:py-20">
        <div class="mx-auto grid max-w-7xl gap-12 px-4 lg:grid-cols-12">
            <div class="lg:col-span-7">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('collaborate-page.how_eyebrow') }}</p>
                <h2 class="mt-3 text-3xl font-extrabold tracking-[-0.03em] text-slate-900 md:text-[44px] md:leading-[1.05]">{{ __('collaborate-page.how_title') }}</h2>
                <ol class="mt-10 space-y-4">
                    @foreach (trans('collaborate-page.steps') as [$stepTitle, $stepText])
                        <li class="flex gap-5 rounded-3xl bg-white p-6 ring-1 ring-slate-200/80">
                            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-slate-900 text-base font-extrabold text-white tabular-nums">{{ $loop->iteration }}</span>
                            <div>
                                <h3 class="text-lg font-bold text-slate-900">{{ $stepTitle }}</h3>
                                <p class="mt-1.5 text-[15px] leading-relaxed text-slate-600">{{ $stepText }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>

            <div class="space-y-5 lg:col-span-5 lg:pt-20">
                <div class="rounded-[28px] bg-white p-7 ring-1 ring-slate-200/80 shadow-[0_24px_60px_-36px_rgba(15,23,42,0.4)]">
                    <h2 class="text-lg font-extrabold text-slate-900">{{ __('collaborate-page.look_title') }}</h2>
                    <ul class="mt-5 space-y-3.5">
                        @foreach (trans('collaborate-page.look') as $item)
                            <li class="flex items-start gap-3 text-[15px] font-medium text-slate-700">
                                <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-emerald-100 text-emerald-600">
                                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                                </span>
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="rounded-[28px] bg-gradient-to-br from-sky-50 to-indigo-50 p-7 ring-1 ring-sky-100">
                    <h2 class="flex items-center gap-2.5 text-lg font-extrabold text-slate-900">
                        <span class="grid size-8 place-items-center rounded-xl bg-sky-500 text-white">{!! \App\Support\FeatureIcons::svg('info', 'size-4') !!}</span>
                        {{ __('collaborate-page.honest_title') }}
                    </h2>
                    <p class="mt-4 text-[15px] leading-relaxed text-slate-700">{{ __('collaborate-page.honest_text') }}</p>
                </div>
            </div>
        </div>
    </section>

    {{-- SSS --}}
    <section class="bg-white py-14 md:py-20">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-center text-3xl font-extrabold tracking-[-0.03em] text-slate-900 md:text-[40px]">{{ __('collaborate-page.faq_title') }}</h2>
            <div class="mt-10 divide-y divide-slate-200 rounded-[28px] ring-1 ring-slate-200">
                @foreach ($faqs as [$question, $answer])
                    <details class="group px-6 py-5 md:px-7" @if ($loop->first) open @endif>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-base font-bold text-slate-900 [&::-webkit-details-marker]:hidden">
                            {{ $question }}
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-600 transition group-open:rotate-45 group-open:bg-slate-900 group-open:text-white">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                            </span>
                        </summary>
                        <p class="mt-3 pr-10 text-[15px] leading-relaxed text-slate-600 rtl:pl-10 rtl:pr-0">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- KAPANIŞ --}}
    <section class="bg-white pb-16 md:pb-24">
        <div class="mx-auto max-w-7xl px-4">
            <div class="relative isolate overflow-hidden rounded-[36px] bg-slate-950 px-6 py-14 text-center text-white sm:px-10 md:py-20">
                <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
                    <div class="absolute -left-24 -top-24 size-[28rem] rounded-full bg-[radial-gradient(circle,rgba(224,57,62,0.35),transparent_65%)]"></div>
                    <div class="absolute -bottom-32 -right-20 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(14,165,233,0.22),transparent_65%)]"></div>
                </div>
                <h2 class="text-3xl font-extrabold tracking-[-0.03em] md:text-5xl">{{ __('collaborate-page.final_title') }}</h2>
                <p class="mx-auto mt-4 max-w-xl text-base leading-relaxed text-white/70 md:text-lg">{{ __('collaborate-page.final_text') }}</p>
                <a href="{{ route('contact', ['topic' => 'partner']) }}#form" class="mt-8 inline-flex items-center gap-2 rounded-full bg-white px-7 py-4 text-sm font-bold text-slate-900 transition hover:bg-[#FF8A8C]">
                    {{ __('collaborate-page.final_button') }}
                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>
            </div>
        </div>
    </section>

    @jsonld(\App\Support\Schema::webPage('WebPage', __('collaborate-page.meta_title'), __('collaborate-page.meta_description'), ['about' => \App\Support\Schema::organizationRef()]))
    @jsonld([
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => collect($faqs)->map(fn ($f) => [
            '@type' => 'Question',
            'name' => $f[0],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]],
        ])->all(),
    ])
@endsection
