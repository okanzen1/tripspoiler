{{--
    "Sitene ekle" kutusu: aracın gömme kodu (iframe + altında sayfamıza normal, görünür bağlantı), canlı önizleme, tema seçimi
    ve kopyala düğmesi. Araç sayfalarında tek satırla eklenir, kapalı açılır (önizleme yalnızca açılınca yüklenir: her ziyaret
    sunucuya fazladan istek atmasın):
        @include('embed.box', ['type' => 'holidays', 'values' => ['country' => [$slug, $ad]]])
    /widgets sayfasında: hazır ayar (config), seçim listeleri (choices), çerçevesiz ve açık (bare); önizlemeler sırayla yüklenir.
    Yazı, şehir rehberleri ve yapılacaklar sayfalarında pencere olarak (modal): sayfada yer kaplamaz, embed/share-button açar:
        @include('embed.box', ['type' => 'guide', 'values' => ['post' => [$slug, $başlık]], 'links' => ['post' => [$slug => $adres]], 'modal' => true])
    Bağlantı metni doğal ve açıklayıcı ("İspanya resmi tatilleri"): Google'ın bağlantı kurallarına uygun, gizli bağlantı yok.
--}}
@php
    // @include üst sayfanın değişkenlerini de taşır: tatil sayfasının kendi $indexed'i (true/false) buraya liste sanılmasın
    $config ??= \App\Support\Embed::box($type, $values, is_array($indexed ?? null) ? $indexed : null, is_array($links ?? null) ? $links : []);
    $choices ??= [];
    $bare ??= false;
    foreach ($choices as $part => $list) {
        $config['labels'][$part] = collect($list)->mapWithKeys(fn ($o) => [$o[0] => $o[1]])->all();
    }
    // modal: sayfada görünmez; "Paylaş / sitene ekle" düğmesi (embed/share-button) açar, içi açılınca yüklenir
    $modal ??= false;
    $config['open'] = $bare;
    $config['queue'] = $bare;
    $partLabel = ['country' => __('embed.country'), 'city' => __('embed.city'), 'a' => __('distance.from'), 'b' => __('distance.to'), 'post' => __('embed.post'), 'activity' => __('embed.activity')];
@endphp

