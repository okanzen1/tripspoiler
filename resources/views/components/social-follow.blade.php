{{--
    "Bizi takip et" kutusu (sayfa üstlerinde, koyu zemin): cam kutu, markaların kendi renklerinde ikonlar sırayla zıplar,
    telefonda tam genişlik (yazı solda, ikonlar sağda), büyük ekranda içeriği kadar;
    kutudan ışık geçer (resources/css/app.css: social-sweep / social-bob / social-ring). Hesaplar App\Support\Socials.
--}}
@props(['center' => false, 'full' => false])  {{-- full: her ekranda tam genişlik (seçici ve düğmelerle aynı hizada) --}}

<div {{ $attributes->class(['social-sweep relative flex w-full items-center justify-between gap-4 overflow-hidden rounded-2xl p-2 sm:pl-4 ring-1 ring-white/15', 'sm:inline-flex sm:w-auto sm:max-w-full sm:justify-start' => !$full, 'mx-auto' => $center]) }}>
    {{-- 9 hesap: telefonda yazı gizlenir, ikonlar küçülür ve gerekirse alt satıra geçer --}}
    <p class="hidden shrink-0 text-[11px] font-bold uppercase tracking-[0.18em] text-white/70 sm:block">{{ __('footer.follow') }}</p>
    <div class="flex min-w-0 flex-1 flex-wrap items-center justify-center gap-1.5 sm:flex-none sm:justify-end sm:gap-2">
        @foreach (\App\Support\Socials::all() as [$name, $url, $handle, $icon, $tone])
            <span class="relative" style="--d: {{ $loop->index * 0.45 }}s">
                <span class="social-ring absolute inset-0 rounded-xl ring-2 ring-white/60" aria-hidden="true"></span>
                <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $name }}" title="{{ $name }}"
                    class="social-bob relative grid size-9 place-items-center rounded-xl sm:size-10 text-white ring-1 ring-white/20 transition duration-300 hover:scale-110 hover:[animation:none] {{ $tone }}">
                    <svg class="size-[18px]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg>
                </a>
            </span>
        @endforeach
    </div>
</div>
