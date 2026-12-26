/**
 * Eskiden her sayfaya satır içi yazılan Alpine bileşenleri ve küçük betikler. Burada bir kez paketlenir, tarayıcı
 * önbelleğe alır; HTML hafifler. Sunucudan gelen metin/adresler bileşene parametre olarak verilir (x-data="ad({...})").
 * Bu dosya Alpine.start()'tan ÖNCE yüklenir (app.js): x-data bu fonksiyonları başlarken bulmalı.
 */

// Telefon bölüm kılavuzu (components/section-nav)
// data: { items: [{k, l, i}], pages: [...], tools: [...] } — listeler x-for ile çizilir
window.sectionNav = (data) => ({
    ...data,
    // bölümün ikonu: sayfadan geldiyse (rehber konusu, blog bölüm numarası) o, yoksa section-nav-icons.js'teki sabit ikon
    navIcon(item) {
        if (!item) return '';
        return item.i ?? '<svg class="size-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (window.tsNavIcons[item.n ?? item.k] ?? '') + '</svg>';
    },
    show: false, open: false, enough: false, active: 'top', present: [], lift: 0,
    // küçültülmüş düğme (yalnızca yuvarlak ikon); seçim tarayıcıda hatırlanır
    mini: (() => { try { return localStorage.getItem('ts-nav-mini') === '1' } catch { return false } })(),
    setMini(v) { this.mini = v; this.open = false; try { localStorage.setItem('ts-nav-mini', v ? '1' : '0') } catch {} },
    init() {
        // sayfada gerçekten çizilen (boş olmayan) bölümler
        this.present = [...document.querySelectorAll('[data-nav-section]')].filter((el) => el.offsetHeight > 0).map((el) => el.dataset.navSection);
        this.enough = this.present.length >= 2;
        // kayarak gelen alt çubuk yerine oturunca düğmenin yerini yeniden hesapla
        document.querySelectorAll('[data-bottom-bar]').forEach((bar) => bar.addEventListener('transitionend', () => this.update()));
        this.update();
    },
    has(key) { return key === 'top' || this.present.includes(key) },
    update() {
        // her sayfada: üstteki banner (hero) görünürken gizli, düğmenin durduğu alt köşe banner'dan tamamen çıkınca görünür.
        // Banner = [data-dock-start] (anasayfa, aktiviteler, şehir, yorumlar) ya da sayfanın ilk bölümü;
        // ilk bölüm çok uzunsa (banner değil içerikse) beklemeden görünür
        let hero = document.querySelector('[data-dock-start]');
        if (!hero) {
            const first = document.querySelector('main section');
            hero = first && first.offsetHeight < window.innerHeight * 1.3 ? first : null;
        }
        this.show = !hero || hero.getBoundingClientRect().bottom < window.innerHeight - 110;
        let current = 'top';
        for (const el of document.querySelectorAll('[data-nav-section]')) {
            if (el.offsetHeight > 0 && el.getBoundingClientRect().top < window.innerHeight * 0.4) current = el.dataset.navSection;
        }
        this.active = current;
        // altta sabit bir çubuk varsa (ör. aktivitedeki rezervasyon çubuğu) düğme onun üstüne çıkar, üstüne binmez
        this.lift = 0;
        for (const bar of document.querySelectorAll('[data-bottom-bar]')) {
            const r = bar.getBoundingClientRect();
            if (r.height && r.top < window.innerHeight) this.lift = Math.max(this.lift, window.innerHeight - r.top);
        }
    },
    go(key) {
        this.open = false;
        const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
        if (key === 'top') { window.scrollTo({ top: 0, behavior: reduce }); return; }
        const el = document.querySelector(`[data-nav-section='${key}']`);
        const header = document.querySelector('header');
        const sticky = document.querySelector('nav[aria-label][class*=sticky]');
        const offset = (header && getComputedStyle(header).position === 'sticky' ? header.offsetHeight : 0) + (sticky?.offsetHeight ?? 0);
        if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - offset + 1, behavior: reduce });
    },
});

