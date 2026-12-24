{{--
    İçerik kartı (/embed/guide/{yazı} ve /embed/activity/{ürün}): solda resim (bizim medya adresimiz, tembel yüklenir, boyutlu),
    sağda başlık, kısa özet ve sayfamıza bağlantı. Fiyat ve partner (satın alma) bağlantısı yok: bağlantılar yalnızca bizim
    sayfamıza (yeni sekmede). Dar kutuda resim gizlenir.
--}}
@extends('embed.layout')

@section('title', $title)

@section('style')
main{display:flex;gap:14px;align-items:flex-start}
.img{flex:0 0 38%;max-width:220px;aspect-ratio:4/3;border-radius:10px;overflow:hidden;background:var(--tag)}
.img img{display:block;width:100%;height:100%;object-fit:cover}
.body{flex:1;min-width:0;display:flex;flex-direction:column;align-self:stretch}
.kick{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--mut);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
h1{margin:3px 0 6px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
h1 a{color:inherit;text-decoration:none}
h1 a:hover{color:var(--acc)}
.ex{margin:0;color:var(--mut);font-size:13px;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}
.go{margin-top:auto;padding-top:8px;font-size:13px;font-weight:700;text-decoration:none}
.go:hover{text-decoration:underline}
[dir=rtl] .arr{display:inline-block;transform:scaleX(-1)}
@media (max-width:340px){.img{display:none}}
@endsection

@section('content')
@if ($image)
<a class="img" href="{{ $link }}" target="_blank" rel="noopener" tabindex="-1" aria-hidden="true"><img src="{{ $image }}" alt="" width="220" height="165" loading="lazy" decoding="async"></a>
@endif
<div class="body">
    <div class="kick">{{ implode(' · ', array_filter([$city ?? null, $kicker ?? null])) }}</div>
    <h1><a href="{{ $link }}" target="_blank" rel="noopener">{{ $title }}</a></h1>
    @if ($excerpt)<p class="ex">{{ $excerpt }}</p>@endif
    <a class="go" href="{{ $link }}" target="_blank" rel="noopener">{{ $cta }} <span class="arr" aria-hidden="true">→</span></a>
</div>
@endsection
