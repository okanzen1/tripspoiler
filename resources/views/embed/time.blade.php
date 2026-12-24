@extends('embed.layout')

{{--
    Gömülebilir yerel saat (/embed/time/{şehir}): şehrin canlı saati (saniyeli), tarihi, UTC farkı ve ziyaretçinin saatine göre fark.
    Saat tarayıcıda şehrin saat dilimiyle (Intl) hesaplanır: yaz saati geçişi dahil doğru, hazır HTML bayatlamaz.
--}}
@section('title', $title)

@section('style')
main{display:flex;flex-direction:column;justify-content:center;text-align:center}
.city{font-size:15px;font-weight:800}
.city .mut{font-weight:600}
.clock{margin:2px 0;font-size:44px;line-height:1.1;font-weight:800;letter-spacing:-.02em;direction:ltr}
.clock small{font-size:22px;color:var(--mut);font-weight:700}
.meta{font-size:13px}
@endsection

@section('content')
<div class="city"><span aria-hidden="true">{{ $flag }}</span> {{ $city }}@if ($country) <span class="mut">· {{ $country }}</span>@endif</div>
<div class="clock num" id="clock" aria-live="off">--:--<small>:--</small></div>
<div class="meta" id="date">&nbsp;</div>
<div class="meta mut"><span id="utc">{{ $offset }}</span> <span id="diff"></span></div>
@endsection

@section('script')
@php
    $words = ['same' => __('time.same'), 'ahead' => __('embed.ahead'), 'behind' => __('embed.behind'), 'h' => __('time.h'), 'm' => __('time.m')];
@endphp
<script>
(function () {
    var tz = {{ \Illuminate\Support\Js::from($tz) }}, lang = {{ \Illuminate\Support\Js::from($lang) }}, w = {{ \Illuminate\Support\Js::from($words) }};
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
        var d = new Date(), p = parts(tz, d);
        document.getElementById('clock').innerHTML = pad(p.hour % 24) + ':' + pad(p.minute) + '<small>:' + pad(p.second) + '</small>';
        document.getElementById('date').textContent = new Intl.DateTimeFormat(lang, { timeZone: tz, weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }).format(d);
        var off = offset(tz, d), mine = -d.getTimezoneOffset(), diff = off - mine;
        document.getElementById('utc').textContent = 'UTC' + (off < 0 ? '−' : '+') + Math.floor(Math.abs(off) / 60) + (Math.abs(off) % 60 ? ':' + pad(Math.abs(off) % 60) : '');
        document.getElementById('diff').textContent = '· ' + (diff === 0 ? w.same : (diff > 0 ? w.ahead : w.behind).replace(':diff', span(diff)));
    }
    try { tick(); setInterval(tick, 1000); } catch (e) {}
})();
</script>
@endsection
