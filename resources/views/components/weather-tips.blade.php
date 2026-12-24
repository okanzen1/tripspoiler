{{--
    "Bugün ne giysem?" önerileri (App\Support\Weather::tips), kırmızı ikonlu satırlar.
    dark: şehir sayfasındaki lacivert hava paneli; açık: hava durumu sayfası (beyaz kart içinde liste).
--}}
@props(['tips' => [], 'grid' => false, 'dark' => true])

@php
    $icons = \App\Support\Weather::TIP_ICONS;
@endphp

<ul {{ $attributes->class([$grid ? 'grid gap-3 md:grid-cols-2 xl:grid-cols-3' : ($dark ? 'space-y-3' : 'divide-y divide-[#C62E2E]/10')]) }}>
    @foreach ($tips as $tip)
        @php
            // "Yağmur bekleniyor: şemsiye…" → kalın başlık + açıklama
            $parts = \App\Support\Weather::tipParts($tip);
        @endphp
        <li @class(['flex items-center gap-4', 'rounded-2xl bg-white/[0.06] p-4 ring-1 ring-white/10 sm:p-5' => $dark, 'py-4 first:pt-2 last:pb-0' => !$dark])>
            <span @class(['grid size-12 shrink-0 place-items-center rounded-xl', 'bg-gradient-to-br from-[#FF6B6E] to-[#C62E2E] text-white shadow-[0_12px_26px_-12px_rgba(198,46,46,0.8)]' => $dark, 'bg-white text-[#C62E2E] shadow-sm ring-1 ring-[#C62E2E]/15' => !$dark])>
                <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$tip] ?? $icons['tip_mild'] !!}</svg>
            </span>
            <span class="min-w-0">
                @if (count($parts) === 2)
                    <span @class(['block text-base font-extrabold leading-snug', 'text-white sm:text-lg' => $dark, 'text-slate-900' => !$dark])>{{ $parts[0] }}</span>
                    <span @class(['mt-0.5 block text-sm leading-relaxed', 'text-white/65 sm:text-[15px]' => $dark, 'text-slate-500' => !$dark])>{{ $parts[1] }}</span>
                @else
                    <span @class(['block text-[15px] font-semibold leading-relaxed', 'text-white' => $dark, 'text-slate-800' => !$dark])>{{ $parts[0] }}</span>
                @endif
            </span>
        </li>
    @endforeach
</ul>
