{{--
    Tur kaydırıcısı (tatil takvimi, şehir karşılaştırma sayfaları): ana sayfadaki popüler aktivitelerle aynı kart tasarımı, oklar.
    activities: cover + city yüklü Activity listesi; title: başlık; link: "tümünü gör" adresi; eyebrow: üst küçük yazı.
--}}
@props(['activities', 'title', 'link' => null, 'eyebrow' => null, 'color' => 'bg-slate-50'])

@if ($activities->isNotEmpty())
        @php $typeLabel = fn ($type) => match ($type) { 'pass' => __('activities.type_pass'), 'package' => __('activities.type_package'), default => __('activities.type_product') }; @endphp
        <section class="{{ $color }} pb-6 pt-14 md:pt-20" x-data="{
                atStart: true, atEnd: false,
                update() { const s = this.$refs.track; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
                go(dir) { const s = this.$refs.track; const card = s.querySelector('li'); const rtl = getComputedStyle(s).direction === 'rtl';
                    s.scrollBy({ left: (card.offsetWidth + 20) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) },
            }" x-init="update()">
            <div class="mx-auto max-w-7xl px-4">
                <div class="flex flex-col gap-5 md:flex-row md:items-end md:justify-between">
                    <div class="min-w-0">
                        <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ $eyebrow ?? __('activities.section_title') }}</p>
                        <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">{{ $title }}</h2>
                    </div>
                    <div class="flex shrink-0 items-center gap-3">
                        <a href="{{ $link ?? route('activities.index') }}" class="group inline-flex items-center gap-1.5 text-sm font-semibold text-slate-900">
                            <span class="border-b border-slate-300 pb-0.5 transition group-hover:border-slate-900">{{ __('holidays.all_activities') }}</span>
                            <span aria-hidden="true" class="transition-transform group-hover:translate-x-1 rtl:rotate-180">→</span>
                        </a>
                        <div class="ml-2 hidden items-center gap-2 md:flex">
                            @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6'], 1 => ['next', 'M9 6l6 6-6 6']] as $dir => [$label, $path])
                                <button type="button" @click="go({{ $dir }})" :disabled="{{ $dir < 0 ? 'atStart' : 'atEnd' }}" aria-label="{{ __('most-popular-activities.' . $label) }}"
                                    class="grid size-11 place-items-center rounded-full bg-white text-slate-900 shadow-sm ring-1 ring-slate-200 transition hover:bg-slate-900 hover:text-white hover:ring-slate-900 disabled:pointer-events-none disabled:opacity-35">
                                    <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <ul x-ref="track" @scroll.debounce.50ms="update()" class="-mx-2 mt-8 flex snap-x snap-mandatory scroll-px-2 gap-5 overflow-x-auto px-2 pb-10 pt-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($activities as $activity)
                        <li class="w-[82%] shrink-0 snap-start sm:w-[calc((100%-1.25rem)/2)] lg:w-[calc((100%-3*1.25rem)/4)]">
                            <a href="{{ route('activities.show', $activity->localSlug()) }}" class="group flex h-full flex-col overflow-hidden rounded-3xl bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_14px_36px_-24px_rgba(15,23,42,0.3)] ring-1 ring-slate-200/80 transition duration-500 hover:shadow-[0_28px_60px_-28px_rgba(15,23,42,0.45)]">
                                <div class="relative aspect-[4/3] overflow-hidden bg-slate-100">
                                    @if ($activity->cover)
                                        <x-cover-fit :src="$activity->cover->url('sm')" :alt="$activity->name" loading="lazy" decoding="async" class="h-full w-full transition duration-700 group-hover:scale-[1.06]" />
                                    @endif
                                    <div class="pointer-events-none absolute inset-x-0 top-0 h-16 bg-gradient-to-b from-black/30 to-transparent"></div>
                                    <span @class(['absolute left-3 top-3 rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide shadow-sm rtl:left-auto rtl:right-3', 'bg-[#C62E2E] text-white' => $activity->type === 'pass', 'bg-white/95 text-slate-900' => $activity->type !== 'pass'])>{{ $typeLabel($activity->type) }}</span>
                                </div>
                                <div class="flex flex-1 flex-col p-5">
                                    @if ($activity->city)
                                        <p class="inline-flex items-center gap-1 text-xs font-medium text-slate-500">
                                            <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
                                            {{ $activity->city->name }}
                                        </p>
                                    @endif
                                    <h3 class="mt-1.5 line-clamp-2 text-base font-bold leading-snug text-slate-900">{{ $activity->name }}</h3>
                                    <span class="mt-auto flex items-center justify-between border-t border-slate-100 pt-4 text-sm font-semibold">
                                        <span class="text-[#C62E2E]">{{ __('most-popular-activities.cta') }}</span>
                                        <span class="grid size-8 place-items-center rounded-full bg-slate-100 text-slate-700 transition duration-300 group-hover:bg-[#C62E2E] group-hover:text-white">
                                            <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
                                        </span>
                                    </span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
