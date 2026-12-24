{{-- Hava ikonlarının çizimi sayfada bir kez (görünmez <symbol>'ler); ikonlar <x-weather-icon sprite> ile <use> eder.
     Hava durumu sayfasında yüzlerce ikon vardı, her biri tam SVG (sayfa ~950 KB). --}}
@php
    $conditions = ['clear', 'fair', 'partly', 'cloudy', 'fog', 'light_rain', 'rain', 'heavy_rain', 'thunder', 'sleet', 'snow'];
@endphp
<svg width="0" height="0" class="absolute" aria-hidden="true" focusable="false"><defs>@foreach ($conditions as $condition)<symbol id="{{ \App\Support\Weather::iconId($condition) }}" viewBox="0 0 24 24">{!! \App\Support\Weather::iconPaths($condition) !!}</symbol>@if (in_array($condition, \App\Support\Weather::NIGHT_ICONS, true))<symbol id="{{ \App\Support\Weather::iconId($condition, true) }}" viewBox="0 0 24 24">{!! \App\Support\Weather::iconPaths($condition, true) !!}</symbol>@endif @endforeach</defs></svg>
