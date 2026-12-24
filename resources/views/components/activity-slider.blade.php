{{--
    Tur kaydırıcısı (tatil takvimi, şehir karşılaştırma sayfaları): ana sayfadaki popüler aktivitelerle aynı kart (components/activity-card), oklar.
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
                        {{-- popüler aktivitelerle aynı kart (components/activity-card); burada sesli rehber rozeti yok --}}
                        <x-activity-card :activity="$activity" :label="$typeLabel($activity->type)" :audio="false" />
                    @endforeach
                </ul>
            </div>
        </section>
    @endif
