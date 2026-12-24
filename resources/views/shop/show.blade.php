@extends('layouts.app')

@section('title', $metaTitle)
@section('meta_description', Str::limit(strip_tags($metaDescription), 155))
@if ($product->images->first()?->url())
    @section('og_image', $product->images->first()->url())
@endif

{{--
    Mağaza ürünü: galeri, açıklama ve bilgi kutuları; sağda talep kutusu. Satış yapmayız: fiyat yok, "Satıcı biz değiliz"
    notu formun hemen üstünde. Misafirin iletişim bilgisi satıcıyla paylaşılmaz (aracı adres). Altta ürünün SSS'i ve yorumları.
--}}
@push('styles')
    <link rel="preload" as="style" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0.36/dist/fancybox/fancybox.css" onload="this.onload=null;this.rel='stylesheet'" />
    <style>@media (max-width: 1023px) { body { padding-bottom: 5.5rem; } }</style>
@endpush

@php
    $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r);
    $name = $product->name;
    $seller = $product->seller;
    $images = $product->images;
    $imageUrls = $images->map(fn ($image) => $image->url())->filter()->values()->all();
    $plainDescription = trim(strip_tags((string) $product->description));
    $highlights = $product->lines('highlights');
    $features = $product->lines('features');
    $sizing = trim((string) $product->sizing);
    $shipping = trim((string) $product->shipping);
    $category = $product->category?->active ? $product->category : null;


    // Yapısal veri: fiyat ve stok satıcıda olduğu için Offer verilmez (uydurma fiyat yanıltıcı sayılır). Product yalnızca
    // onaylı yorum varsa verilir (Google, Product için offers / review / aggregateRating'den birini ister).
    $pageUrl = \App\Support\Schema::canonical();
    $ratingStats = $product->reviews()->reorder()->selectRaw('COUNT(*) as total, AVG(rating) as average')->first();
    $productSchema = $ratingStats && $ratingStats->total > 0 ? array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        '@id' => $pageUrl . '#product',
        'name' => $name,
        'description' => Str::limit($plainDescription, 300) ?: null,
        'image' => $imageUrls ?: null,
        'url' => $pageUrl,
        'brand' => $seller ? ['@type' => 'Brand', 'name' => $seller->name] : null,
        'category' => $category?->name,
        'aggregateRating' => [
            '@type' => 'AggregateRating',
            'ratingValue' => round((float) $ratingStats->average, 1),
            'reviewCount' => (int) $ratingStats->total,
            'bestRating' => 5,
            'worstRating' => 1,
        ],
    ], fn ($value) => $value !== null) : null;
@endphp