// Bölüm kılavuzunun listesi: kaydırma gölgeleri ve kaydırma çubuğu (components/section-nav)
window.sectionNavList = () => ({ atTop: true, atEnd: false, scrollable: false, thumbH: 0, thumbY: 0,
    edges() {
        const l = this.$refs.list;
        this.atTop = l.scrollTop < 4; this.atEnd = l.scrollTop + l.clientHeight >= l.scrollHeight - 4;
        this.scrollable = l.scrollHeight > l.clientHeight + 4;
        const track = l.clientHeight - 16;
        this.thumbH = Math.max(28, track * l.clientHeight / l.scrollHeight);
        this.thumbY = (track - this.thumbH) * (l.scrollTop / Math.max(1, l.scrollHeight - l.clientHeight));
} });

// Masaüstü yan menüsü: ne zaman görünür (partials/side-dock)
window.sideDock = () => ({
    show: false,
    update() {
        // Anasayfa: hero bitmeden az önce ([data-dock-start]); data-dock-at verilen banner: o oranda kaydırılınca (0.3 = üçte biri);
        // diğer sayfalar: sayfanın ilk bölümü (banner) üçte bir kaydırılınca — hiçbir banner'ın üstünde çıkmaz
        const hero = document.querySelector('[data-dock-start]');
        const banner = hero ?? document.querySelector('main section');
        if (!banner) { this.show = window.scrollY > 200; return; }
        const at = hero ? parseFloat(hero.dataset.dockAt) : 0.3;
        const top = banner.getBoundingClientRect().top + window.scrollY;
        this.show = window.scrollY > (at ? top + banner.offsetHeight * at : top + banner.offsetHeight - 120);
    },
});

// Çerez onayı kutusu (partials/cookie-consent)
window.cookieConsent = () => ({
        open: false,
        init() {
            this.open = !document.cookie.split('; ').some((c) => c.startsWith('ts_consent='));
            window.addEventListener('cookie-settings', () => this.open = true);
        },
        choose(value) {
            const secure = location.protocol === 'https:' ? '; Secure' : '';
            document.cookie = 'ts_consent=' + value + '; Max-Age=31536000; Path=/; SameSite=Lax' + secure;
            if (value === 'all') {
                window.tsLoadAnalytics?.();
            } else {
                // Google Analytics çerezleri (_ga, _ga_XXXX, _gid): hem bu alan adı hem üst alan adı için sil
                const host = location.hostname.replace(/^www\./, '');
                document.cookie.split('; ').map((c) => c.split('=')[0]).filter((n) => /^_ga|^_gid|^_gat/.test(n)).forEach((name) => {
                    ['', '; Domain=' + host, '; Domain=.' + host].forEach((domain) => {
                        document.cookie = name + '=; Max-Age=0; Path=/' + domain;
                    });
                });
            }
            this.open = false;
        },
});

