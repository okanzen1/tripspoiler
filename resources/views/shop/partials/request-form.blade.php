{{--
    Talep formu (ürün sayfası, sağ kutu): ad, e-posta, ülke, telefon (isteğe bağlı), ürüne göre adet / beden / renk /
    ölçüler, mesaj ve onay kutucuğu. Sayfa yenilenmeden gönderilir (ShopRequestController@store); sonunda talep numarası.
    Spam: gizli tuzak alanı, sayfadaki program ve açılış zamanı (en az 3 sn).
--}}
@php
    $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r);
    $fields = $product->requestFields();
    $input = 'block w-full rounded-xl border-0 bg-slate-50 px-3.5 py-3 text-[15px] text-slate-900 ring-1 ring-slate-200 outline-none transition placeholder:text-slate-400 focus:bg-white focus:ring-2 focus:ring-slate-900';
    $label = 'mb-1.5 block text-xs font-bold text-slate-700';
    $config = ['url' => route('shop.request', $product->slug), 'csrf' => csrf_token(), 'error' => $t('form_error')];
@endphp

<div x-data="shopRequest(@js($config))" class="mt-5">
    {{-- Gönderildi: talep numarası --}}
    <div x-show="reference" x-cloak x-transition class="rounded-2xl bg-emerald-50 p-5 text-center ring-1 ring-emerald-200">
        <span class="mx-auto grid size-12 place-items-center rounded-full bg-emerald-500 text-white">
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
        </span>
        <p class="mt-3 text-lg font-extrabold text-slate-900">{{ $t('form_sent_title') }}</p>
        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $t('form_sent_text', ['seller' => $product->seller?->name]) }}</p>
        <p class="mt-4 text-[11px] font-bold uppercase tracking-[0.16em] text-slate-500">{{ $t('form_reference') }}</p>
        <p class="mt-1 font-mono text-2xl font-extrabold tracking-wider text-slate-900" x-text="reference"></p>
        <p class="mt-3 text-xs leading-relaxed text-slate-500">{!! $t('form_sent_status', ['link' => '<a href="' . route('shop.index') . '#status" class="font-semibold text-[#C62E2E] underline">' . e($t('status_title')) . '</a>']) !!}</p>
    </div>

    <form x-show="!reference" @submit.prevent="send($el)" novalidate class="space-y-3.5">
        <input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">
        <input type="hidden" name="ts" value="{{ encrypt(now()->timestamp) }}">
        <input type="hidden" name="human" :value="'1'">

        <div class="grid gap-3.5 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2">
            <label class="block">
                <span class="{{ $label }}">{{ $t('form_name') }}</span>
                <input type="text" name="name" required maxlength="80" autocomplete="name" class="{{ $input }}">
            </label>
            <label class="block">
                <span class="{{ $label }}">{{ $t('form_email') }}</span>
                <input type="email" name="email" required maxlength="180" autocomplete="email" class="{{ $input }}">
            </label>
            <label class="block">
                <span class="{{ $label }}">{{ $t('form_country') }}</span>
                <input type="text" name="country" required maxlength="60" autocomplete="country-name" class="{{ $input }}">
            </label>
            <label class="block">
                <span class="{{ $label }}">{{ $t('form_phone') }} <span class="font-medium text-slate-400">({{ $t('form_optional') }})</span></span>
                <input type="tel" name="phone" maxlength="40" autocomplete="tel" class="{{ $input }}">
            </label>
        </div>

        @if (array_intersect(['quantity', 'size', 'color'], $fields))
            <div class="grid grid-cols-3 gap-3">
                @if (in_array('quantity', $fields, true))
                    <label class="block">
                        <span class="{{ $label }}">{{ $t('form_quantity') }}</span>
                        <input type="number" name="quantity" value="1" min="1" max="999" required class="{{ $input }}">
                    </label>
                @endif
                @if (in_array('size', $fields, true))
                    <label class="block">
                        <span class="{{ $label }}">{{ $t('form_size') }}</span>
                        <input type="text" name="size" maxlength="40" class="{{ $input }}">
                    </label>
                @endif
                @if (in_array('color', $fields, true))
                    <label class="block">
                        <span class="{{ $label }}">{{ $t('form_color') }}</span>
                        <input type="text" name="color" maxlength="40" class="{{ $input }}">
                    </label>
                @endif
            </div>
        @endif

        @if (in_array('measurements', $fields, true))
            <label class="block">
                <span class="{{ $label }}">{{ $t('form_measurements') }}</span>
                <textarea name="measurements" rows="2" maxlength="400" placeholder="{{ $t('form_measurements_ph') }}" class="{{ $input }} resize-y"></textarea>
            </label>
        @endif

        <label class="block">
            <span class="{{ $label }}">{{ $t('form_message') }} <span class="font-medium text-slate-400">({{ $t('form_optional') }})</span></span>
            <textarea name="message" rows="3" maxlength="2000" placeholder="{{ $t('form_message_ph') }}" class="{{ $input }} resize-y"></textarea>
        </label>

        <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-slate-50 p-3.5 text-xs leading-relaxed text-slate-600 ring-1 ring-slate-200">
            <input type="checkbox" name="consent" value="1" required class="mt-0.5 size-4 shrink-0 accent-[#C62E2E]">
            <span>{!! $t('form_consent', ['seller' => e($product->seller?->name), 'privacy' => '<a href="' . route('privacy') . '" target="_blank" class="font-semibold underline">' . e(__('footer.privacy')) . '</a>']) !!}</span>
        </label>

        <p x-show="error" x-cloak x-text="error" class="rounded-xl bg-red-50 px-3.5 py-2.5 text-sm font-medium text-red-700 ring-1 ring-red-200" role="alert"></p>

        <button type="submit" :disabled="busy"
            class="group flex w-full items-center justify-center gap-2 rounded-2xl bg-[#C62E2E] px-6 py-4 text-base font-bold text-white shadow-[0_14px_30px_-12px_rgba(198,46,46,0.8)] transition hover:bg-[#A82424] active:scale-[0.99] disabled:opacity-60">
            <span x-text="busy ? @js($t('form_sending')) : @js($t('send_request'))">{{ $t('send_request') }}</span>
            <svg class="size-5 transition group-hover:translate-x-0.5 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13M22 2l-7 20-4-9-9-4 20-7Z"/></svg>
        </button>
    </form>
</div>

<script>
    // Talep gönderimi (ShopRequestController@store): sayfa yenilenmez, sonunda talep numarası
    function shopRequest(config) {
        return {
            busy: false,
            error: '',
            reference: '',
            async send(form) {
                this.error = '';
                if (!form.reportValidity()) return;
                this.busy = true;
                try {
                    const res = await fetch(config.url, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf }, body: new FormData(form) });
                    const data = await res.json().catch(() => ({}));
                    if (res.ok && data.ok) {
                        this.reference = data.reference;
                        this.$el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    } else {
                        this.error = data.errors ? Object.values(data.errors).flat()[0] : (res.status === 429 ? config.error : (data.message || config.error));
                    }
                } catch (e) {
                    this.error = config.error;
                } finally {
                    this.busy = false;
                }
            },
        };
    }
</script>
