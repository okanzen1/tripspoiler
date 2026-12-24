/**
 * Şehir seçicileri ve blog listesi araması (eskiden sayfaya satır içi yazılan Alpine kodları).
 * "Her dilde ad" arama metinleri artık sayfada değil: seçici açılınca / arama kutusuna yazılınca küçük bir JSON bir kez iner
 * (App\Http\Controllers\SearchIndexController, /si/…). Gelene kadar arama görünen yazıyla (ad, ülke, başlık) çalışır.
 * Bu dosya Alpine.start()'tan ÖNCE yüklenir (app.js).
 */

// Arama metinleri: adres başına tek istek (aynı sayfada iki seçici olsa da)
const indexes = {};
const loadIndex = (url) => {
    if (!url) return Promise.resolve({});
    indexes[url] ??= fetch(url, { credentials: 'omit' }).then((r) => (r.ok ? r.json() : {})).catch(() => {
        delete indexes[url];
        return {};
    });
    return indexes[url];
};

// eski satır içi kodlardaki normalleştirmeler (birebir)
const normCity = (t) => String(t).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i');
const normBlog = (t) => String(t).toLocaleLowerCase('tr').replace(/ı/g, 'i').normalize('NFD').replace(/[̀-ͯ]/g, '');
// arama metni gelmeden önce: görünen ad (olduğu gibi + aksansız)
const plain = (t) => { const s = String(t).replace(/\s+/g, ' ').trim(); return s.toLowerCase() + ' ' + normCity(s); };

/**
 * Büyük şehir seçici (blog, aktiviteler: components/city-select). Şehirler sayfadaki kısa JSON'dan:
 * [adres sonu, ad, ülke, bayrak kodu]; adres = cfg.u + adres sonu, bayrak = cfg.f + kod + '.svg'.
 * cfg: { u, f, c: seçili şehrin adres sonu, e: şehir değişirken gönderilecek olay (yoksa null), x: arama metinleri adresi }
 */
window.citySelect = (cfg) => ({
    open: false, q: '', i: 0, items: [],
    get list() { const t = this.q.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ı/g, 'i'); return t ? this.items.filter(c => c.search.includes(t)) : this.items },
    init() {
        try {
            this.items = JSON.parse(this.$refs.cities.textContent).map(([s, name, country, flag]) => ({
                name, country, flag: flag ? cfg.f + flag + '.svg' : null, url: cfg.u + s, current: s === cfg.c, search: plain(name + ' ' + country), s,
            }));
        } catch (e) {}
        const vv = window.visualViewport;
        if (!vv) return;
        const sync = () => {
            if (!this.open || !this.$refs.mobileOverlay) return;
            this.$refs.mobileOverlay.style.setProperty('--vvh', vv.height + 'px');
            this.$refs.mobileOverlay.style.setProperty('--vvt', vv.offsetTop + 'px');
        };
        vv.addEventListener('resize', sync);
        vv.addEventListener('scroll', sync);
        this.$watch('open', (value) => value && this.$nextTick(sync));
    },
    // her dildeki adlar: seçici ilk açılınca (ya da düğmenin üstüne gelince) iner
    load() {
        loadIndex(cfg.x).then((index) => this.items.forEach((c) => { if (index[c.s]) c.search = index[c.s] }));
    },
    show() {
        this.open = true; this.q = ''; this.i = 0;
        this.load();
        if ('picker' in this.$data) this.$data.picker = true;
        document.body.classList.add('max-sm:overflow-hidden');
        document.documentElement.classList.add('sheet-open', 'overlay-open');
        this.$nextTick(() => {
            if (matchMedia('(min-width: 640px)').matches) this.$refs.dq?.focus({ preventScroll: true });
        });
    },
    hide() {
        this.open = false;
        if ('picker' in this.$data) this.$data.picker = false;
        document.body.classList.remove('max-sm:overflow-hidden');
        document.documentElement.classList.remove('sheet-open', 'overlay-open');
    },
    go(c) { if (!c) return; if (c.current) return this.hide(); if (cfg.e) this.$dispatch(cfg.e); window.location.href = c.url },
});

/**
 * Koyu banner'daki açılır şehir listesi (şehir sayfası). Şehirler sayfada gerçek bağlantı (<a href data-c="adres sonu">):
 * arama yalnızca gizler / gösterir. x: arama metinleri adresi.
 */
window.cityPicker = (x) => ({
    open: false, q: '', none: false, index: null,
    norm: normCity,
    load() {
        if (this.index) return;
        loadIndex(x).then((index) => { this.index = index });
    },
    // arama: eşleşmeyen şehir gizlenir; hiçbiri kalmazsa "şehir yok" yazısı
    filter() {
        const t = this.q ? this.norm(this.q) : '';
        let any = false;
        this.$refs.items.querySelectorAll('a[data-c]').forEach((a) => {
            const s = (this.index && this.index[a.dataset.c]) || (a._s ??= plain(a.textContent));
            const on = !t || s.includes(t);
            a.style.display = on ? '' : 'none';
            any ||= on;
        });
        this.none = !!t && !any;
    },
});

/**
 * Blog listesi: etiket süzgeci + arama (blog/index). Kartlar sunucuda; arama metinleri arama kutusuna gelinince iner.
 * x: arama metinleri adresi (yazı no => metin)
 */
window.blogList = (x) => ({
    tab: '', tag: '', query: '', q: '', loading: false, timer: null, queue: [], ready: 0, loaded: false,
    // Filtre değişince kısa bir yükleniyor (iskelet kartlar), sonra kartlar sırayla belirir
    apply(fn, ms = 420) {
        this.loading = true;
        this.queue.push(fn);
        clearTimeout(this.timer);
        this.timer = setTimeout(() => { this.queue.splice(0).forEach(f => f()); this.loading = false; this.$nextTick(() => this.reveal()) }, ms);
    },
    pick(t, el) {
        // seçilen etiket şeritte görünür yere kayar (kesik kalmasın)
        el?.scrollIntoView({ inline: 'nearest', block: 'nearest', behavior: 'smooth' });
        if (t === this.tab) return; this.tab = t; this.apply(() => this.tag = t);
    },
    reveal() {
        [...this.$refs.grid.children].filter(el => this.match(el)).forEach((el, i) => {
            el.classList.remove('card-in'); void el.offsetWidth;
            el.style.setProperty('--d', Math.min(i, 11) * 45 + 'ms');
            el.classList.add('card-in');
        });
    },
    load() {
        if (this.loaded) return;
        this.loaded = true;
        loadIndex(x).then((index) => {
            [...this.$refs.grid.children].forEach((el) => { if (index[el.dataset.id]) el.dataset.search = this.norm(index[el.dataset.id]) });
            this.ready++;
        });
    },
    norm: normBlog,
    match(el) {
        this.ready; // arama metinleri gelince süzgeç yeniden çalışsın
        const words = this.norm(this.q).split(/\s+/).filter(Boolean);
        if (this.tag && !el.dataset.tags.split('|').includes(this.tag)) return false;
        if (!words.length) return true;
        const text = el.dataset.search ?? (el._s ??= this.norm(el.textContent + ' ' + el.dataset.tags.replace(/\|/g, ' ')));
        return words.every(w => text.includes(w));
    },
    get shown() { return [...this.$refs.grid.children].filter(el => this.match(el)).length },
});