@once
    <script>
        // Gömme kodu kutusu (resources/views/embed/box.blade.php)
        window.tsEmbed = function (c) {
            var esc = function (s) { return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
            var indexed = c.indexed ? new Set(c.indexed) : null;
            return {
                values: Object.assign({}, c.values), theme: 'light', open: c.open, copied: false, queued: false,
                label(p) { return (c.labels[p] || {})[this.values[p]] || this.values[p]; },
                get same() { return c.type === 'distance' && this.values.a === this.values.b; },
                get title() { var self = this; return c.anchor.replace(/:(country|city|a|b|post|activity)\b/g, function (m, p) { return self.label(p); }); },
                get src() {
                    var v = this.values, path = c.type === 'distance' ? v.a + '/' + v.b : v[c.part];
                    return c.embed + '/' + c.type + '/' + encodeURIComponent(path) + '?lang=' + c.lang + (this.theme !== 'light' ? '&theme=' + this.theme : '');
                },
                get href() {
                    var v = this.values;
                    // yazı ve aktivite: bağlantı sunucuda hesaplandı (dilin adresi; tam çevrilmemişse İngilizce adres)
                    if (c.part && c.links[c.part] && c.links[c.part][v[c.part]]) return c.links[c.part][v[c.part]];
                    // şehir listeleri: yalnızca rehberi / ürünü olan şehirler seçilebilir (sayfaları Google'a açık)
                    if (c.type === 'city-guides') return c.site + '/blog/city/' + v.city;
                    if (c.type === 'things-to-do') return c.site + '/activities/city/' + v.city;
                    // bağlantı yalnızca Google'a açık sayfaya: tatilde sitede şehri olan ülkeler (diğerleri Tatil Takvimi girişine),
                    // saatte şehrin sayfası (yerel saat orada da var; /time?city= noindex)
                    if (c.type === 'holidays') return indexed && !indexed.has(v.country) ? c.site + '/holidays' : c.site + '/holidays/' + v.country;
                    if (c.type === 'time') return c.site + '/cities/' + v.city;
                    // Google'a verilen yön alfabetik; verilmeyen çift karşılaştırma giriş sayfasına bağlanır
                    var k = [v.a, v.b].sort();
                    return indexed && !indexed.has(k.join('|')) ? c.site + '/distance' : c.site + '/distance/' + k[0] + '/' + k[1];
                },
                get code() {
                    var link = '<a href="' + esc(this.href) + '">' + esc(this.title) + '</a>';
                    return '<iframe src="' + esc(this.src) + '" title="' + esc(this.title) + '" width="100%" height="' + c.height + '" style="border:0;width:100%;max-width:' + c.width + 'px" loading="lazy"></iframe>\n'
                        + '<p style="margin:4px 0 16px;font-size:13px"' + (c.rtl ? ' dir="rtl"' : '') + '>' + esc(c.credit).replace(':link', link) + '</p>';
                },
                load(url, f) {
                    if (this.same || f.dataset.src === url) return;
                    f.dataset.src = url;
                    if (f.getAttribute('src') || !c.queue) { f.src = url; return; }
                    if (this.queued) return;
                    this.queued = true;
                    // İlk önizlemeler sırayla yüklenir: sayfadaki kutular sunucuya aynı anda istek atmaz (paylaşımlı sunucu)
                    window.tsEmbedQueue = (window.tsEmbedQueue || Promise.resolve()).then(function () {
                        return new Promise(function (done) { f.onload = done; setTimeout(done, 5000); f.src = f.dataset.src; });
                    });
                },
                copy() {
                    var self = this, area = this.$refs.code;
                    var done = function () { self.copied = true; setTimeout(function () { self.copied = false; }, 2000); };
                    var fallback = function () { area.focus(); area.select(); try { document.execCommand('copy'); done(); } catch (e) {} };
                    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(this.code).then(done, fallback); else fallback();
                },
            };
        };
    </script>
@endonce

@if ($modal)
<div x-data="tsEmbed(@js($config))" x-show="open" x-cloak @ts-embed-open.window="open = true; $nextTick(() => $refs.close.focus())" @keydown.escape.window="open = false"
    @click.self="open = false" role="dialog" aria-modal="true" aria-labelledby="embed-dialog-title"
    class="fixed inset-0 z-[80] flex items-center justify-center bg-slate-950/60 p-3 sm:p-6">
    <div class="max-h-[92vh] w-full max-w-5xl overflow-y-auto rounded-3xl bg-white p-5 shadow-2xl sm:p-6">
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 id="embed-dialog-title" class="text-lg font-extrabold tracking-[-0.01em] text-slate-900">&lt;/&gt; {{ __('embed.box_title') }}</h2>
                <p class="mt-1 text-sm text-slate-600">{{ __('embed.box_text') }}</p>
            </div>
            <button type="button" x-ref="close" @click="open = false" aria-label="{{ __('embed.close') }}" class="grid size-9 shrink-0 place-items-center rounded-full bg-slate-100 text-slate-700 transition hover:bg-slate-900 hover:text-white">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
        </div>
@else
@unless ($bare)
<section class="bg-white py-10 md:py-14">
    <div class="mx-auto max-w-7xl px-4">
@endunless
        <div x-data="tsEmbed(@js($config))" @class(['rounded-3xl bg-slate-50 p-5 ring-1 ring-slate-200 sm:p-6' => !$bare])>
            @unless ($bare)
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="min-w-0 max-w-2xl">
                        <h2 class="text-lg font-extrabold tracking-[-0.01em] text-slate-900">&lt;/&gt; {{ __('embed.box_title') }}</h2>
                        <p class="mt-1 text-sm text-slate-600">{{ __('embed.box_text') }}</p>
                    </div>
                    <button type="button" @click="open = !open" :aria-expanded="open.toString()" class="shrink-0 rounded-full bg-slate-900 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#C62E2E]">{{ __('embed.get_code') }}</button>
                </div>
            @endunless

@endif
            <div @unless ($bare || $modal) x-show="open" x-cloak @endunless @class(['grid gap-6 lg:grid-cols-2', 'mt-6' => !$bare])>
                {{-- ÖNİZLEME --}}
                <div class="min-w-0">
                    <p class="mb-2 text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('embed.preview') }}</p>
                    <iframe x-effect="open && load(src, $el)" title="{{ __('embed.preview') }}" height="{{ $config['height'] }}" class="block w-full rounded-xl border-0" style="max-width: {{ $config['width'] }}px; height: {{ $config['height'] }}px" loading="lazy" x-show="!same"></iframe>
                    <p x-show="same" x-cloak class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900 ring-1 ring-amber-200">{{ __('embed.same_city') }}</p>
                </div>

                {{-- AYARLAR + KOD --}}
                <div class="min-w-0 space-y-4">
                    @if ($choices)
                        <div @class(['grid gap-3', 'sm:grid-cols-2' => count($choices) > 1])>
                            @foreach ($choices as $part => $list)
                                <label class="block min-w-0">
                                    <span class="mb-1 block text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ $partLabel[$part] ?? $part }}</span>
                                    <select x-model="values.{{ $part }}" class="w-full rounded-xl bg-white px-3 py-2.5 text-[15px] text-slate-900 ring-1 ring-slate-200 focus:outline-none focus:ring-2 focus:ring-[#C62E2E]/40">
                                        @foreach ($list as [$slug, $label, $flag])
                                            <option value="{{ $slug }}" @selected($slug === ($config['values'][$part] ?? null))>{{ $flag }} {{ $label }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    <div>
                        <span class="mb-1 block text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('embed.theme') }}</span>
                        <div class="inline-flex rounded-full bg-white p-1 ring-1 ring-slate-200" role="group" aria-label="{{ __('embed.theme') }}">
                            @foreach (['light', 'dark', 'auto'] as $t)
                                <button type="button" @click="theme = '{{ $t }}'" :aria-pressed="(theme === '{{ $t }}').toString()" :class="theme === '{{ $t }}' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:text-slate-900'" class="rounded-full px-4 py-1.5 text-sm font-semibold transition">{{ __('embed.theme_' . $t) }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <span class="mb-1 block text-xs font-bold uppercase tracking-[0.14em] text-slate-500">{{ __('embed.code') }}</span>
                        <textarea x-ref="code" :value="code" readonly rows="6" dir="ltr" spellcheck="false" aria-label="{{ __('embed.code') }}" @focus="$el.select()" class="block w-full resize-none rounded-xl bg-slate-900 p-3 font-mono text-xs leading-relaxed text-slate-100 focus:outline-none focus:ring-2 focus:ring-[#C62E2E]/50"></textarea>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" @click="copy()" :disabled="same" class="rounded-full bg-[#C62E2E] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#a82424] disabled:opacity-50">
                            <span x-show="!copied">{{ __('embed.copy') }}</span>
                            <span x-show="copied" x-cloak>✓ {{ __('embed.copied') }}</span>
                        </button>
                        <p class="text-xs text-slate-500">{{ __('embed.keep_link') }}</p>
                    </div>
                </div>
            </div>

            @unless ($bare)
                <a href="{{ route('widgets') }}" class="mt-5 inline-block text-sm font-bold text-[#C62E2E] hover:underline">{{ __('embed.all') }} →</a>
            @endunless
        </div>
@if ($modal)
</div>
@else
@unless ($bare)
    </div>
</section>
@endunless
@endif
