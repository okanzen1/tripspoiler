{{-- Düğmenin yanındaki kısa bilgi: "31 Aralık'a kadar %5 indirim — otomatik uygulanır" (yalnızca kampanya varsa) --}}
@props(['activity'])
@if ($deal = $activity?->campaign())
    <p {{ $attributes->merge(['class' => 'flex items-center gap-1.5 text-xs font-semibold text-emerald-700']) }}>
        <svg class="size-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.5"/></svg>
        <span>{{ $deal->ends_at
            ? __('activity-show.deal_until', ['percent' => $deal->discount_percent ?? '', 'date' => $deal->ends_at->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'de' ? 'Do MMMM' : 'D MMMM')])
            : __('activity-show.deal_open', ['percent' => $deal->discount_percent ?? '']) }}</span>
    </p>
@endif
