{{--
    Liste kutusu (/embed/city-guides/{şehir}, /embed/things-to-do/{şehir}): başlık, 3–5 öğe (küçük resim + ad + kısa bilgi),
    altta şehrin bütün listesine bağlantı. Fiyat ve partner bağlantısı yok; bağlantılar bizim sayfalarımıza (yeni sekmede).
--}}
@extends('embed.layout')

@section('title', $title)

@section('style')
ol{list-style:none;margin:0;padding:0}
li+li{border-top:1px solid var(--line)}
.row{display:flex;gap:10px;align-items:center;padding:7px 0;color:inherit;text-decoration:none}
.row:hover .t{color:var(--acc)}
.th{flex:0 0 64px;width:64px;height:48px;border-radius:8px;overflow:hidden;background:var(--tag)}
.th img{display:block;width:100%;height:100%;object-fit:cover}
.tx{min-width:0}
.t{font-weight:700;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.m{font-size:12px;color:var(--mut)}
.more{display:inline-block;margin-top:8px;font-size:13px;font-weight:700;text-decoration:none}
.more:hover{text-decoration:underline}
[dir=rtl] .arr{display:inline-block;transform:scaleX(-1)}
@endsection

@section('content')
<h1>{{ $title }}</h1>
<ol>
@foreach ($items as $item)
<li><a class="row" href="{{ $item['url'] }}" target="_blank" rel="noopener">
<span class="th">@if ($item['image'])<img src="{{ $item['image'] }}" alt="" width="64" height="48" loading="lazy" decoding="async">@endif</span>
<span class="tx"><span class="t">{{ $item['title'] }}</span>@if ($item['meta'])<span class="m">{{ $item['meta'] }}</span>@endif</span>
</a></li>
@endforeach
</ol>
<a class="more" href="{{ $link }}" target="_blank" rel="noopener">{{ $more }} <span class="arr" aria-hidden="true">→</span></a>
@endsection
