{{--
    Yılbaşı süsü: ara sıra ekranın üstünden geyikli kızağıyla Noel Baba uçup geçer (arkasında yıldız tozu).
    Panel: Yönetim › Bölümler › "Yılbaşı süsü" (SiteSections 'xmas'). Yalnızca 1 Aralık – 6 Ocak arası; layouts/app ekler.
    Tıklamayı engellemez (pointer-events: none), ekran okuyucudan gizli, "hareketi azalt" açıksa hiç çıkmaz.
--}}
<div id="xmasSky" aria-hidden="true" class="pointer-events-none fixed inset-0 z-40 overflow-hidden" hidden>
    <div class="xmas-sleigh">
        <span class="xmas-trail"></span>
        <svg class="xmas-art" viewBox="-10 -16 320 120" overflow="visible" xmlns="http://www.w3.org/2000/svg">
            {{-- dizginler --}}
            <path d="M178 62 Q140 54 112 60 M178 66 Q120 70 52 62" fill="none" stroke="#b45309" stroke-width="1.6" />
            {{-- geyikler (öndeki kırmızı burunlu) --}}
            @foreach ([[24, true], [86, false]] as [$x, $lead])
                <g transform="translate({{ $x }} 40)">
                    <path d="M8 4 Q4 -8 -4 -10 M6 -2 Q0 -6 -2 -14 M14 4 Q16 -8 24 -12 M16 -2 Q22 -4 24 -14" fill="none" stroke="#92400e" stroke-width="2" stroke-linecap="round" />
                    <ellipse cx="34" cy="24" rx="22" ry="10" fill="#a16207" />
                    <ellipse cx="34" cy="27" rx="15" ry="5" fill="#ca8a04" opacity=".55" />
                    <path d="M16 18 Q12 10 12 6" stroke="#a16207" stroke-width="7" stroke-linecap="round" fill="none" />
                    <circle cx="11" cy="6" r="7" fill="#a16207" />
                    <circle cx="9" cy="4" r="1.4" fill="#1f2937" />
                    <circle cx="4.5" cy="8" r="{{ $lead ? 3 : 2 }}" fill="{{ $lead ? '#ef4444' : '#451a03' }}" />
                    <path class="xmas-leg-a" d="M20 31 L14 42 M28 33 L26 44" stroke="#78350f" stroke-width="3" stroke-linecap="round" />
                    <path class="xmas-leg-b" d="M42 33 L48 43 M50 30 L58 38" stroke="#78350f" stroke-width="3" stroke-linecap="round" />
                    <path d="M54 20 L60 16" stroke="#a16207" stroke-width="4" stroke-linecap="round" />
                    <path d="M22 18 Q34 24 46 18" fill="none" stroke="#dc2626" stroke-width="3" />
                    <circle cx="34" cy="22" r="2.4" fill="#facc15" />
                </g>
            @endforeach
            {{-- kızak ve Noel Baba --}}
            <g transform="translate(170 18)">
                <path d="M20 46 Q18 22 35 22 Q52 22 54 46 Z" fill="#dc2626" />
                <path d="M30 26 L24 38" stroke="#dc2626" stroke-width="7" stroke-linecap="round" />
                <circle cx="22" cy="40" r="3.6" fill="#fff" />
                <circle cx="35" cy="11" r="8" fill="#fcd9b6" />
                <path d="M26 13 Q35 34 44 13 Q40 19 35 18 Q30 19 26 13 Z" fill="#fff" />
                <circle cx="32" cy="10" r="1.2" fill="#1f2937" /><circle cx="38" cy="10" r="1.2" fill="#1f2937" />
                <circle cx="35" cy="13" r="1.6" fill="#f87171" />
                <path d="M27 5 Q30 -9 42 -6 Q47 -4 49 4 L43 4 Q41 -1 38 0 L43 5 Z" fill="#dc2626" />
                <path d="M26 6 Q35 1 44 6" fill="none" stroke="#fff" stroke-width="4.5" stroke-linecap="round" />
                <circle cx="49" cy="5" r="3.4" fill="#fff" />
                {{-- hediye çuvalı --}}
                <path d="M62 24 Q74 10 88 22 Q96 36 86 46 L62 46 Q54 36 62 24 Z" fill="#7c2d12" />
                <path d="M66 22 Q74 16 84 20" fill="none" stroke="#fbbf24" stroke-width="2" />
                <rect x="70" y="10" width="12" height="11" rx="1.5" fill="#16a34a" /><path d="M76 10 v11 M70 15.5 h12" stroke="#fde047" stroke-width="2" />
                {{-- kızak gövdesi --}}
                <path d="M2 44 Q4 34 16 34 L96 34 Q108 34 106 52 Q104 64 86 64 L22 64 Q6 64 2 44 Z" fill="#b91c1c" />
                <path d="M10 44 Q12 38 20 38 L94 38" fill="none" stroke="#fca5a5" stroke-width="2" opacity=".6" />
                <path d="M14 52 Q50 46 98 52" fill="none" stroke="#fbbf24" stroke-width="2.4" />
                <path d="M-6 74 L96 74 Q114 74 112 62" fill="none" stroke="#eab308" stroke-width="3.4" stroke-linecap="round" />
                <path d="M24 64 L22 74 M78 64 L80 74" stroke="#eab308" stroke-width="3" stroke-linecap="round" />
            </g>
        </svg>
    </div>
