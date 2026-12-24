@extends('embed.layout')

{{--
    Gömülebilir şehir karşılaştırma (/embed/distance/{a}/{b}): kuş uçuşu mesafe (km / mil), yaklaşık uçuş süresi, saat farkı
    ve iki şehrin canlı saati. Saat farkı tarayıcıda hesaplanır (yaz saati geçişinde de doğru). Hesap: App\Support\CityPairs.
--}}
@section('title', $title)

@php
    $dur = fn (int $minutes) => trim((intdiv($minutes, 60) ? intdiv($minutes, 60) . ' ' . __('time.h') : '') . ($minutes % 60 ? ' ' . ($minutes % 60) . ' ' . __('time.m') : ''));
@endphp

@section('style')
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:8px}
.box{padding:9px 11px;border-radius:10px;background:var(--soft);border:1px solid var(--line)}
.lab{font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:var(--mut)}
.val{margin-top:2px;font-size:17px;font-weight:800}
.sub{font-size:12px;color:var(--mut)}
.clocks{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:8px}
.clocks .val{font-size:22px;direction:ltr;text-align:start}
[dir=rtl] .clocks .val{text-align:end}
@endsection

@section('content')
<h1><span aria-hidden="true">{{ $a['flag'] }}</span> {{ $title }} <span aria-hidden="true">{{ $b['flag'] }}</span></h1>
<div class="grid">
    <div class="box">
        <div class="lab">{{ __('distance.distance') }}</div>
        <div class="val num">{{ $km }} {{ __('distance.km') }}</div>
        <div class="sub">{{ $mi }} {{ __('distance.mi') }} · {{ __('distance.straight') }}</div>
    </div>
    <div class="box">
        <div class="lab">{{ __('distance.flight') }}</div>
        @if ($flight)
            <div class="val num">{{ __('distance.approx', ['time' => $dur($flight)]) }}</div>
            <div class="sub">{{ __('distance.flight_note') }}</div>
        @else
            <div class="sub" style="margin-top:4px">{{ __('distance.no_flight') }}</div>
        @endif
    </div>
    <div class="box">
        <div class="lab">{{ __('distance.time_diff') }}</div>
        <div class="val" id="diff" style="font-size:14px;margin-top:4px">&nbsp;</div>
    </div>
</div>
<div class="clocks">
    @foreach (['a' => $a, 'b' => $b] as $key => $city)
        <div class="box">
            <div class="lab">{{ __('distance.now_in', ['city' => $city['name']]) }}</div>
            <div class="val num" id="clock-{{ $key }}">--:--</div>
        </div>
    @endforeach
</div>
@endsection

@section('script')
@php
    $words = ['same' => __('distance.same'), 'ahead' => __('distance.ahead', ['city' => $b['name']]), 'behind' => __('distance.behind', ['city' => $b['name']]), 'h' => __('time.h'), 'm' => __('time.m')];
@endphp
<script>
(function () {
    var A = {{ \Illuminate\Support\Js::from($a['tz']) }}, B = {{ \Illuminate\Support\Js::from($b['tz']) }}, w = {{ \Illuminate\Support\Js::from($words) }};
    function parts(zone, d) {
        var o = {};
        new Intl.DateTimeFormat('en-US', { timeZone: zone, hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' })
            .formatToParts(d).forEach(function (x) { o[x.type] = +x.value; });
        return o;
    }
    function offset(zone, d) {
        var p = parts(zone, d);
        return Math.round((Date.UTC(p.year, p.month - 1, p.day, p.hour % 24, p.minute, p.second) - Math.floor(d.getTime() / 1000) * 1000) / 60000);
    }
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function span(m) { var h = Math.floor(Math.abs(m) / 60), r = Math.abs(m) % 60; return [h ? h + ' ' + w.h : '', r ? r + ' ' + w.m : ''].filter(Boolean).join(' '); }
    function tick() {
        var d = new Date(), pa = parts(A, d), pb = parts(B, d), diff = offset(B, d) - offset(A, d);
        document.getElementById('clock-a').textContent = pad(pa.hour % 24) + ':' + pad(pa.minute);
        document.getElementById('clock-b').textContent = pad(pb.hour % 24) + ':' + pad(pb.minute);
        document.getElementById('diff').textContent = diff === 0 ? w.same : (diff > 0 ? w.ahead : w.behind).replace(':diff', span(diff));
    }
    try { tick(); setInterval(tick, 1000); } catch (e) {}
})();
</script>
@endsection