// Arama kutusu ve sonuç penceresi (components/search-modal)
window.globalSearch = (config) => {

    return {

        open: false,
        query: '',
        results: [],
        loading: false,
        ticket: 0,
        timer: null,
        request: null,
        active: 0,
        // tam sonuç sayfası için (Enter, "Tüm sonuçlar"); yazım düzeltmesi notu
        total: 0,
        allUrl: '',
        corrected: null,
        // ok tuşlarıyla bir satır seçildiyse Enter o satırı açar; seçilmediyse tam sonuç sayfasını
        navigated: false,

        labels: config.labels,
        // pencerenin yazıları ve boşken gösterilen öneriler (resources/js/search-modal.js şablonu okur)
        t: config.t,
        sug: config.sug,

        icons: {
            hotel: '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 19V6M3 16h18v3M21 16v-3a3 3 0 0 0-3-3h-7v6"/><circle cx="7" cy="11.5" r="2"/></svg>',
            city: '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 10h.01M15 10h.01M9 14h.01M15 14h.01"/></svg>',
            attraction: '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/></svg>',
            activity: '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v1.5a2.5 2.5 0 0 0 0 5V16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-1.5a2.5 2.5 0 0 0 0-5z"/></svg>',
            blog: '<svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5a2 2 0 0 1 2-2h12v16H6a2 2 0 0 0-2 2z"/><path d="M8 7h6M8 11h4"/></svg>',
        },

        // Telefonda klavye açılınca görünür alan küçülür/kayar: panel tam o alana oturur, arama kutusu hep üstte görünür
        init() {
            const vv = window.visualViewport
            if (!vv) return
            const sync = () => {
                if (!this.open || !this.$refs.overlay) return
                this.$refs.overlay.style.setProperty('--vvh', vv.height + 'px')
                this.$refs.overlay.style.setProperty('--vvt', vv.offsetTop + 'px')
            }
            vv.addEventListener('resize', sync)
            vv.addEventListener('scroll', sync)
            this.$watch('open', (value) => value && this.$nextTick(sync))
        },

        openModal() {
            // iOS klavyeyi yalnızca dokunuşun içinde, aynı anda yapılan focus ile açar; gerçek kutu henüz gizli.
            // Önce görünmez geçici kutuya odaklan (klavye açılır), panel görününce odağı gerçek kutuya devret.
            const proxy = document.createElement('input')
            proxy.setAttribute('aria-hidden', 'true')
            proxy.setAttribute('tabindex', '-1')
            proxy.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;font-size:16px;border:0;padding:0;pointer-events:none'
            document.body.appendChild(proxy)
            proxy.focus({ preventScroll: true })

            this.open = true
            document.body.style.overflow = 'hidden'
            document.documentElement.classList.add('overlay-open')
            this.$nextTick(() => requestAnimationFrame(() => {
                this.$refs.searchInput.focus({ preventScroll: true })
                proxy.remove()
            }))
        },

        close() {
            if (!this.open) return
            this.open = false
            this.stop()
            this.query = ''
            this.results = []
            this.loading = false
            this.active = 0
            document.body.style.overflow = ''
            document.documentElement.classList.remove('overlay-open')
        },

        // Sonuçlar tür sırasına göre gruplanır; klavye için her satıra sıra numarası verilir
        groups() {
            let index = 0
            // otel aranınca oteller başta; yalnızca şehir adı yazılınca önce şehir, hemen altında oteli
            return [...(this.results[0]?.type === 'hotel' ? ['hotel', 'city'] : ['city', 'hotel']), 'attraction', 'activity', 'blog']
                .map(type => ({ type, items: this.results.filter(r => r.type === type) }))
                .filter(group => group.items.length)
                .map(group => ({ ...group, items: group.items.map(item => ({ ...item, index: index++ })) }))
        },

        // Aramaya yetecek kadar yazıldı mı: 3 harf; Çince/Japonca/Korece/Arapça gibi yazılarda 2 (东京, 런던)
        ready() {
            const q = this.query.trim()
            return q.length >= 3 || (q.length >= 2 && /[^\u0000-\u024f\s]/.test(q))
        },

        // yeterince yazınca sonuç alanı açılır; panel ortadan yukarı kayar
        expanded() {
            return this.ready()
        },

        ordered() {
            return this.groups().flatMap(group => group.items)
        },

        move(step) {
            const count = this.results.length
            if (!count) return
            this.navigated = true
            this.active = (this.active + step + count) % count
            this.$nextTick(() => this.$refs.list.querySelector(`[data-index="${this.active}"]`)?.scrollIntoView({ block: 'nearest' }))
        },

        go() {
            const item = this.ordered()[this.active]
            if (this.navigated && item) {
                window.location.href = item.url
            } else if (this.ready()) {
                window.location.href = this.resultsUrl()
            }
        },

        resultsUrl() {
            return this.allUrl || `${config.results}?q=${encodeURIComponent(this.query.trim())}`
        },

        // düzeltilmiş arama aranan şeyden farklıysa "… için sonuçlar" notu
        correctedNote() {
            const flat = (t) => String(t || '').toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i').replace(/\s+/g, ' ').trim()
            return this.corrected && flat(this.corrected) !== flat(this.query) ? this.corrected : null
        },

        // Aranan kelimeleri vurgular (metin önce kaçışlanır)
        highlight(text) {
            const safe = String(text).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c])
            // Aramayla aynı mantık: "topkapi" → "Topkapı", "bogaz" → "Boğaz" da vurgulanır
            const variants = { i: 'iıİI', ı: 'iıİI', g: 'gğĞ', ğ: 'gğĞ', s: 'sşŞ', ş: 'sşŞ', c: 'cçÇ', ç: 'cçÇ', o: 'oöÖ', ö: 'oöÖ', u: 'uüÜ', ü: 'uüÜ' }
            const words = this.query.trim().toLocaleLowerCase('tr').split(/\s+/).filter(w => w.length >= 2)
                .map(w => [...w].map(ch => variants[ch] ? `[${variants[ch]}]` : ch.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join(''))
            return words.length ? safe.replace(new RegExp(`(${words.join('|')})`, 'giu'), '<mark>$1</mark>') : safe
        },

        // Her tuşta: aynı arama daha önce yapıldıysa hemen, yoksa kısa bir bekleyişten sonra sorulur. Beklerken yazılanla başlayan
        // şehirler sayfadaki listeden (sug) hemen görünür.
        typed() {
            this.stop()
            const saved = this.ready() && this.saved(this.query.trim())
            if (saved || !this.ready()) return this.search()
            this.loading = true
            if (!this.results.length) [this.results, this.total, this.corrected] = [this.cityMatches(), 0, null]
            this.timer = setTimeout(() => this.search(), 120)
        },

        // bekleyen ve yoldaki aramayı bırakır (sunucu da boşuna cevap hazırlamasın)
        stop() {
            clearTimeout(this.timer)
            this.request?.abort()
            this.request = null
            this.ticket++
        },

        cityMatches() {
            const flat = (t) => String(t).toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/ı/g, 'i')
            const start = flat(this.query.trim())
            return config.sug.cities.filter(([name]) => flat(name).startsWith(start)).slice(0, 3)
                .map(([name, url]) => ({ type: 'city', name, subtitle: '', image: null, url: /^https?:/.test(url) ? url : config.sug.cityBase + url }))
        },

        // bu sekmede yapılan aramalar (en çok 40, 10 dakika)
        saved(query) {
            try {
                const hit = JSON.parse(sessionStorage.getItem('ts-search') || '{}')[config.search + '|' + query.toLocaleLowerCase()]
                return hit && Date.now() - hit.at < 600000 ? hit.data : null
            } catch (e) { return null }
        },
        save(query, data) {
            try {
                const all = Object.entries(JSON.parse(sessionStorage.getItem('ts-search') || '{}')).slice(-39)
                sessionStorage.setItem('ts-search', JSON.stringify({ ...Object.fromEntries(all), [config.search + '|' + query.toLocaleLowerCase()]: { at: Date.now(), data } }))
            } catch (e) { /* depolama kapalı ya da dolu: her seferinde sorulur */ }
        },

        async search() {

            const query = this.query.trim()

            if (!this.ready()) {
                this.results = []
                this.loading = false
                return
            }

            // Hızlı yazınca eski yanıt yenisinin üstüne yazmasın
            const ticket = ++this.ticket
            this.loading = true

            try {
                let data = this.saved(query)
                if (!data) {
                    this.request = new AbortController()
                    const res = await fetch(`${config.search}?q=${encodeURIComponent(query)}`, {
                        headers: { 'Accept': 'application/json' }, signal: this.request.signal,
                    })
                    data = res.ok ? await res.json() : { search: [] }
                    if (res.ok) this.save(query, data)
                }

                if (ticket === this.ticket) {
                    this.results = data.search ?? []
                    this.total = data.total ?? this.results.length
                    this.allUrl = data.all_url ?? ''
                    this.corrected = data.corrected ?? null
                    this.active = 0
                    this.navigated = false
                }
            } catch (e) {
                if (ticket === this.ticket) { this.results = []; this.total = 0 }
            } finally {
                if (ticket === this.ticket) this.loading = false
            }
        }
    }
};