@section('content')
    {{-- ÜST: sayfa yolu, etiketler, başlık, satıcı --}}
    <section class="border-b border-slate-100 bg-gradient-to-b from-slate-50 to-white">
        <div class="mx-auto max-w-7xl px-4 pb-8 pt-6 md:pb-10 md:pt-8">
            <x-breadcrumbs :items="array_values(array_filter([
                ['label' => __('activity-show.home'), 'url' => route('home')],
                ['label' => __('navbar.shop'), 'url' => route('shop.index')],
                $category ? ['label' => $category->name, 'url' => route('shop.index', ['category' => $category->slug])] : null,
                ['label' => $name, 'url' => url()->current()],
            ]))" />

            <div class="mt-6 flex flex-wrap items-center gap-2">
                @if ($category)
                    <a href="{{ route('shop.index', ['category' => $category->slug]) }}" class="rounded-lg bg-slate-900 px-2.5 py-1 text-xs font-bold uppercase tracking-wide text-white transition hover:bg-slate-700">{{ $category->name }}</a>
                @endif
                @if ($shipping !== '')
                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/></svg>
                        {{ $t('ships') }}
                    </span>
                @endif
            </div>

            <h1 class="mt-4 text-3xl font-extrabold leading-[1.1] text-balance tracking-[-0.025em] text-slate-900 sm:text-4xl lg:text-[46px]">{{ $name }}</h1>

            <div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm text-slate-600">
                @if ($seller)
                    <span class="inline-flex items-center gap-2">
                        <span class="grid size-7 place-items-center rounded-full bg-[#FFF4F4] text-xs font-extrabold text-[#C62E2E] ring-1 ring-[#C62E2E]/15">{{ mb_strtoupper(mb_substr($seller->name, 0, 1)) }}</span>
                        {!! $t('sold_by_html', ['seller' => '<strong class="font-bold text-slate-900">' . e($seller->name) . '</strong>']) !!}
                    </span>
                @endif
                @if ($images->count() > 1)
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="size-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2.5"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-9 8"/></svg>
                        {{ __('activity-show.photos', ['count' => $images->count()]) }}
                    </span>
                @endif
            </div>
        </div>
    </section>

    <section class="bg-white pb-14 pt-6 md:pb-20 md:pt-8">
        <div class="mx-auto max-w-7xl px-4">

            <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">

                {{-- SOL: galeri (büyük resim + küçükler) ve ürünün bilgileri --}}
                <div class="min-w-0 lg:col-span-7">
                    @if ($images->isNotEmpty())
                        {{-- telefon: kaydırmalı, sayaçlı --}}
                        <div class="-mx-4 md:hidden" x-data="{ i: 1, n: {{ $images->count() }} }">
                            <div class="relative">
                                <div @scroll.throttle.80ms="i = Math.round($el.scrollLeft / $el.clientWidth) + 1" class="flex snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                                    @foreach ($images as $image)
                                        <a href="{{ $image->url() }}" data-fancybox="shop-gallery" class="relative block aspect-[4/5] w-full shrink-0 snap-center overflow-hidden bg-slate-100">
                                            <x-cover-fit :src="$image->url()" :alt="$name" :fetchpriority="$loop->first ? 'high' : null" :loading="$loop->first ? null : 'lazy'" decoding="async" class="h-full w-full" />
                                        </a>
                                    @endforeach
                                </div>
                                @if ($images->count() > 1)
                                    <span class="pointer-events-none absolute bottom-3 right-4 rounded-full bg-slate-950/70 px-2.5 py-1 text-xs font-semibold text-white backdrop-blur" x-text="i + ' / ' + n">1 / {{ $images->count() }}</span>
                                @endif
                            </div>
                        </div>

                        {{-- masaüstü: büyük resim, altında küçükler (tıklayınca büyük resim değişir; büyük resme tıklayınca galeri açılır) --}}
                        <div class="hidden md:block" x-data="{ active: 0 }">
                            <div class="relative overflow-hidden rounded-[28px] bg-slate-100">
                                @foreach ($images as $image)
                                    <a href="{{ $image->url() }}" data-fancybox="shop-gallery-desktop" x-show="active === {{ $loop->index }}" @if (!$loop->first) x-cloak @endif
                                        class="group block aspect-[4/5] max-h-[760px] w-full overflow-hidden">
                                        <x-cover-fit :src="$image->url()" :alt="$name" :fetchpriority="$loop->first ? 'high' : null" :loading="$loop->first ? null : 'lazy'" decoding="async"
                                            class="h-full w-full transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-[1.03]" />
                                    </a>
                                @endforeach
                                @if ($images->count() > 1)
                                    <span class="pointer-events-none absolute bottom-4 right-4 rounded-full bg-slate-950/70 px-3 py-1 text-xs font-semibold text-white backdrop-blur rtl:left-4 rtl:right-auto" x-text="(active + 1) + ' / {{ $images->count() }}'">1 / {{ $images->count() }}</span>
                                @endif
                            </div>
                            @if ($images->count() > 1)
                                <div class="mt-3 grid grid-cols-5 gap-3">
                                    @foreach ($images as $image)
                                        <button type="button" @click="active = {{ $loop->index }}" :class="active === {{ $loop->index }} ? 'ring-2 ring-[#C62E2E] ring-offset-2' : 'opacity-70 hover:opacity-100'"
                                            class="aspect-square overflow-hidden rounded-2xl bg-slate-100 transition" aria-label="{{ __('activity-show.photos', ['count' => $loop->iteration]) }}">
                                            <img src="{{ $image->url('sm') }}" alt="{{ $name }}" loading="lazy" class="h-full w-full object-cover">
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    <div class="mt-10">
                    @if ($plainDescription !== '')
                        <div x-data="{ open: false, long: false }" x-init="$nextTick(() => long = $refs.body.scrollHeight > 560)">
                            <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $t('about') }}</h2>
                            <div class="relative mt-5">
                                <div x-ref="body" class="rich-text overflow-hidden transition-[max-height] duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                                    :style="long && !open ? 'max-height: 520px' : (long ? 'max-height: ' + $refs.body.scrollHeight + 'px' : '')">
                                    {!! \App\Support\RichTables::wrap(\App\Support\BulletParagraphs::toList((string) $product->description)) !!}
                                </div>
                                <div x-show="long && !open" class="pointer-events-none absolute inset-x-0 bottom-0 h-32 bg-gradient-to-t from-white to-transparent"></div>
                            </div>
                            <button type="button" x-show="long" x-cloak @click="open = !open; if (!open) $el.closest('[x-data]').scrollIntoView({ behavior: 'smooth' })"
                                class="mt-4 inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">
                                <span x-text="open ? @js(__('activity-show.read_less')) : @js(__('activity-show.read_more'))"></span>
                                <svg class="size-4 transition" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9l6 6 6-6"/></svg>
                            </button>
                        </div>
                    @endif

                    @if ($highlights)
                        <div class="mt-10 rounded-3xl bg-gradient-to-br from-[#FFF4F4] to-white p-6 ring-1 ring-[#C62E2E]/10 sm:p-7">
                            <h2 class="text-xl font-extrabold tracking-tight text-slate-900">{{ $t('highlights') }}</h2>
                            <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                                @foreach ($highlights as $item)
                                    <li class="flex items-start gap-3 text-[15px] leading-relaxed text-slate-700">
                                        <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-[#C62E2E] text-white">{!! \App\Support\FeatureIcons::svg('star', 'size-3.5') !!}</span>
                                        {{ $item }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($features)
                        <div class="mt-6 rounded-3xl bg-white p-6 ring-1 ring-slate-200 sm:p-7">
                            <h2 class="text-lg font-extrabold tracking-tight text-slate-900">{{ $t('features') }}</h2>
                            <ul class="mt-4 grid gap-x-6 gap-y-3 sm:grid-cols-2">
                                @foreach ($features as $item)
                                    <li class="flex items-start gap-3 text-[15px] leading-relaxed text-slate-700">
                                        <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-emerald-500 text-white"><svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                                        {{ $item }}
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($sizing !== '' || $shipping !== '')
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            @if ($sizing !== '')
                                <div @class(['flex gap-4 rounded-3xl bg-slate-900 p-6 text-white', 'sm:col-span-2' => $shipping === ''])>
                                    <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white/10 text-[#FF8A8C] ring-1 ring-white/15">
                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 15.5 15.5 3 21 8.5 8.5 21z"/><path d="m7 12 2 2M10 9l2 2M13 6l2 2"/></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <h2 class="font-extrabold">{{ $t('sizing') }}</h2>
                                        <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-white/80">{{ $sizing }}</p>
                                    </div>
                                </div>
                            @endif
                            @if ($shipping !== '')
                                <div @class(['flex gap-4 rounded-3xl bg-emerald-50 p-6 ring-1 ring-emerald-100', 'sm:col-span-2' => $sizing === ''])>
                                    <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-500 text-white">
                                        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <h2 class="font-extrabold text-slate-900">{{ $t('shipping') }}</h2>
                                        <p class="mt-1.5 whitespace-pre-line text-sm leading-relaxed text-slate-700">{{ $shipping }}</p>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- SATICI HAKKINDA (adı ve kısa tanıtımı; iletişim bilgisi yok) --}}
                    @if ($seller && filled($seller->about))
                        <div class="mt-10 flex gap-4 rounded-3xl bg-slate-50 p-6 ring-1 ring-slate-200/70">
                            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-white text-lg font-extrabold text-[#C62E2E] ring-1 ring-slate-200">{{ mb_strtoupper(mb_substr($seller->name, 0, 1)) }}</span>
                            <div class="min-w-0">
                                <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-400">{{ $t('about_seller') }}</p>
                                <h2 class="mt-0.5 font-extrabold text-slate-900">{{ $seller->name }}</h2>
                                <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $seller->about }}</p>
                            </div>
                        </div>
                    @endif
                    </div>
                </div>

                {{-- SAĞ: talep kutusu (masaüstünde yapışkan) --}}
                <aside class="lg:col-span-5" id="request">
                    <div class="space-y-4 lg:sticky lg:top-6">
                        @include('shop.partials.request', ['product' => $product])
                    </div>
                </aside>
            </div>

            {{-- BAŞKA ÜRÜNLER --}}
            @if ($related->isNotEmpty())
                <div class="mt-16">
                    <div class="flex flex-wrap items-end justify-between gap-3">
                        <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">{{ $t('related_title') }}</h2>
                        <a href="{{ route('shop.index') }}" class="text-sm font-bold text-[#C62E2E] hover:underline">{{ $t('see_all') }} →</a>
                    </div>
                    <ul class="mt-6 grid grid-cols-2 gap-4 sm:gap-6 lg:grid-cols-4">
                        @foreach ($related as $other)
                            @include('shop.partials.card', ['product' => $other])
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </section>

    {{-- ÜRÜNÜN SORULARI ve YORUMLARI --}}
    <x-faq source="shop" :source-id="$product->id" bg-color="bg-slate-50" />
    <x-reviews source="shop" :source-id="$product->id" :color="'bg-white'" />

    {{-- TELEFON: alttaki sabit çubuk → talep kutusuna kaydırır --}}
    <div data-bottom-bar class="fixed inset-x-0 bottom-0 z-40 border-t border-slate-200 bg-white/95 px-4 py-3 shadow-[0_-10px_30px_-12px_rgba(15,23,42,0.25)] backdrop-blur lg:hidden">
        <div class="mx-auto flex max-w-xl items-center gap-3">
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-bold text-slate-900">{{ $name }}</p>
                <p class="truncate text-xs text-slate-500">{{ __('shop-page.by', ['seller' => $seller?->name]) }}</p>
            </div>
            <a href="#request" onclick="event.preventDefault(); document.getElementById('request').scrollIntoView({ behavior: 'smooth', block: 'start' });"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-xl bg-[#C62E2E] px-4 py-3 text-sm font-bold text-white transition active:scale-[0.98]">
                {{ $t('send_request') }}
            </a>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0.36/dist/fancybox/fancybox.umd.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            if (!window.Fancybox) return;
            const options = { dragToClose: true, Thumbs: { type: 'classic' }, Toolbar: { display: { left: ['infobar'], right: ['close'] } } };
            Fancybox.bind('[data-fancybox="shop-gallery"]', options);
            Fancybox.bind('[data-fancybox="shop-gallery-desktop"]', options);
        });
    </script>
    @if ($productSchema)
        @jsonld($productSchema)
    @endif
@endpush
