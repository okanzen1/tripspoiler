{{--
    Sosyal medya ikonları (sayfa üstlerinde, koyu zemin): çerçeve/kutu ve "Bizi takip et" yazısı yok, sadece ikonlar;
    markaların kendi renklerinde, sırayla zıplar (resources/css/app.css: social-bob / social-ring). Hesaplar App\Support\Socials.
--}}
@props(['center' => false, 'full' => false])  {{-- full: eski çağrılar bozulmasın diye duruyor (artık hep tam genişlik) --}}

{{-- Kare ikonlar satıra eşit aralıkla yayılır (ilk sola, son sağa yaslı); dar yerde küçülür, hiçbir ekranda kesilmez --}}
<div {{ $attributes->class(['@container relative flex w-full items-center', 'mx-auto' => $center]) }}>
    <div class="flex min-w-0 flex-1 items-center justify-between gap-1.5 @[28rem]:gap-2">
        @foreach (\App\Support\Socials::all() as [$name, $url, $handle, $icon, $tone])
            {{-- sınıflar resources/css/app.css (.sf-…; social-ring / social-bob animasyonları) --}}
            <span class="relative shrink-0" style="--d: {{ $loop->index * 0.45 }}s"><span class="social-ring sf-ring" aria-hidden="true"></span><a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $name }}" title="{{ $name }}" class="social-bob sf-a {{ $tone }}"><svg class="sf-svg" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">{!! $icon !!}</svg></a></span>
        @endforeach
    </div>
</div>
