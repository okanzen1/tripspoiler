{{--
    Hakkımızda › Editör ekibi (#editorial-team): blog yazılarındaki yazar satırı buraya bağlanır (E-E-A-T).
    Kim yazıyor, nasıl araştırıyoruz (resmî kaynak, fiyat kontrolü, güncelleme, düzeltme). Yazılar dil dosyasında (about-page.editorial_*).
    Panel bölüm listesinde değil: sayfada her zaman açık (other/about doğrudan ekler).
--}}
@php
    $editorial = collect([['landmark', 1], ['ticket', 2], ['calendar', 3], ['message', 4]])
        ->map(fn ($e) => [$e[0], __('about-page.editorial_' . $e[1] . '_t'), __('about-page.editorial_' . $e[1] . '_d')]);
@endphp
    {{-- EDİTÖR EKİBİ --}}
    <section id="editorial-team" class="scroll-mt-28 bg-slate-50 py-16 md:py-24">
        <div class="mx-auto max-w-7xl px-4">
            <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]"><span class="h-px w-6 bg-[#C62E2E]"></span>{{ __('about-page.editorial_eyebrow') }}</p>
            <h2 class="mt-4 text-3xl font-extrabold tracking-[-0.025em] text-slate-900 sm:text-[42px]">{{ __('about-page.editorial_title') }}</h2>
            <p class="mt-4 max-w-3xl text-[15px] leading-relaxed text-slate-600 md:text-base">{{ __('about-page.editorial_intro') }}</p>
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($editorial as [$icon, $itemTitle, $itemText])
                    <div class="rounded-3xl bg-white p-6 ring-1 ring-slate-200/80 shadow-[0_14px_36px_-24px_rgba(15,23,42,0.3)]">
                        <span class="grid size-12 place-items-center rounded-2xl bg-slate-900 text-white">{!! \App\Support\FeatureIcons::svg($icon, 'size-6') !!}</span>
                        <h3 class="mt-5 text-lg font-extrabold text-slate-900">{{ $itemTitle }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600">{{ $itemText }}</p>
                    </div>
                @endforeach
            </div>
            {{-- Nasıl araştırıp güncelliyoruz: yalnızca gerçekten yaptığımız adımlar (resmî kaynak, satış yok, sponsorlu bağlantı, güncelleme) --}}
            <div id="how-we-research" class="mt-8 scroll-mt-28 rounded-3xl bg-white p-6 ring-1 ring-slate-200/80 md:p-8">
                <h3 class="text-lg font-extrabold text-slate-900">{{ __('about-page.process_title') }}</h3>
                <ul class="mt-4 grid gap-3 md:grid-cols-2 md:gap-x-8">
                    @foreach (range(1, 4) as $n)
                        <li class="flex items-start gap-3 text-[15px] leading-relaxed text-slate-600">
                            <svg class="mt-1 size-4 shrink-0 text-[#C62E2E]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>
                            <span>{{ __('about-page.process_' . $n) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
