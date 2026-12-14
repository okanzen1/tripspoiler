{{-- Mağaza ürün kartı: resim, (öne çıkan / kategori), ad, satıcı. Fiyat yok: satış yapmayız. --}}
<li class="h-full">
    <a href="{{ route('shop.show', $product->localSlug()) }}" class="group flex h-full flex-col overflow-hidden rounded-3xl bg-white ring-1 ring-slate-200 transition duration-300 hover:-translate-y-1 hover:shadow-[0_24px_50px_-28px_rgba(15,23,42,0.45)] hover:ring-slate-300">
        <span class="relative block aspect-[4/5] overflow-hidden bg-slate-100">
            @if ($url = $product->cover?->url('sm'))
                <img src="{{ $url }}" alt="{{ $product->name }}" loading="lazy" decoding="async" class="h-full w-full object-cover transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-[1.05]">
            @endif
            <span class="absolute inset-x-3 top-3 flex flex-wrap items-center gap-1.5">
                @if ($product->is_featured)
                    <span class="inline-flex items-center gap-1 rounded-full bg-amber-400 px-2.5 py-1 text-[11px] font-extrabold text-slate-950 shadow">
                        <svg class="size-3" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9Z"/></svg>{{ __('shop-page.featured') }}
                    </span>
                @endif
                @if ($product->category && $product->category->active)
                    <span class="rounded-full bg-white/90 px-2.5 py-1 text-[11px] font-bold text-slate-800 shadow-sm backdrop-blur">{{ $product->category->name }}</span>
                @endif
            </span>
        </span>
        <span class="flex flex-1 flex-col p-4 sm:p-5">
            <span class="line-clamp-2 text-[15px] font-extrabold leading-snug text-slate-900 transition group-hover:text-[#C62E2E] sm:text-base">{{ $product->name }}</span>
            <span class="mt-1.5 line-clamp-1 text-xs font-medium text-slate-500">{{ __('shop-page.by', ['seller' => $product->seller?->name]) }}</span>
            <span class="mt-auto inline-flex items-center gap-1.5 pt-4 text-sm font-bold text-[#C62E2E]">
                {{ __('shop-page.view') }}
                <svg class="size-4 transition group-hover:translate-x-0.5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </span>
        </span>
    </a>
</li>
