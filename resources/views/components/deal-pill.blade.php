{{-- "Bilet al" düğmesindeki indirim etiketi (-%5): ürünün yayında kampanyası varsa (App\Models\Campaign::forActivity) --}}
@props(['activity'])
@if ($deal = $activity?->campaign())
    <span {{ $attributes->merge(['class' => 'shrink-0 rounded-full bg-white px-1.5 py-0.5 text-[11px] font-extrabold leading-none tabular-nums text-emerald-700 shadow-sm']) }}>
        −{{ $deal->discount_percent ? $deal->discount_percent . '%' : __('activity-show.deal_short') }}
    </span>
@endif