// Yorum yazma penceresi (components/review-modal)
window.reviewModal = (config) => {
    return {
        open: false, success: false, loading: false, error: '',
        name: '', email: '', comment: '', rating: 0, hover: 0, website: '',
        labels: config.labels,
        // pencerenin yazıları (resources/js/review-modal.js şablonu okur)
        t: config.t,

        show() {
            Object.assign(this, { open: true, success: false, error: '', name: '', email: '', comment: '', rating: 0, hover: 0 });
            document.documentElement.classList.add('overlay-open');
            document.body.style.overflow = 'hidden';
        },
        close() {
            if (!this.open) return;
            this.open = false;
            document.documentElement.classList.remove('overlay-open');
            document.body.style.overflow = '';
        },

        async submit() {
            if (!this.rating) return this.error = config.errors.rating;
            if (this.comment.trim().length < 10) return this.error = config.errors.min;
            this.error = '';
            this.loading = true;
            try {
                const res = await fetch(config.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': config.token, Accept: 'application/json' },
                    body: JSON.stringify({
                        name: this.name, email: this.email, comment: this.comment, rating: this.rating, website: this.website,
                        source: config.source, source_id: config.sourceId,
                    }),
                });
                const data = await res.json();
                if (data.success) {
                    this.success = true;
                } else {
                    // Doğrulama hatası: ilk alan mesajı
                    this.error = Object.values(data.errors ?? {})[0]?.[0] ?? data.message ?? config.errors.wrong;
                }
            } catch (e) {
                this.error = config.errors.server;
            } finally {
                this.loading = false;
            }
        },
    };
};

