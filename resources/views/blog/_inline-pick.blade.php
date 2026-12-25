{{--
    Yazının içindeki bilet kutusu: girişten hemen sonra (giriş yoksa ilk bölümden sonra).
    Okuyanların çoğu yazının ortasında ayrılıyor; yandaki/alttaki kartı görmüyorlar. İlk 2 ürün, "Bilet al" doğrudan partnere.
--}}
@php $picks = $activities->take(2); @endphp
<section class="bg-white pb-10 md:pb-12" data-inline-pick>
    <div class="mx-auto grid max-w-7xl px-4 lg:grid-cols-12 lg:gap-14">
        <div class="lg:col-span-8 lg:col-start-5">
            <div class="rounded-[22px] bg-gradient-to-br from-amber-50 to-white p-4 ring-1 ring-amber-200/70 sm:p-5">
                <p class="flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.18em] text-amber-700">
                    <svg class="size-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6l-5.4 2.9 1.2-6-4.5-4.2 6.1-.7Z"/></svg>
                    {{ $picks->count() === 1 ? __('blog.editors_pick') : __('blog.editors_picks') }}
                </p>
                <div class="mt-3 grid gap-3">
                    @foreach ($picks as $activity)
                        <div class="flex flex-col gap-3 rounded-2xl bg-white p-3 ring-1 ring-slate-200/80 sm:flex-row sm:items-center">
                            <a href="{{ $activityUrl($activity) }}" class="flex min-w-0 flex-1 items-center gap-3">
                                @if ($activity->cover)
                                    <img src="{{ $activity->cover->url('sm') }}" alt="{{ $activity->name }}" loading="lazy" decoding="async" class="size-16 shrink-0 rounded-xl object-cover">
                                @endif
                                <span class="line-clamp-2 text-[15px] font-extrabold leading-snug text-slate-900 transition hover:text-[#C62E2E]">{{ $activity->name }}</span>
                            </a>
                            <div class="flex shrink-0 flex-wrap gap-2">
                                <a href="{{ $activityUrl($activity) }}" class="flex h-10 flex-auto items-center justify-center gap-1.5 whitespace-nowrap rounded-full px-4 text-[13px] font-bold text-slate-700 ring-1 ring-slate-200 transition hover:bg-slate-50">
                                    {{ __('blog.see_details') }}
                                </a>
                                @if ($activity->affiliate_url)
                                    <a href="{{ $activity->affiliate_url }}" target="_blank" rel="nofollow sponsored noopener"
                                        class="flex h-10 flex-auto items-center justify-center gap-1.5 whitespace-nowrap rounded-full bg-gradient-to-r {{ $buyTone($activity) }} px-4 text-[13px] font-extrabold  transition">
                                        {{ __('blog.buy_tickets') }} <x-deal-pill :activity="$activity" /> {!! $extIcon !!}
                                    </a>
                                @endif
                            </div>
                        </div>
                        <x-deal-note :activity="$activity" class="-mt-1 ps-1" />
                    @endforeach
                </div>
                @if ($picks->contains(fn ($a) => filled($a->affiliate_url)))
                    <x-partner-note class="mt-2.5 ps-1" />
                @endif
                @if ($activities->count() > 2)
                    <a href="#activitiesSection" class="mt-3 inline-flex items-center gap-1.5 text-sm font-bold text-[#C62E2E] hover:underline">
                        {{ __('blog.see_experiences') }} ({{ $activities->count() }}) {!! $arrowIcon !!}
                    </a>
                @endif
            </div>
        </div>
    </div>
</section>
