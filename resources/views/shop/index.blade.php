@extends('layouts.app')

@section('title', \App\Support\PageSeo::title('shop', __('shop-page.meta_title')))
@section('meta_description', \App\Support\PageSeo::description('shop', __('shop-page.meta_description')))

{{--
    Mağaza (/shop): satış yapmayız, seçtiğimiz satıcıların ürünlerini tanıtırız. Üstte fotoğraflı başlık (panel: Sayfalar ›
    Mağaza), altında "satış yapmıyoruz" kutusu ve 3 adım, kategori düğmeleri, ürün kartları (fiyat yok). Alt bölümler
    panelden (SSS, yorumlar). Yayında ürün yoksa bu sayfa yoktur (ShopController → anasayfa).
--}}
@php
    $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r);
    $hero = \App\Support\PageHero::texts('shop', [
        'eyebrow' => $t('eyebrow'),
        'title' => $t('title'),
        'title_highlight' => $t('title_highlight'),
        'description' => $t('desc'),
    ]);
    $banner = \App\Models\PageBanner::urls('shop', null);
    $look = \App\Support\PageHero::visual('shop', $banner['focus'] ?? null);
    $shade = [
        'soft' => 'from-slate-950/85 via-slate-950/45 to-slate-950/5',
        'medium' => 'from-slate-950/90 via-slate-950/60 to-slate-950/20',
        'strong' => 'from-slate-950/95 via-slate-950/75 to-slate-950/45',
    ][$look['overlay']];
    $bag = '<path d="M6 7h12l1 13H5z"/><path d="M9 7a3 3 0 0 1 6 0"/>';
    $trust = [
        'trust_picked' => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9Z"/>',
        'trust_shipping' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>',
        'trust_private' => '<rect x="5" y="10.5" width="14" height="9.5" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>',
    ];
    $steps = [
        'how_1' => '<path d="M6 7h12l1 13H5z"/><path d="M9 7a3 3 0 0 1 6 0"/>',
        'how_2' => '<path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z"/>',
        'how_3' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
    ];
    // Ürün listesi (ItemList): Google ve yapay zekâ sayfadaki ürünleri sırasıyla okur
    $listSchema = [
        '@context' => 'https://schema.org',
        '@type' => 'ItemList',
        'name' => strip_tags($hero['title'] . ' ' . $hero['title_highlight']),
        'itemListElement' => $products->values()->map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => route('shop.show', $p->localSlug()), 'name' => $p->name])->all(),
    ];
@endphp

