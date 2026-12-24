{{-- "… gezi rehberleri": aktivite / yer sayfasının altında ilgili blog yazıları (App\Support\RelatedPosts).
     İsteğe bağlı: $title (başlık), $more (kartlara sığmayan yazılar: kısa liste). Şehrin yazı listesi dizindeyse "Tüm X yazıları". --}}
@php
    $more ??= collect();
    $allUrl = $city && \App\Support\InternalLinks::hasBlogList($city) ? route('blog.city', ['city' => $city->slug]) : null;
@endphp
@if ($posts->isNotEmpty())
    <section class="bg-slate-50 py-12 md:py-16">
        <div class="mx-auto max-w-7xl px-4">
            <div class="flex items-end justify-between gap-4">
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-slate-400">{{ __('blog.blog') }}</p>
                    <h2 class="mt-2 text-2xl font-extrabold tracking-[-0.02em] text-slate-900 md:text-3xl">
                        {{ ($title ?? null) ?: ($city ? __('blog.guides_city', ['city' => $city->name]) : __('blog.related_all')) }}
                    </h2>
                </div>
                @if ($allUrl)
                    <a href="{{ $allUrl }}" class="inline-flex shrink-0 items-center gap-2 text-sm font-bold text-slate-700 transition hover:text-[#C62E2E]">
                        {{ __('links.all_guides', ['city' => $city->name]) }}
                        <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                @endif
            </div>
            <div class="mt-7 grid gap-x-4 gap-y-8 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($posts as $post)
                    <a href="{{ route('blog.show', $post->localSlug()) }}" class="group block">
                        <div class="relative aspect-[4/3] overflow-hidden rounded-[22px] bg-slate-200 ring-1 ring-slate-900/5">
                            @if ($post->cover_path)
                                <img src="{{ $post->coverUrl('sm') }}" alt="{{ $post->title }}" loading="lazy" decoding="async"
                                    class="h-full w-full object-cover transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-[1.06]">
                            @endif
                            <div class="absolute inset-0 bg-gradient-to-t from-slate-950/55 via-transparent to-transparent opacity-80 transition group-hover:opacity-100"></div>
                            <span class="absolute bottom-3 left-3 inline-flex items-center gap-1 text-[11px] font-semibold text-white/90 rtl:left-auto rtl:right-3">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></svg>
                                {{ __('blog-page.min_read', ['count' => $post->readingMinutes()]) }}
                            </span>
                        </div>
                        <h3 class="mt-3.5 line-clamp-2 text-[17px] font-extrabold leading-snug tracking-[-0.01em] text-slate-900 transition group-hover:text-[#C62E2E]">{{ $post->title }}</h3>
                    </a>
                @endforeach
            </div>
            @if ($more->isNotEmpty())
                {{-- kartlara sığmayanlar: yalnızca başlık (resimsiz, hafif) --}}
                <div class="mt-10">
                    @include('partials.link-groups', [
                        'title' => __('links.more_guides'),
                        'groups' => [['list' => true, 'links' => $more->map(fn ($post) => [route('blog.show', $post->localSlug()), $post->title])->all()]],
                    ])
                </div>
            @endif
        </div>
    </section>
@endif
