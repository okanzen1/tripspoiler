@props(['color' => 'bg-white'])

@if (\App\Support\SiteSections::enabled('social'))
{{-- Sosyal medya: solda başlık, sağda Instagram ve TikTok kartları (görsel + hesap + takip butonu) --}}
@php
    // Başlık yazıları panelden (Site ayarları > Bölüm yazıları); yoksa dil dosyası
    $texts = \App\Models\SectionText::texts('social', app()->getLocale(), [
        'eyebrow' => __('social-presence-section.eyebrow'), 'title' => __('social-presence-section.title'),
        'title_highlight' => __('social-presence-section.title_highlight'), 'description' => __('social-presence-section.text'),
    ]);
@endphp
@php
    $accounts = [
        ['name' => 'Instagram', 'handle' => '@tripspoilerofficial', 'url' => 'https://instagram.com/tripspoilerofficial', 'img' => 'images/social-instagram.webp',
         'cta' => __('social-presence-section.instagram_cta'), 'badge' => 'bg-gradient-to-tr from-[#F58529] via-[#DD2A7B] to-[#8134AF]',
         'icon' => '<path d="M7 2C4.24 2 2 4.24 2 7v10c0 2.76 2.24 5 5 5h10c2.76 0 5-2.24 5-5V7c0-2.76-2.24-5-5-5H7zm10 2a3 3 0 013 3v10a3 3 0 01-3 3H7a3 3 0 01-3-3V7a3 3 0 013-3h10z"/><path d="M12 7.5A4.5 4.5 0 1016.5 12 4.51 4.51 0 0012 7.5zm0 7.2A2.7 2.7 0 1114.7 12 2.7 2.7 0 0112 14.7z"/><circle cx="17.5" cy="6.5" r="1"/>'],
        ['name' => 'TikTok', 'handle' => '@tripspoilerofficial', 'url' => 'https://tiktok.com/@tripspoilerofficial', 'img' => 'images/social-tiktok.webp',
         'cta' => __('social-presence-section.tiktok_cta'), 'badge' => 'bg-slate-950',
         'icon' => '<path d="M21 8.3a6.6 6.6 0 01-3.8-1.2v7.1a6.4 6.4 0 11-6.4-6.4c.4 0 .8 0 1.2.1v3.3a3.1 3.1 0 102.2 3v-12h3.2a6.6 6.6 0 003.6 3.1z"/>'],
    ];
@endphp

@php
    // Instagram bağlıysa (panel: Yönetim › Instagram) hesabın profili ve son paylaşımları; değilse aşağıdaki kartlar
    $ig = \App\Models\Setting::many(['instagram_feed', 'instagram_feed_enabled']);
    $feed = $ig['instagram_feed_enabled'] === '1' ? json_decode((string) $ig['instagram_feed'], true) : null;
    $feed = is_array($feed) && !empty($feed['items']) && !empty($feed['username']) ? $feed : null;
@endphp

@if ($feed)
@php
    $media = fn (?string $path) => $path ? \Illuminate\Support\Facades\Storage::disk('media')->url($path) : null;
    $num = fn ($n) => $n === null ? null : ($n >= 1000000 ? rtrim(rtrim(number_format($n / 1000000, 1, '.', ''), '0'), '.') . 'M'
        : ($n >= 10000 ? rtrim(rtrim(number_format($n / 1000, 1, '.', ''), '0'), '.') . 'K' : number_format($n)));
    $profileUrl = 'https://instagram.com/' . $feed['username'];
    $tiktok = $accounts[1];
