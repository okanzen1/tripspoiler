{{--
    Gömülebilir araçların ortak iskeleti (başka sitede iframe içinde açılır): sitenin başlığı / altlığı, analitik, çerez yok;
    CSS satır içi, açık / koyu / otomatik (ziyaretçinin cihazına göre) tema. Gövde iframe'in tamamını kaplar, uzun liste
    kendi içinde kayar. Altta "Powered by TripSpoiler" bağlantısı yeni sekmede açılır. noindex: Google'a girmez.
--}}
<!doctype html>
<html lang="{{ $lang }}" dir="{{ $dir }}" class="t-{{ $theme }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, follow">
<title>@yield('title') · TripSpoiler</title>
<style>
:root{--bg:#fff;--fg:#0f172a;--mut:#64748b;--line:#e2e8f0;--soft:#f8fafc;--acc:#c62e2e;--hi:#fef2f2;--tag:#f1f5f9;color-scheme:light}
.t-dark{--bg:#0f172a;--fg:#f1f5f9;--mut:#94a3b8;--line:#1e293b;--soft:#162033;--acc:#f87171;--hi:#3a1d25;--tag:#1e293b;color-scheme:dark}
@media (prefers-color-scheme:dark){.t-auto{--bg:#0f172a;--fg:#f1f5f9;--mut:#94a3b8;--line:#1e293b;--soft:#162033;--acc:#f87171;--hi:#3a1d25;--tag:#1e293b;color-scheme:dark}}
*{box-sizing:border-box}
html,body{margin:0;height:100%}
body{display:flex;flex-direction:column;min-width:0;overflow:hidden;border:1px solid var(--line);border-radius:12px;background:var(--bg);color:var(--fg);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans","Noto Sans Arabic","Hiragino Sans","Microsoft YaHei",Arial,sans-serif;-webkit-text-size-adjust:100%}
main{flex:1;min-height:0;overflow:auto;padding:14px 16px}
h1{margin:0 0 10px;font-size:16px;line-height:1.3;font-weight:800}
a{color:var(--acc)}
.mut{color:var(--mut)}
.tag{display:inline-block;margin-inline-start:6px;padding:1px 7px;border-radius:99px;background:var(--tag);color:var(--mut);font-size:11px;font-weight:700;white-space:nowrap}
footer{display:flex;justify-content:flex-end;align-items:center;gap:8px;padding:7px 14px;border-top:1px solid var(--line);background:var(--soft);font-size:12px}
footer a{color:var(--mut);text-decoration:none;font-weight:600}
footer a:hover{color:var(--acc);text-decoration:underline}
footer b{color:var(--acc)}
.num{font-variant-numeric:tabular-nums}
@yield('style')
</style>
</head>
<body>
<main>
@yield('content')
</main>
<footer><a href="{{ $link }}" target="_blank" rel="noopener">{!! __('embed.powered', ['brand' => '<b>TripSpoiler</b>']) !!}</a></footer>
@yield('script')
</body>
</html>
