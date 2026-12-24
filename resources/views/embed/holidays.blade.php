@extends('embed.layout')

{{--
    Gömülebilir tatil listesi (/embed/holidays/{ülke}): ülkenin bir yıllık resmi (ülke geneli) tatilleri. Geçmiş tatiller
    soluk, sıradaki tatil vurgulu ve "kaç gün kaldı" üstte: ziyaretçinin tarayıcısındaki bugüne göre (hazır HTML gün boyu doğru).
--}}
@section('title', $title)

@section('style')
.next{display:none;margin:0 0 10px;padding:8px 10px;border-radius:10px;background:var(--hi);font-size:13px}
.next b{color:var(--acc)}
table{width:100%;border-collapse:collapse}
td{padding:7px 4px;border-top:1px solid var(--line);text-align:start;vertical-align:top}
tr:first-child td{border-top:0}
td.d{width:1%;white-space:nowrap;font-weight:700;padding-inline-end:12px}
td.w{width:1%;white-space:nowrap;color:var(--mut);padding-inline-end:12px}
tr.past{opacity:.5}
tr.now td{background:var(--hi)}
tr.now td.d{color:var(--acc)}
@endsection

@section('content')
<h1><span aria-hidden="true">{{ $flag }}</span> {{ $title }}</h1>
<p class="next" id="next">{{ __('holidays.next') }}: <span id="next-name"></span> · <b id="next-left"></b></p>
<table>
    <tbody>
        @foreach ($rows as $row)
            <tr data-d="{{ $row['iso'] }}" data-n="{{ $row['label'] }}">
                <td class="d num">{{ $row['date'] }}</td>
                <td class="w">{{ $row['weekday'] }}</td>
                <td>{{ $row['label'] }}@if ($row['tentative'])<span class="tag">{{ __('holidays.tentative') }}</span>@endif @if ($row['regional'])<span class="tag">{{ __('holidays.regional') }}</span>@endif</td>
            </tr>
        @endforeach
    </tbody>
</table>
@endsection

@section('script')
@php
    $words = ['today' => __('holidays.today'), 'tomorrow' => __('holidays.tomorrow'), 'in' => __('holidays.in_days')];
@endphp
<script>
(function () {
    var t = new Date(), today = Date.UTC(t.getFullYear(), t.getMonth(), t.getDate()), found = false;
    var words = {{ \Illuminate\Support\Js::from($words) }};
    document.querySelectorAll('tr[data-d]').forEach(function (row) {
        var p = row.getAttribute('data-d').split('-'), day = Date.UTC(+p[0], +p[1] - 1, +p[2]);
        if (day < today) { row.className = 'past'; return; }
        if (found) return;
        found = true;
        row.className = 'now';
        var left = Math.round((day - today) / 864e5);
        document.getElementById('next-name').textContent = row.getAttribute('data-n');
        document.getElementById('next-left').textContent = left === 0 ? words.today : left === 1 ? words.tomorrow : words.in.replace(':count', left);
        document.getElementById('next').style.display = 'block';
        // sıradaki tatil görünür yerde olsun (yılın sonlarında liste kendiliğinden aşağı kayar)
        var main = document.querySelector('main'), top = row.getBoundingClientRect().top - main.getBoundingClientRect().top;
        if (top > main.clientHeight - 60) main.scrollTop = top - 90;
    });
})();
</script>
@endsection