@endphp
<section class="{{ $color }} relative overflow-hidden py-16 md:py-24"
    x-data="{ atStart: true, atEnd: false,
        update() { const s = $refs.track; if (!s) return; const x = Math.abs(s.scrollLeft); this.atStart = x < 8; this.atEnd = x + s.clientWidth >= s.scrollWidth - 8 },
        go(dir) { const s = $refs.track; const c = s.querySelector('li'); if (!c) return; const rtl = getComputedStyle(s).direction === 'rtl';
        s.scrollBy({ left: (c.offsetWidth + 16) * dir * (rtl ? -1 : 1), behavior: 'smooth' }) } }">
    <div class="mx-auto max-w-7xl px-4">
        <div class="mx-auto max-w-2xl text-center">
            <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]">
                <span class="h-px w-6 bg-[#C62E2E]"></span>{{ $texts['eyebrow'] }}<span class="h-px w-6 bg-[#C62E2E]"></span>
            </p>
            <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl">
                {{ $texts['title'] }} <span class="text-[#C62E2E]">{{ $texts['title_highlight'] }}</span>
            </h2>
            <p class="mt-3 text-base leading-relaxed text-slate-600">{{ $texts['description'] }}</p>
        </div>

        {{-- PROFİL: resim, ad, sayılar, takip et --}}
        <div class="mt-9 flex flex-wrap items-center justify-center gap-x-8 gap-y-5">
            <a href="{{ $profileUrl }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-3">
                <span class="rounded-full bg-gradient-to-tr from-[#F58529] via-[#DD2A7B] to-[#8134AF] p-[2.5px]">
                    @if ($avatar = $media($feed['avatar'] ?? null))
                        <img src="{{ $avatar }}" alt="{{ $feed['name'] ?: $feed['username'] }}" width="56" height="56" loading="lazy" class="size-14 rounded-full border-2 border-white object-cover">
                    @else
                        <span class="grid size-14 place-items-center rounded-full border-2 border-white bg-white text-[#DD2A7B]"><svg class="size-6" fill="currentColor" viewBox="0 0 24 24">{!! $accounts[0]['icon'] !!}</svg></span>
                    @endif
                </span>
                <span class="text-start">
                    <span class="block text-base font-bold text-slate-900">{{ $feed['name'] ?: $feed['username'] }}</span>
                    <span class="block text-sm text-slate-500">{{ '@' . $feed['username'] }}</span>
                </span>
            </a>
            <dl class="flex gap-6 text-center">
                @foreach ([['posts', $feed['posts'] ?? 0], ['followers', $feed['followers'] ?? 0], ['following', $feed['following'] ?? 0]] as [$key, $value])
                    <div class="flex flex-col-reverse">
                        <dt class="text-xs text-slate-500">{{ __('social-presence-section.' . $key) }}</dt>
                        <dd class="text-base font-bold tabular-nums text-slate-900">{{ $num((int) $value) }}</dd>
                    </div>
                @endforeach
            </dl>
            <div class="flex items-center gap-2">
                <a href="{{ $profileUrl }}" target="_blank" rel="noopener noreferrer"
                    class="inline-flex items-center gap-2 rounded-full bg-slate-900 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#C62E2E]">
                    <svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $accounts[0]['icon'] !!}</svg>{{ __('social-presence-section.follow') }}
                </a>
                <a href="{{ $tiktok['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="TikTok {{ $tiktok['handle'] }}" title="TikTok"
                    class="grid size-10 place-items-center rounded-full bg-white text-slate-900 ring-1 ring-slate-200 transition hover:bg-slate-900 hover:text-white">
                    <svg class="size-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $tiktok['icon'] !!}</svg>
                </a>
            </div>
        </div>

        {{-- PAYLAŞIMLAR: kaydırılabilir; üzerine gelince beğeni, yorum ve yazı --}}
        <div class="relative mt-9" x-init="$nextTick(() => update())">
            @foreach ([-1 => ['prev', 'M15 18l-6-6 6-6', 'left-0 -translate-x-1/2 rtl:left-auto rtl:right-0 rtl:translate-x-1/2', 'atStart'], 1 => ['next', 'M9 6l6 6-6 6', 'right-0 translate-x-1/2 rtl:right-auto rtl:left-0 rtl:-translate-x-1/2', 'atEnd']] as $dir => [$label, $path, $pos, $edge])
                <button type="button" @click="go({{ $dir }})" aria-label="{{ __('social-presence-section.' . $label) }}" x-show="!{{ $edge }}" x-transition.opacity
                    class="absolute top-1/2 z-20 hidden size-12 -translate-y-1/2 place-items-center rounded-full bg-slate-900 text-white shadow-[0_12px_30px_-8px_rgba(2,6,23,0.55)] ring-4 ring-white transition hover:scale-110 hover:bg-[#C62E2E] sm:grid {{ $pos }}">
                    <svg class="size-5 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $path }}" /></svg>
                </button>
            @endforeach
            <ul x-ref="track" @scroll.debounce.50ms="update()" class="-mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden lg:mx-0 lg:scroll-px-0 lg:px-0">
                @foreach ($feed['items'] as $item)
                    <li class="w-[72%] shrink-0 snap-start sm:w-[calc((100%-2rem)/3)] lg:w-[calc((100%-3rem)/4)]">
                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer" aria-label="{{ \Illuminate\Support\Str::limit($item['caption'] ?: 'Instagram', 80) }}"
                            class="group relative block aspect-square overflow-hidden rounded-2xl bg-slate-100">
                            <img src="{{ $media($item['image']) }}" alt="{{ \Illuminate\Support\Str::limit($item['caption'], 120) }}" width="640" height="640" loading="lazy" decoding="async"
                                class="h-full w-full object-cover transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-105">
                            @if ($item['type'] !== 'image')
                                <span class="absolute right-3 top-3 text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.6)]" aria-hidden="true">
                                    @if ($item['type'] === 'video')
                                        <svg class="size-6" fill="currentColor" viewBox="0 0 24 24"><path d="M4 5h11a2 2 0 012 2v2.5l4-2.5v10l-4-2.5V17a2 2 0 01-2 2H4a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
                                    @else
                                        <svg class="size-6" fill="currentColor" viewBox="0 0 24 24"><path d="M8 3h11a2 2 0 012 2v11a2 2 0 01-2 2H8a2 2 0 01-2-2V5a2 2 0 012-2z"/><path d="M3 7v12a2 2 0 002 2h12" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                                    @endif
                                </span>
                            @endif
                            <span class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-black/70 p-5 text-center text-white opacity-0 transition duration-300 group-hover:opacity-100 group-focus-visible:opacity-100">
                                <span class="flex items-center gap-6 text-base font-semibold">
                                    @if ($item['likes'] !== null)
                                        <span class="inline-flex items-center gap-1.5"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20.5s-7.5-4.6-9.3-9.4C1.6 8 3.6 4.5 7.1 4.5c2 0 3.6 1.1 4.9 2.9 1.3-1.8 2.9-2.9 4.9-2.9 3.5 0 5.5 3.5 4.4 6.6-1.8 4.8-9.3 9.4-9.3 9.4z"/></svg>{{ $num($item['likes']) }}</span>
                                    @endif
                                    @if ($item['comments'] !== null)
                                        <span class="inline-flex items-center gap-1.5"><svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 11.5a8.5 8.5 0 01-12.6 7.4L3.5 20.5l1.6-4.2A8.5 8.5 0 1120.5 11.5z"/></svg>{{ $num($item['comments']) }}</span>
                                    @endif
                                </span>
                                @if ($item['caption'])
                                    <span class="line-clamp-4 text-sm leading-relaxed text-white/90">{{ $item['caption'] }}</span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
