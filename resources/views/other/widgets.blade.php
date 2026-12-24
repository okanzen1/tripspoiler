@extends('layouts.app')

@section('title', __('embed.page_meta_title'))
@section('meta_description', __('embed.page_meta_description'))

{{--
    Ücretsiz araçlar sayfası (/widgets): sitelerin kendi sayfasına koyabileceği kutular (rehber kartı, şehrin rehberleri,
    şehirde yapılacaklar, aktivite kartı, tatil listesi, yerel saat, mesafe).
    Her biri için ülke / şehir seçimi, tema, canlı önizleme ve kopyalanacak kod (embed/box). Google'a açık sayfa; araç
    sayfalarındaki "Sitene ekle" kutuları buraya bağlanır. Gömme adresleri: App\Http\Controllers\EmbedController.
--}}
@section('content')
    <section class="relative isolate overflow-hidden bg-slate-950 text-white">
        <div aria-hidden="true" class="pointer-events-none absolute -right-24 -top-24 -z-10 size-[30rem] rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.28),transparent_65%)]"></div>
        <div class="mx-auto max-w-7xl px-4 pb-14 pt-6 md:pb-20 md:pt-8">
            <x-breadcrumbs dark :items="[
                ['label' => __('footer.home'), 'url' => route('home')],
                ['label' => __('embed.page_eyebrow')],
            ]" />
            <p class="mt-10 text-xs font-bold uppercase tracking-[0.2em] text-[#E0393E]">{{ __('embed.page_eyebrow') }}</p>
            <h1 class="mt-3 max-w-3xl text-4xl font-extrabold tracking-[-0.03em] sm:text-5xl">{{ __('embed.page_title') }}</h1>
            <p class="mt-4 max-w-2xl text-lg text-white/75">{{ __('embed.page_text') }}</p>
            <ol class="mt-8 grid max-w-4xl gap-3 sm:grid-cols-3">
                @foreach (['step_1', 'step_2', 'step_3'] as $i => $step)
                    <li class="flex items-start gap-3 rounded-2xl bg-white/[0.07] px-4 py-3 text-sm text-white/85 ring-1 ring-white/10">
                        <span class="flex size-6 shrink-0 items-center justify-center rounded-full bg-[#C62E2E] text-xs font-bold text-white">{{ $i + 1 }}</span>
                        <span>{{ __('embed.' . $step) }}</span>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- içerik kutuları (rehber, şehrin rehberleri, yapılacaklar, aktivite) önce: geri bağlantı için en değerlileri --}}
    @foreach ([
        ['guide', $guide, ['post' => $postList], route('blog.index'), __('embed.browse_guides')],
        ['city-guides', $cityGuides, ['city' => $guideCities], route('blog.index'), __('embed.browse_guides')],
        ['things-to-do', $thingsToDo, ['city' => $todoCities], route('activities.index'), __('embed.browse_activities')],
        ['activity', $activity, ['activity' => $productList], route('activities.index'), __('embed.browse_activities')],
        ['holidays', $holidays, ['country' => $countries], route('holidays.index'), __('embed.open_tool')],
        ['time', $time, ['city' => $cities], route('time'), __('embed.open_tool')],
        ['distance', $distance, ['a' => $cities, 'b' => $cities], route('distance.index'), __('embed.open_tool')],
    ] as [$type, $config, $choices, $toolUrl, $toolLabel])
        @continue(!$config)
        @php $key = str_replace('-', '_', $type); @endphp
        <section id="{{ $type }}" @class(['scroll-mt-24 py-12 md:py-16', 'bg-white' => $loop->odd, 'bg-slate-50' => $loop->even])>
            <div class="mx-auto max-w-7xl px-4">
                <div class="max-w-3xl">
                    <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">{{ __('embed.' . $key . '_title') }}</h2>
                    <p class="mt-2 text-slate-600">{{ __('embed.' . $key . '_text') }}</p>
                    <a href="{{ $toolUrl }}" class="mt-2 inline-block text-sm font-bold text-[#C62E2E] hover:underline">{{ $toolLabel }} →</a>
                </div>
                <div class="mt-8">
                    @include('embed.box', ['config' => $config, 'choices' => $choices, 'bare' => true])
                </div>
            </div>
        </section>
    @endforeach

    <section class="bg-slate-950 py-12 text-white md:py-16">
        <div class="mx-auto max-w-3xl px-4">
            <h2 class="text-xl font-extrabold tracking-[-0.02em]">{{ __('embed.faq_title') }}</h2>
            <dl class="mt-6 space-y-5">
                @foreach (['free', 'update', 'size', 'privacy'] as $q)
                    <div>
                        <dt class="font-bold">{{ __('embed.faq_' . $q . '_q') }}</dt>
                        <dd class="mt-1 text-sm leading-relaxed text-white/70">{{ __('embed.faq_' . $q . '_a') }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </section>

    @jsonld(\App\Support\Schema::webPage('CollectionPage', __('embed.page_title'), __('embed.page_meta_description')))
@endsection
