{{--
    "Bizi takip et" kutusu (sayfa üstlerinde, koyu zemin): cam kutu, markaların kendi renklerinde ikonlar sırayla zıplar,
    telefonda tam genişlik (yazı solda, ikonlar sağda), büyük ekranda içeriği kadar;
    kutudan ışık geçer (resources/css/app.css: social-sweep / social-bob / social-ring). Hesaplar App\Support\Socials.
--}}
@props(['center' => false, 'full' => false])  {{-- full: her ekranda tam genişlik (seçici ve düğmelerle aynı hizada) --}}

{{-- Kutunun kendi genişliğine göre (@container): geniş kutuda yazı + büyük ikonlar; dar kutuda yazı gizlenir, ikonlar küçülür,
     ikonlar kutuyu uçtan uca doldurur (eşit genişlik, en fazla 64px; boşluk kalmaz). Hiçbir ekranda ikon kesilmez. ($full artık hep tam genişlik; eski çağrılar bozulmasın diye duruyor) --}}
<div {{ $attributes->class(['@container social-sweep relative flex w-full items-center gap-3 overflow-hidden rounded-2xl p-1.5 @[24rem]:p-2 ring-1 ring-white/15', 'mx-auto' => $center]) }}>
    <p class="hidden shrink-0 pl-2 text-[11px] font-bold uppercase tracking-[0.18em] text-white/70 @[36rem]:block">{{ __('footer.follow') }}</p>
    <div class="flex min-w-0 flex-1 items-center justify-between gap-1 @[28rem]:gap-2">
        @foreach (\App\Support\Socials::all() as [$name, $url, $handle, $icon, $tone])
            <span class="relative min-w-0 max-w-16 flex-1" style="--d: {{ $loop->index * 0.45 }}s">
                <span class="social-ring absolute inset-0 rounded-lg ring-2 ring-white/60 @[24rem]:rounded-xl" aria-hidden="true"></span>
                <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $name }}" title="{{ $name }}"
                    class="social-bob relative grid h-[30px] w-full place-items-center rounded-lg @[24rem]:h-9 @[24rem]:rounded-xl @[28rem]:h-10 text-white ring-1 ring-white/20 transition duration-300 hover:scale-110 hover:[animation:none] {{ $tone }}">
                    <svg class="size-[15px] @[24rem]:size-4 @[28rem]:size-[18px]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg>
                </a>
            </span>
        @endforeach
    </div>
</div>
