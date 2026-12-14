{{--
    Ürün sayfasının sağındaki talep kutusu. Önce "Satıcı biz değiliz" notu (formun hemen üstünde, gözden kaçmasın),
    sonra talep formu (shop.partials.request-form; 3. adımda bağlanır). Fiyat yok.
--}}
@php $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r); @endphp

<div class="overflow-hidden rounded-3xl bg-white shadow-[0_24px_60px_-30px_rgba(15,23,42,0.35)] ring-1 ring-slate-200">
    <div class="p-6">
        <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-[#C62E2E]">{{ $t('request_eyebrow') }}</p>
        <p class="mt-2 line-clamp-2 text-lg font-extrabold leading-snug text-slate-900">{{ $product->name }}</p>

        @if ($product->seller)
            <div class="mt-4 flex items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 ring-1 ring-slate-200/70">
                <span class="text-xs font-medium text-slate-500">{{ $t('sold_by') }}</span>
                <span class="ms-auto truncate text-sm font-bold text-slate-900">{{ $product->seller->name }}</span>
            </div>
        @endif

        {{-- SATICI BİZ DEĞİLİZ --}}
        <div class="mt-4 flex gap-3 rounded-2xl bg-amber-50 p-4 text-sm leading-relaxed text-amber-950 ring-1 ring-amber-200">
            <svg class="mt-0.5 size-5 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
            <p><strong class="font-extrabold">{{ $t('not_seller_title') }}</strong> {{ $t('not_seller_text', ['seller' => $product->seller?->name]) }}</p>
        </div>

        @includeIf('shop.partials.request-form', ['product' => $product])
    </div>

    <ul class="space-y-3 border-t border-slate-100 bg-slate-50/60 px-6 py-5 text-sm text-slate-700">
        @foreach (['point_free', 'point_private', 'point_reply'] as $point)
            <li class="flex items-center gap-3">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-500 text-white">
                    <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                </span>
                {{ $t($point) }}
            </li>
        @endforeach
    </ul>
</div>

{{-- nasıl çalışır --}}
<div class="rounded-3xl bg-slate-900 p-6 text-white">
    <p class="font-bold">{{ $t('how_title') }}</p>
    <ol class="mt-4 space-y-3">
        @foreach (['how_1', 'how_2', 'how_3'] as $step)
            <li class="flex items-start gap-3 text-sm text-white/80">
                <span class="grid size-6 shrink-0 place-items-center rounded-full bg-white/10 text-xs font-bold text-white ring-1 ring-white/20">{{ $loop->iteration }}</span>
                <span class="pt-0.5"><strong class="font-semibold text-white">{{ $t($step . '_title') }}.</strong> {{ $t($step . '_text') }}</span>
            </li>
        @endforeach
    </ol>
</div>
