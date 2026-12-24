{{--
    Kısa ürün şeridi: araç sayfalarında (tatil takvimi, yerel saat, hava durumu, şehir karşılaştırma) sayfanın üstünde, hemen görünen 3 ürün.
    Bu sayfalara gelenlerin çoğu en alttaki kaydırıcıya inmeden ayrılıyordu. Kartlar bizim ürün sayfamıza gider (partnere değil).
    activities: cover + city yüklü Activity listesi (ilk 3'ü görünür); title: başlık; link: "tümünü gör" adresi; color: zemin.
--}}
@props(['activities', 'title', 'link' => null, 'color' => 'bg-white'])

@if ($activities->isNotEmpty())
    <section class="{{ $color }} py-8 md:py-10" data-activity-strip>
        <div class="mx-auto max-w-7xl px-4">
            <div class="rounded-[22px] bg-gradient-to-br from-amber-50 to-white p-4 ring-1 ring-amber-200/70 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
                    <p class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-[0.18em] text-amber-700">
                        <svg class="size-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6l-5.4 2.9 1.2-6-4.5-4.2 6.1-.7Z"/></svg>
                        {{ $title }}
                    </p>
                    <a href="{{ $link ?? route('activities.index') }}" class="inline-flex items-center gap-1.5 text-sm font-bold text-[#C62E2E] hover:underline">
                        {{ __('holidays.all_activities') }} <span aria-hidden="true" class="rtl:rotate-180">→</span>
                    </a>
                </div>
                <ul class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($activities->take(3) as $activity)
                        <li @class(['hidden lg:block' => $loop->iteration === 3])>
                            <a href="{{ route('activities.show', $activity->localSlug()) }}" class="group flex h-full items-center gap-3 rounded-2xl bg-white p-3 ring-1 ring-slate-200/80 transition hover:ring-slate-300">
                                @if ($cover = $activity->cover?->url('sm'))
                                    <img src="{{ $cover }}" alt="{{ $activity->name }}" loading="lazy" decoding="async" class="size-16 shrink-0 rounded-xl object-cover">
                                @endif
                                <span class="min-w-0 flex-1">
                                    @if ($activity->city)
                                        <span class="block text-xs font-medium text-slate-500">{{ $activity->city->name }}</span>
                                    @endif
                                    <span class="line-clamp-2 block text-[15px] font-extrabold leading-snug text-slate-900 transition group-hover:text-[#C62E2E]">{{ $activity->name }}</span>
                                    <span class="mt-1 inline-flex items-center gap-1 text-xs font-bold text-[#C62E2E]">{{ __('blog.see_details') }} <span aria-hidden="true" class="rtl:rotate-180">→</span></span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
@endif
