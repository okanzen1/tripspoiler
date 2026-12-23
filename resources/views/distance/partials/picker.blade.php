{{--
    İki şehir seçme formu (şehir karşılaştırma giriş ve çift sayfaları): /distance?from=…&to=… çift sayfasına yönlenir.
    $cities: CityPairs::cities(); $from/$to: seçili şehirler (olabilir); $dark: koyu zemin üstünde mi.
--}}
@php
    $dark ??= false;
    $selectClass = $dark
        ? 'w-full appearance-none rounded-2xl bg-white/10 py-3.5 pl-4 pr-10 text-[15px] font-semibold text-white ring-1 ring-white/20 outline-none transition focus:bg-white/15 focus:ring-2 focus:ring-white/60 [&>option]:text-slate-900'
        : 'w-full appearance-none rounded-2xl bg-white py-3.5 pl-4 pr-10 text-[15px] font-semibold text-slate-900 ring-1 ring-slate-200 outline-none transition focus:ring-2 focus:ring-[#C62E2E]/50';
@endphp
<form method="GET" action="{{ route('distance.index') }}" x-data="{ from: @js($from?->slug ?? ''), to: @js($to?->slug ?? '') }"
    class="grid gap-3 sm:grid-cols-[1fr_auto_1fr_auto] sm:items-end">
    @foreach (['from' => __('distance.from'), 'to' => __('distance.to')] as $field => $label)
        @if ($field === 'to')
            <button type="button" @click="[from, to] = [to, from]" aria-label="{{ __('distance.swap') }}" title="{{ __('distance.swap') }}"
                class="mx-auto grid size-11 place-items-center rounded-full transition sm:mb-1 {{ $dark ? 'bg-white/10 text-white ring-1 ring-white/20 hover:bg-white/20' : 'bg-slate-100 text-slate-700 hover:bg-slate-900 hover:text-white' }}">
                <svg class="size-5 rotate-90 sm:rotate-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 16H20M7 16l3-3M7 16l3 3M17 8H4m13 0-3-3m3 3-3 3" /></svg>
            </button>
        @endif
        <label class="block">
            <span class="mb-1.5 block text-xs font-bold uppercase tracking-[0.16em] {{ $dark ? 'text-white/60' : 'text-slate-500' }}">{{ $label }}</span>
            <span class="relative block">
                <select name="{{ $field }}" x-model="{{ $field }}" required class="{{ $selectClass }}">
                    <option value="" disabled>{{ __('distance.choose') }}</option>
                    @foreach ($cities as $c)
                        <option value="{{ $c->slug }}">{{ $c->name }} · {{ \App\Support\Holidays::name($c->country->code) }}</option>
                    @endforeach
                </select>
                <svg class="pointer-events-none absolute right-3.5 top-1/2 size-4 -translate-y-1/2 {{ $dark ? 'text-white/70' : 'text-slate-400' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6" /></svg>
            </span>
        </label>
    @endforeach
    <button type="submit" :disabled="!from || !to || from === to"
        class="inline-flex min-h-[52px] items-center justify-center gap-2 rounded-2xl bg-[#C62E2E] px-6 text-sm font-bold text-white shadow-lg shadow-[#C62E2E]/25 transition hover:bg-[#A82424] disabled:opacity-50">
        {{ __('distance.compare') }}
        <svg class="size-4 rtl:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg>
    </button>
</form>