</div>

<style>
    #xmasSky .xmas-sleigh { position: absolute; left: 0; width: 260px; will-change: transform; transform: translateX(110vw); }
    #xmasSky .xmas-art { position: relative; display: block; width: 100%; height: auto; filter: drop-shadow(0 6px 10px rgba(15, 23, 42, .22)); }
    #xmasSky .xmas-sleigh.is-flying { animation: xmas-fly var(--xmas-dur, 11s) linear forwards; }
    #xmasSky .xmas-sleigh.is-flying .xmas-art { animation: xmas-bob 1.6s ease-in-out infinite; }
    #xmasSky .xmas-leg-a, #xmasSky .xmas-leg-b { transform-box: fill-box; transform-origin: top; animation: xmas-gallop .45s ease-in-out infinite alternate; }
    #xmasSky .xmas-leg-b { animation-delay: .22s; }
    /* yıldız tozu: kızağın arkasında sönen parıltılar */
    #xmasSky .xmas-trail { position: absolute; top: 58%; left: 100%; width: 180px; height: 14px; opacity: .9;
        background: radial-gradient(circle, #fde68a 0 1.6px, transparent 2.2px) 0 0 / 22px 14px, radial-gradient(circle, #fff 0 1.2px, transparent 1.8px) 11px 6px / 22px 14px;
        mask-image: linear-gradient(to right, #000, transparent); -webkit-mask-image: linear-gradient(to right, #000, transparent);
        animation: xmas-twinkle .5s steps(2) infinite; }
    @keyframes xmas-fly { from { transform: translateX(calc(100vw + 40px)) translateY(0) } 50% { transform: translateX(calc(50vw - 130px)) translateY(-26px) } to { transform: translateX(-320px) translateY(8px) } }
    @keyframes xmas-bob { 0%, 100% { transform: translateY(0) rotate(-2deg) } 50% { transform: translateY(-7px) rotate(1deg) } }
    @keyframes xmas-gallop { from { transform: rotate(-14deg) } to { transform: rotate(14deg) } }
    @keyframes xmas-twinkle { to { opacity: .45 } }
    @media (max-width: 640px) { #xmasSky .xmas-sleigh { width: 170px } #xmasSky .xmas-trail { width: 110px } }
    /* Arapça (sağdan sola): soldan sağa uçar */
    [dir="rtl"] #xmasSky .xmas-sleigh.is-flying { animation-name: xmas-fly-rtl } [dir="rtl"] #xmasSky .xmas-art { scale: -1 1 }
    [dir="rtl"] #xmasSky .xmas-trail { left: auto; right: 100%; mask-image: linear-gradient(to left, #000, transparent); -webkit-mask-image: linear-gradient(to left, #000, transparent) }
    @keyframes xmas-fly-rtl { from { transform: translateX(-320px) } 50% { transform: translateX(calc(50vw - 130px)) translateY(-26px) } to { transform: translateX(calc(100vw + 40px)) translateY(8px) } }
</style>

<script>
    (() => {
        const sky = document.getElementById('xmasSky');
        if (!sky || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const sleigh = sky.querySelector('.xmas-sleigh');
        const phone = matchMedia('(max-width: 640px)').matches;
        // seyrek: ilk geçiş 6–12 sn sonra, sonra bilgisayarda ~45–75 sn, telefonda ~80–120 sn arayla; sayfa başına en çok 4 kez
        let left = 4;
        const next = (min, max) => setTimeout(fly, (min + Math.random() * (max - min)) * 1000);
        function fly() {
            if (document.hidden) return next(10, 20);
            if (left-- <= 0) return;
            sky.hidden = false;
            sleigh.style.top = (8 + Math.random() * 22) + 'vh';
            sleigh.style.setProperty('--xmas-dur', (phone ? 7 : 11) + 's');
            sleigh.classList.remove('is-flying'); void sleigh.offsetWidth; sleigh.classList.add('is-flying');
            sleigh.addEventListener('animationend', (e) => { if (e.animationName.startsWith('xmas-fly')) { sky.hidden = true; phone ? next(80, 120) : next(45, 75); } }, { once: true });
        }
        next(6, 12);
    })();
</script>
