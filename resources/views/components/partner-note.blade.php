{{-- Rezervasyon düğmelerinin yanında kısa ortaklık açıklaması (affiliate): "Bu bağlantıyla rezervasyon yaparsanız komisyon alabiliriz…"
     Yazı activity-show.affiliate_note (12 dil, ürün sayfasındakiyle aynı). Koyu zeminde: <x-partner-note dark /> --}}
@props(['dark' => false])
<p {{ $attributes->merge(['class' => 'text-[11px] leading-snug ' . ($dark ? 'text-white/55' : 'text-slate-500')]) }}>{{ __('activity-show.affiliate_note') }}</p>
