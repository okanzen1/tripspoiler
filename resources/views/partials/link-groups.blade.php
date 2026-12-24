{{--
    Kısa bağlantı kutusu (App\Support\InternalLinks): başlık + gruplar. Resim yok, yalnızca metin bağlantıları (sayfa hafif kalır).
    $title: kutu başlığı · $groups: [['label' => ?string, 'links' => [[adres, metin], …], 'list' => bool (uzun başlıklar alt alta),
    'more' => [adres, metin] | null], …]. Boş grup görünmez; hiç bağlantı yoksa kutu da görünmez.
--}}
@php
    $groups = collect($groups)->filter(fn ($group) => !empty($group['links']))->values();
@endphp
@if ($groups->isNotEmpty())
    <nav aria-label="{{ $title }}" class="rounded-[24px] bg-slate-50 p-6 ring-1 ring-slate-200/70 sm:p-7">
        <h2 class="text-lg font-extrabold tracking-tight text-slate-900 sm:text-xl">{{ $title }}</h2>
        @foreach ($groups as $group)
            <div class="mt-5">
                @if (filled($group['label'] ?? null))
                    <h3 class="text-[11px] font-bold uppercase tracking-[0.18em] text-slate-400">{{ $group['label'] }}</h3>
                @endif
                @if ($group['list'] ?? false)
                    <ul class="mt-2.5 grid gap-x-8 gap-y-2 sm:grid-cols-2">
                        @foreach ($group['links'] as [$href, $text])
                            <li class="flex gap-2 text-[15px] leading-snug">
                                <span class="mt-2 size-1.5 shrink-0 rounded-full bg-[#C62E2E]" aria-hidden="true"></span>
                                <a href="{{ $href }}" class="font-semibold text-slate-700 transition hover:text-[#C62E2E]">{{ $text }}</a>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <ul class="mt-2.5 flex flex-wrap gap-2">
                        @foreach ($group['links'] as [$href, $text])
                            <li><a href="{{ $href }}" class="inline-flex items-center rounded-full bg-white px-3.5 py-1.5 text-sm font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:text-[#C62E2E] hover:ring-slate-300">{{ $text }}</a></li>
                        @endforeach
                    </ul>
                @endif
                @if (!empty($group['more']))
                    <a href="{{ $group['more'][0] }}" class="mt-3 inline-flex items-center gap-1.5 text-sm font-bold text-[#C62E2E] hover:underline">
                        {{ $group['more'][1] }}
                        <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </a>
                @endif
            </div>
        @endforeach
    </nav>
@endif