@else
<section class="{{ $color }} relative overflow-hidden py-16 md:py-24">
    <div class="mx-auto grid max-w-7xl items-start gap-10 px-4 lg:grid-cols-12 lg:gap-16">

        <div class="lg:col-span-5">
            <p class="inline-flex items-center gap-2 text-[11px] font-bold uppercase tracking-[0.2em] text-[#C62E2E]">
                <span class="h-px w-6 bg-[#C62E2E]"></span>{{ $texts['eyebrow'] }}
            </p>
            <h2 class="mt-3 text-3xl font-extrabold leading-[1.08] tracking-[-0.025em] text-slate-900 sm:text-4xl lg:text-[44px]">
                {{ $texts['title'] }} <span class="text-[#C62E2E]">{{ $texts['title_highlight'] }}</span>
            </h2>
            <p class="mt-4 text-base leading-relaxed text-slate-600 md:text-lg">{{ $texts['description'] }}</p>
        </div>

        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:col-span-7">
            @foreach ($accounts as $account)
                <a href="{{ $account['url'] }}" target="_blank" rel="noopener noreferrer"
                    class="group overflow-hidden rounded-3xl bg-white ring-1 ring-slate-200/80 transition duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]
                           shadow-[0_1px_2px_rgba(15,23,42,0.04),0_14px_36px_-24px_rgba(15,23,42,0.3)] hover:-translate-y-1.5 hover:shadow-[0_28px_60px_-28px_rgba(15,23,42,0.45)]">
                    <span class="relative block aspect-[4/3] overflow-hidden bg-slate-100 sm:aspect-[4/4]">
                        <img src="{{ asset($account['img']) }}" alt="TripSpoiler {{ $account['name'] }}" loading="lazy" decoding="async"
                            class="h-full w-full object-cover transition duration-700 ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:scale-105">
                    </span>
                    <span class="flex items-center gap-3 p-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-2xl text-white {{ $account['badge'] }}">
                            <svg class="size-5" fill="currentColor" viewBox="0 0 24 24">{!! $account['icon'] !!}</svg>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-slate-900">{{ $account['handle'] }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ $account['cta'] }}</span>
                        </span>
                        <span class="shrink-0 rounded-full bg-slate-900 px-4 py-2 text-xs font-semibold text-white transition group-hover:bg-[#C62E2E]">
                            {{ __('social-presence-section.follow') }}
                        </span>
                    </span>
                </a>
            @endforeach
        </div>
    </div>
</section>
@endif
@endif
