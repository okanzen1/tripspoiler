{{--
    "Paylaş / sitene ekle" düğmesi: sayfadaki gömme kodu penceresini (embed/box, 'modal' => true) açar. Pencerenin içi
    (önizleme iframe'i) yalnızca açılınca yüklenir: sayfa hafif kalır.
        @include('embed.share-button', ['dark' => true])   koyu zeminde (banner)
--}}
<button type="button" x-data @click="$dispatch('ts-embed-open')" aria-haspopup="dialog"
    @class([
        $class ?? '',
        'inline-flex items-center gap-2 rounded-full text-sm font-bold transition',
        'h-10 bg-slate-100 px-4 text-slate-800 ring-1 ring-slate-200 hover:bg-slate-900 hover:text-white' => !($dark ?? false),
        'min-h-[44px] bg-white/10 px-4 text-white ring-1 ring-white/25 backdrop-blur-md hover:bg-white hover:text-slate-900' => $dark ?? false,
    ])>
    <svg class="size-[17px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m8 7-5 5 5 5M16 7l5 5-5 5"/></svg>
    {{ __('embed.share_embed') }}
</button>
