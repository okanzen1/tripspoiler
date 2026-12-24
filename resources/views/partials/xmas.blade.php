{{--
    Yılbaşı süsü: ara sıra ekranın üstünden geyikli kızağıyla Noel Baba uçup geçer (arkasında yıldız tozu).
    Panel: Yönetim › Bölümler › "Yılbaşı süsü" (SiteSections 'xmas'). Yalnızca 1 Aralık – 6 Ocak arası; layouts/app ekler.
    Tıklamayı engellemez (pointer-events: none), ekran okuyucudan gizli, "hareketi azalt" açıksa hiç çıkmaz.
    Sayfaya yalnızca boş yer tutucu yazılır; kızak resmi, stili ve uçuş kodu resources/js/xmas.js'te (ayrı parça,
    sadece bu yer tutucu varken iner).
--}}
<div id="xmasSky" aria-hidden="true" class="pointer-events-none fixed inset-0 z-40 overflow-hidden" hidden></div>
