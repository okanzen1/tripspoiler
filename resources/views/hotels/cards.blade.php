{{-- Otel kartları: activities/index kartlarıyla aynı. Resim ve bağlantı aynı satıcınındır (ortağın şartı); fiyat yazılmaz --}}
@foreach ($stays as $stay)
    @php $badge = __($stay['type'] === 'hotel' ? 'hotels.badge_hotel' : 'hotels.badge_home'); @endphp
    <li x-show="match($el)" data-type="{{ $stay['type'] }}" data-search="{{ $stay['name'] }}" x-init="$el.dataset.search = norm($el.dataset.search)">
        <a href="{{ $stay['url'] }}" target="_blank" rel="nofollow sponsored noopener" class="group block h-full">
            <div class="sm:hidden">
                <div class="relative aspect-[4/3] overflow-hidden rounded-2xl bg-slate-200 ring-1 ring-slate-900/5">
                    <img src="{{ $stay['image'] }}" alt="{{ $stay['name'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="absolute inset-0 h-full w-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-slate-950/55 via-transparent to-transparent"></div>
                    <span class="absolute left-2 top-2 max-w-[85%] truncate rounded-full bg-white/90 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-slate-900 shadow-sm backdrop-blur rtl:left-auto rtl:right-2">{{ $badge }}</span>
                    @if ($stay['rating'])
                        <span class="absolute bottom-2 left-2 rounded-md bg-slate-900 px-1.5 py-0.5 text-[11px] font-bold tabular-nums text-white rtl:left-auto rtl:right-2">{{ number_format($stay['rating'], 1) }}@if ($stay['reviews'])<span class="font-medium text-white/80"> · {{ __('hotels.reviews', ['count' => \App\Support\Stays::count($stay['reviews'])]) }}</span>@endif</span>
                    @endif
                </div>
                <p class="mt-2.5 truncate text-xs font-medium text-slate-400">{{ $city->name }} <span class="text-slate-300">·</span> via {{ $stay['supplier'] }}</p>
                <h3 class="mt-0.5 line-clamp-3 text-sm font-bold leading-snug text-slate-900">{{ $stay['name'] }}</h3>
            </div>

            <div class="hidden h-full flex-col overflow-hidden rounded-3xl bg-white ring-1 ring-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)] sm:flex
                        shadow-[0_1px_2px_rgba(15,23,42,0.04),0_14px_36px_-24px_rgba(15,23,42,0.3)] group-hover:-translate-y-1.5 group-hover:shadow-[0_28px_60px_-28px_rgba(15,23,42,0.45)]">
                <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
                    <img src="{{ $stay['image'] }}" alt="{{ $stay['name'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                        class="absolute inset-0 h-full w-full object-cover transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-[1.06]">
                </div>
                <div class="flex flex-1 flex-col p-5">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="rounded-md bg-slate-900 px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-white">{{ $badge }}</span>
                        @if ($stay['rating'])
                            <span class="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-amber-800 ring-1 ring-amber-200">★ {{ number_format($stay['rating'], 1) }}@if ($stay['reviews'])<span class="font-medium text-amber-800/80"> · {{ __('hotels.reviews', ['count' => \App\Support\Stays::count($stay['reviews'])]) }}</span>@endif</span>
                        @endif
                    </div>
                    <h3 class="mb-4 mt-3 text-base font-bold leading-snug text-slate-900 line-clamp-2">{{ $stay['name'] }}</h3>
                    <span class="mt-auto flex items-center gap-3 border-t border-slate-100 pt-4 text-sm font-semibold">
                        <span class="text-[#C62E2E]">{{ __('activities-page.details') }}</span>
                        <span class="ml-auto truncate text-xs font-medium text-slate-400 rtl:ml-0 rtl:mr-auto">via {{ $stay['supplier'] }}</span>
                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-700 transition duration-300 group-hover:bg-[#C62E2E] group-hover:text-white">
                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8"/></svg>
                        </span>
                    </span>
                </div>
            </div>
        </a>
    </li>
@endforeach