// Dil değişince sayfa aynı yerde kalsın: tıklanan dil bağlantısında kaydırma konumu saklanır, yeni sayfada geri yüklenir
(() => {
    const key = 'ts-lang-scroll';
    const path = (url) => new URL(url, location.href).pathname.replace(/^\/[a-z]{2}(?=\/|$)/, '') || '/';
    document.addEventListener('click', (e) => {
        const link = e.target.closest('a[hreflang]');
        if (!link || e.metaKey || e.ctrlKey) return;
        try { sessionStorage.setItem(key, JSON.stringify({ path: path(link.href), y: window.scrollY })); } catch (err) {}
    });
    try {
        const saved = JSON.parse(sessionStorage.getItem(key) || 'null');
        sessionStorage.removeItem(key);
        if (saved && saved.path === path(location.href)) {
            if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
            const restore = () => window.scrollTo({ top: saved.y, behavior: 'instant' });
            restore();
            window.addEventListener('load', restore, { once: true });
        }
    } catch (err) {}
})();


// Partner şeridi (partials/partners-strip): sonsuz kayma için listenin ikinci kopyası burada eklenir (HTML'de bir kez yazılır).
// Kopya ekran okuyucudan gizli, sekme tuşuyla gelinmez (eskiden sunucuda yazılan ikinci kopya da böyleydi)
document.querySelectorAll('[data-partners-copy]').forEach((list) => {
    const copy = list.cloneNode(true);
    copy.removeAttribute('data-partners-copy');
    copy.setAttribute('aria-hidden', 'true');
    copy.querySelectorAll('li > *').forEach((item) => item.setAttribute('tabindex', '-1'));
    list.after(copy);
});