@section('content')
    {{-- ÜST: fotoğraf (panelden; yoksa anasayfa hero'su), koyulaştırılmış; solda başlık ve güven rozetleri --}}
    <section class="relative isolate overflow-x-clip bg-slate-950 text-white">
        <picture class="absolute inset-0 -z-20 overflow-hidden">
            @if ($banner['mobile'] ?? null)<source media="(max-width: 767px)" srcset="{{ $banner['mobile'] }}">@endif
            <img src="{{ $banner['desktop'] }}" alt="" fetchpriority="high" class="h-full w-full scale-105 object-cover" style="object-position: {{ $look['focus'] }}% center">
        </picture>
        <div class="absolute inset-0 -z-10 bg-gradient-to-r {{ $shade }} rtl:bg-gradient-to-l"></div>
        <div class="absolute inset-x-0 bottom-0 -z-10 h-56 bg-gradient-to-t from-slate-950/85 to-transparent"></div>
        <div class="pointer-events-none absolute -left-40 top-1/3 -z-10 size-[40rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.25),transparent_65%)]" aria-hidden="true"></div>

        <div class="mx-auto max-w-7xl px-4 pt-6 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('activity-show.home'), 'url' => route('home')],
                ['label' => __('navbar.shop'), 'url' => route('shop.index')],
            ]" />

            <div class="pb-16 pt-10 md:pb-20 md:pt-14">
                <div class="min-w-0 max-w-4xl">
                    <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-1.5 text-[11px] font-bold uppercase tracking-[0.25em] text-[#FF8A8C] ring-1 ring-white/20 backdrop-blur-md">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $bag !!}</svg>{{ $hero['eyebrow'] }}
                    </p>
                    <h1 class="mt-6 text-[46px] font-extrabold leading-[0.95] tracking-[-0.045em] drop-shadow-[0_4px_24px_rgba(0,0,0,0.35)] sm:text-6xl lg:text-[76px]">
                        {{ $hero['title'] }}
                        @if (filled($hero['title_highlight']))<span class="text-[#FF6B6E]">{{ $hero['title_highlight'] }}</span>@endif
                    </h1>
                    <p class="mt-6 max-w-2xl text-lg leading-relaxed text-white/80">{{ $hero['description'] }}</p>
                    <ul class="mt-8 flex flex-wrap gap-3 text-sm font-semibold">
                        @foreach ($trust as $key => $svg)
                            <li class="inline-flex items-center gap-2 rounded-full bg-white/10 py-1.5 pe-4 ps-1.5 ring-1 ring-white/15 backdrop-blur-md">
                                <span class="grid size-7 place-items-center rounded-full bg-[#C62E2E] text-white"><svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $svg !!}</svg></span>{{ $t($key) }}
                            </li>
                        @endforeach
                        @if (\App\Http\Controllers\ShopRequestController::available())
                            <li>
                                <a href="#status" onclick="event.preventDefault(); const box = document.getElementById('status'); box.scrollIntoView({ behavior: 'smooth', block: 'start' }); setTimeout(() => box.querySelector('input')?.focus({ preventScroll: true }), 700); history.replaceState(null, '', '#status');" class="inline-flex items-center gap-2 rounded-full py-1.5 pe-4 ps-1.5 text-white/85 ring-1 ring-white/25 transition hover:bg-white/10 hover:text-white">
                                    <span class="grid size-7 place-items-center rounded-full bg-white/15"><svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></span>{{ $t('status_title') }} <span aria-hidden="true">↓</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>
            </div>
        </div>
    </section>

    <x-page-sections page="shop">
        <x-slot:main>
            <section class="relative bg-slate-50 pb-16 pt-12 md:pb-24 md:pt-16">
                <div class="mx-auto max-w-7xl px-4">

                    {{-- BİZ SATMIYORUZ: tanıtıyoruz; talep satıcıya bizim üzerimizden gider, iletişim bilgileri paylaşılmaz --}}
                    <div class="relative overflow-hidden rounded-[28px] bg-white p-6 shadow-[0_30px_80px_-45px_rgba(15,23,42,0.45)] ring-1 ring-slate-200 sm:p-8">
                        <div class="pointer-events-none absolute -right-24 -top-24 size-72 rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.12),transparent_65%)]" aria-hidden="true"></div>
                        <div class="relative grid gap-8 lg:grid-cols-12 lg:items-center">
                            <div class="lg:col-span-5">
                                <p class="inline-flex items-center gap-2 rounded-full bg-[#FFF4F4] px-3 py-1 text-[11px] font-bold uppercase tracking-[0.18em] text-[#C62E2E] ring-1 ring-[#C62E2E]/15">
                                    <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                                    {{ $t('notice_eyebrow') }}
                                </p>
                                <h2 class="mt-3 text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-[28px]">{{ $t('notice_title') }}</h2>
                                <p class="mt-3 text-[15px] leading-relaxed text-slate-600">{{ $t('notice_text') }}</p>
                            </div>
                            <ol class="grid gap-3 sm:grid-cols-3 lg:col-span-7">
                                @foreach ($steps as $key => $svg)
                                    <li class="relative rounded-2xl bg-slate-50 p-5 ring-1 ring-slate-200/80">
                                        <span class="absolute right-4 top-4 text-xs font-extrabold text-slate-300 rtl:left-4 rtl:right-auto">0{{ $loop->iteration }}</span>
                                        <span class="grid size-10 place-items-center rounded-xl bg-slate-900 text-white"><svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $svg !!}</svg></span>
                                        <p class="mt-4 font-extrabold text-slate-900">{{ $t($key . '_title') }}</p>
                                        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $t($key . '_text') }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        </div>
                    </div>

                    {{-- KATEGORİLER: sadece içinde ürün olanlar; adres ?category=slug (paylaşılabilir) --}}
                    <div class="mt-12 flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">{{ $category?->name ?? $t('all_title') }}</h2>
                            <p class="mt-1 text-sm text-slate-500">{{ trans_choice('shop-page.count', $products->count(), ['count' => $products->count()]) }}</p>
                        </div>
                        @if ($categories->isNotEmpty())
                            <nav class="flex flex-wrap gap-2" aria-label="{{ $t('categories') }}">
                                <a href="{{ route('shop.index') }}" @class(['rounded-full px-4 py-2 text-sm font-semibold ring-1 transition', 'bg-[#C62E2E] text-white ring-[#C62E2E]' => !$category, 'bg-white text-slate-700 ring-slate-200 hover:ring-[#C62E2E]/50 hover:text-[#C62E2E]' => (bool) $category])>
                                    {{ $t('all') }} <span class="ms-1 opacity-60">{{ $total }}</span>
                                </a>
                                @foreach ($categories as $cat)
                                    <a href="{{ route('shop.index', ['category' => $cat->slug]) }}" @class(['rounded-full px-4 py-2 text-sm font-semibold ring-1 transition', 'bg-[#C62E2E] text-white ring-[#C62E2E]' => $category?->is($cat), 'bg-white text-slate-700 ring-slate-200 hover:ring-[#C62E2E]/50 hover:text-[#C62E2E]' => !$category?->is($cat)])>
                                        {{ $cat->name }} <span class="ms-1 opacity-60">{{ $counts[$cat->id] ?? 0 }}</span>
                                    </a>
                                @endforeach
                            </nav>
                        @endif
                    </div>

                    {{-- ÜRÜNLER: resim, kategori, ad, satıcı; fiyat yok --}}
                    <ul class="mt-8 grid grid-cols-2 gap-4 sm:gap-6 lg:grid-cols-3 xl:grid-cols-4">
                        @foreach ($products as $product)
                            @include('shop.partials.card', ['product' => $product])
                        @endforeach
                    </ul>

                    {{-- TALEBİNİ SORGULA: numara + e-posta (ShopRequestController@status); sadece durum ve tarih görünür --}}
                    @if (\App\Http\Controllers\ShopRequestController::available())
                        @include('shop.partials.status')
                    @endif
                </div>
            </section>
        </x-slot:main>
    </x-page-sections>
@endsection

@push('scripts')
    @jsonld($listSchema)
@endpush
