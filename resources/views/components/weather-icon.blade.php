{{-- Hava durumu ikonu (App\Support\Weather::condition): güneş sarı, bulut gri, yağmur mavi, şimşek altın, kar açık mavi.
     night: gece saatleri — açık / az bulutlu / parçalı bulutluda güneş yerine ay.
     sprite: çizim sayfada bir kez (<x-weather-icon-sprite />), burada yalnızca <use> (hava durumu sayfası: yüzlerce ikon) --}}
@props(['condition' => 'clear', 'night' => false, 'sprite' => false])

<svg {{ $attributes->merge(['class' => 'shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">@if ($sprite)<use href="#{{ \App\Support\Weather::iconId($condition, (bool) $night) }}"/>@else{!! \App\Support\Weather::iconPaths($condition, (bool) $night) !!}@endif</svg>
