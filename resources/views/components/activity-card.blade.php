@props(['activity', 'label', 'audio' => true])
{{--
    Kayan aktivite kartı (popüler aktiviteler, tur kaydırıcısı): tek işaretleme, sınıflar resources/css/app.css (.ac-…).
    Tarayıcıda çizilen kartlar (most-popular-activities, x-for) aynı sınıfları kullanır: birini değiştirirsen ötekini de değiştir.
    label: tür yazısı (Pass / Paket / Ürün); audio: sesli rehber rozeti gösterilsin mi.
--}}
<li class="ac-slot">
    <a href="{{ route('activities.show', $activity->localSlug()) }}" class="group ac">
        <div class="ac-media">
            {{-- kapak kesilmeden (object-contain), boşluk aynı resmin bulanığıyla dolar (components/cover-fit ile aynı) --}}
            @if ($cover = $activity->cover?->url('sm'))
                <img src="{{ $cover }}" alt="" aria-hidden="true" loading="lazy" decoding="async" class="ac-blur">
                <img src="{{ $cover }}" alt="{{ $activity->name }}" loading="lazy" decoding="async" class="ac-img">
            @endif
            <div class="ac-fade"></div>
            <div class="ac-badges">
                <span class="ac-type {{ $activity->type === 'pass' ? 'ac-pass' : 'ac-std' }}">{{ $label }}</span>
                @if ($audio && $activity->audio_guide)
                    <span class="ac-audio">{!! \App\Support\Icon::svg('audio', 'size-3', 'stroke-width="2.2"') !!}{{ __('most-popular-activities.audio') }}</span>
                @endif
            </div>
        </div>
        <div class="ac-body">
            @if ($activity->city)
                <p class="ac-city">{!! \App\Support\Icon::svg('pin', 'size-3.5', 'stroke-width="2"') !!}{{ $activity->city->name }}</p>
            @endif
            <h3 class="ac-title">{{ $activity->name }}</h3>
            <span class="ac-foot"><span class="text-[#C62E2E]">{{ __('most-popular-activities.cta') }}</span><span class="ac-go">{!! \App\Support\Icon::svg('arrow', 'size-4 rtl:rotate-180', 'stroke-width="2.4"') !!}</span></span>
        </div>
    </a>
</li>
