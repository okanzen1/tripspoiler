{{-- Talebini sorgula (Mağaza sayfası): numara + e-posta birlikte doğruysa durum, ürün ve tarih; yazışma görünmez --}}
@php $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r); @endphp
<div id="status" x-data="shopStatus(@js(['url' => route('shop.status'), 'csrf' => csrf_token(), 'error' => $t('form_error')]))"
    class="relative mt-14 scroll-mt-28 overflow-hidden rounded-[28px] bg-slate-900 p-6 text-white shadow-[0_30px_80px_-45px_rgba(15,23,42,0.7)] sm:p-8">
    <div class="pointer-events-none absolute -right-24 -top-24 size-72 rounded-full bg-[radial-gradient(circle,rgba(198,46,46,0.35),transparent_65%)]" aria-hidden="true"></div>
    <div class="relative grid items-center gap-6 lg:grid-cols-12">
        <div class="flex items-center gap-4 lg:col-span-4">
            <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-[#C62E2E] text-white shadow-lg shadow-[#C62E2E]/30">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            </span>
            <div>
                <h2 class="text-xl font-extrabold tracking-[-0.02em]">{{ $t('status_title') }}</h2>
                <p class="mt-0.5 text-sm text-white/65">{{ $t('status_desc') }}</p>
            </div>
        </div>
        <form @submit.prevent="check()" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] lg:col-span-8" novalidate>
            <input type="text" x-model="ref" maxlength="20" placeholder="{{ $t('status_ref_ph') }}" aria-label="{{ $t('status_ref') }}"
                class="block w-full rounded-2xl border-0 bg-white/10 px-4 py-3.5 font-mono text-[15px] uppercase tracking-wider text-white ring-1 ring-white/15 outline-none placeholder:font-sans placeholder:normal-case placeholder:tracking-normal placeholder:text-white/45 focus:bg-white/15 focus:ring-2 focus:ring-[#FF6B6E]">
            <input type="email" x-model="email" maxlength="180" placeholder="{{ $t('status_email') }}" aria-label="{{ $t('status_email') }}"
                class="block w-full rounded-2xl border-0 bg-white/10 px-4 py-3.5 text-[15px] text-white ring-1 ring-white/15 outline-none placeholder:text-white/45 focus:bg-white/15 focus:ring-2 focus:ring-[#FF6B6E]">
            <button type="submit" :disabled="busy || !ref || !email" class="inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-2xl bg-[#C62E2E] px-6 py-3.5 text-sm font-extrabold text-white transition hover:bg-[#A82424] disabled:opacity-50">
                <span x-text="busy ? @js($t('status_checking')) : @js($t('status_btn'))">{{ $t('status_btn') }}</span>
            </button>
        </form>
    </div>
    <div x-show="result" x-cloak x-transition class="relative mt-5 rounded-2xl bg-white p-4 text-slate-900">
        <template x-if="result && result.found">
            <div>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <span class="font-mono text-sm font-bold text-slate-500" x-text="result.reference"></span>
                    <span class="rounded-full px-3 py-1 text-xs font-extrabold" :class="{ 'bg-amber-100 text-amber-800': result.status === 'new', 'bg-sky-100 text-sky-800': result.status === 'replied', 'bg-emerald-100 text-emerald-800': result.status === 'talking', 'bg-slate-200 text-slate-700': result.status === 'closed' }" x-text="result.label"></span>
                </div>
                <p class="mt-2 font-bold" x-text="result.product"></p>
                <p class="mt-1 text-sm leading-relaxed text-slate-600" x-text="result.text"></p>
                <p class="mt-1 text-xs text-slate-400" x-text="@js($t('status_sent')).replace(':date', result.date)"></p>
            </div>
        </template>
        <template x-if="result && !result.found">
            <p class="text-sm font-semibold text-red-600" x-text="result.message"></p>
        </template>
    </div>
</div>

<script>
    // Talep sorgulama: numara + e-posta (ShopRequestController@status)
    function shopStatus(config) {
        return {
            ref: '', email: '', busy: false, result: null,
            async check() {
                this.busy = true;
                try {
                    const res = await fetch(config.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': config.csrf }, body: JSON.stringify({ reference: this.ref, email: this.email }) });
                    const data = await res.json().catch(() => ({}));
                    this.result = res.ok ? data : { found: false, message: data.errors ? Object.values(data.errors).flat()[0] : config.error };
                } catch (e) {
                    this.result = { found: false, message: config.error };
                } finally {
                    this.busy = false;
                }
            },
        };
    }
</script>
