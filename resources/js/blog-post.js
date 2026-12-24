/**
 * Blog yazısı sayfası (blog/show.blade.php). Eskiden sayfanın içine satır içi yazılıyordu (~10 KB); artık pakette.
 * Başka sayfalarda hiçbir şey yapmaz (öğeler yoksa çıkar).
 */

// Blog üstündeki slider: oklar, noktalar, kaydırma (telefon) ve 6 sn'de bir kendiliğinden geçiş (üstüne gelince durur)
document.querySelectorAll('[data-hero-slider]').forEach((slider) => {
    const slides = [...slider.querySelectorAll('[data-slide]')];
    const dots = [...slider.querySelectorAll('[data-slide-dot]')];
    let index = 0, timer = null;
    const go = (next) => {
        index = (next + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            slide.classList.toggle('opacity-0', i !== index);
            i === index ? slide.removeAttribute('aria-hidden') : slide.setAttribute('aria-hidden', 'true');
        });
        dots.forEach((dot, i) => {
            dot.classList.toggle('w-6', i === index);
            dot.classList.toggle('w-2', i !== index);
            dot.classList.toggle('opacity-60', i !== index);
        });
    };
    const auto = () => {
        clearInterval(timer);
        if (!matchMedia('(prefers-reduced-motion: reduce)').matches) timer = setInterval(() => go(index + 1), 6000);
    };
    slider.querySelector('[data-slide-prev]').addEventListener('click', () => { go(index - 1); auto(); });
    slider.querySelector('[data-slide-next]').addEventListener('click', () => { go(index + 1); auto(); });
    dots.forEach((dot, i) => dot.addEventListener('click', () => { go(i); auto(); }));
    const hero = slider.parentElement;
    hero.addEventListener('mouseenter', () => clearInterval(timer));
    hero.addEventListener('mouseleave', auto);
    let startX = null;
    hero.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; }, { passive: true });
    hero.addEventListener('touchend', (e) => {
        if (startX === null) return;
        const dx = e.changedTouches[0].clientX - startX;
        if (Math.abs(dx) > 40) { go(index + (dx < 0 ? 1 : -1)); auto(); }
        startX = null;
    });
    auto();
});


document.addEventListener('DOMContentLoaded', () => {
    // yalnızca blog yazısı sayfasında (blog/show: kopyalandı bildirimi her yazıda var)
    if (!document.getElementById('copyToast')) return;
    const article = document.getElementById('articleBody');
    const progress = document.getElementById('readingProgress');
    const mobileBar = document.getElementById('mobileStickyBar');
    const desktopBar = document.getElementById('stickyCtaBar');
    const copyToast = document.getElementById('copyToast');
    const footer = document.querySelector('footer');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* okuma ilerlemesi + sabit çubuklar (footer görününce çubuklar gizlenir) */
    const onScroll = () => {
        const max = document.documentElement.scrollHeight - window.innerHeight;
        if (progress) progress.style.transform = `scaleX(${max > 0 ? Math.min(1, window.scrollY / max) : 0})`;

        const atFooter = footer && footer.getBoundingClientRect().top < window.innerHeight;
        const show = window.scrollY > 600 && !atFooter;
        mobileBar?.classList.toggle('translate-y-full', !show);
        desktopBar?.classList.toggle('translate-y-full', !show);
    };
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* içindekiler: makaledeki h2/h3 başlıklarından üretilir */
    const lists = [document.getElementById('tocList'), document.getElementById('tocListMobile')].filter(Boolean);
    const tocCard = document.getElementById('tocCard');
    const tocMobile = document.getElementById('tocMobile');
    const headings = article ? [...article.querySelectorAll('h2, h3')].filter((h) => h.textContent.trim()) : [];

    if (headings.length >= 1 && lists.length) {
        tocCard?.classList.remove('hidden');
        tocMobile?.classList.remove('hidden');

        const entries = [];

        headings.forEach((heading, index) => {
            if (!heading.id) {
                const base = heading.textContent.toLocaleLowerCase()
                    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                    .replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 60) || `bolum-${index + 1}`;
                let id = base;
                let n = 2;
                while (document.getElementById(id) && document.getElementById(id) !== heading) id = `${base}-${n++}`;
                heading.id = id;
            }

            const anchors = [];

            lists.forEach((list) => {
                const li = document.createElement('li');
                const a = document.createElement('a');
                a.href = `#${heading.id}`;
                a.textContent = heading.textContent.trim();
                a.className = '-ms-px block border-s-2 border-transparent py-1.5 ps-3 text-[13px] font-medium leading-snug text-slate-500 transition hover:border-[#C62E2E] hover:text-[#C62E2E]'
                    + (heading.tagName === 'H3' ? ' ps-6 text-[12.5px]' : '');
                a.addEventListener('click', (event) => {
                    event.preventDefault();
                    // Önce mobil içindekileri kapat: yüksekliği değişince hedefin konumu kaymasın
                    if (tocMobile?.open) tocMobile.open = false;
                    history.replaceState(null, '', `#${heading.id}`);
                    heading.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                    setActive(heading);
                });
                li.appendChild(a);
                list.appendChild(li);
                anchors.push(a);
            });

            entries.push({ heading, anchors });
        });

        // Telefonda uzun liste kısaltılır: ilk 4 başlık + "Tümünü göster (n)"
        const mobileItems = [...(document.getElementById('tocListMobile')?.children ?? [])];
        const more = document.getElementById('tocMore');
        if (more && mobileItems.length > 5) {
            let expanded = false;
            const render = () => {
                mobileItems.forEach((li, i) => li.hidden = !expanded && i >= 4);
                more.textContent = expanded ? more.dataset.less : more.dataset.more.replace(':count', mobileItems.length);
            };
            more.hidden = false;
            more.addEventListener('click', () => { expanded = !expanded; render(); });
            render();
        }

        const setActive = (current) => {
            entries.forEach(({ heading, anchors }) => {
                anchors.forEach((a) => {
                    if (heading === current) a.setAttribute('aria-current', 'true');
                    else a.removeAttribute('aria-current');
                });
            });
        };

        const spy = () => {
            let current = headings[0];
            for (const heading of headings) {
                if (heading.getBoundingClientRect().top <= 140) current = heading;
            }
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) {
                current = headings[headings.length - 1];
            }
            setActive(current);
        };

        window.addEventListener('scroll', spy, { passive: true });
        spy();

        if (location.hash) {
            let key = location.hash.slice(1);
            try {
                key = decodeURIComponent(key);
            } catch {}
            const target = headings.find((h) => h.id === key);
            if (target) {
                setActive(target);
                target.scrollIntoView({ behavior: 'instant', block: 'start' });
            }
        }
    }

    /* bağlantıyı kopyala */
    document.querySelectorAll('[data-copy-link]').forEach((button) => {
        button.addEventListener('click', async () => {
            const url = window.location.href;
            try {
                await navigator.clipboard.writeText(url);
            } catch {
                const field = document.createElement('textarea');
                field.value = url;
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
            }
            if (copyToast) {
                copyToast.classList.remove('opacity-0', 'translate-y-2');
                clearTimeout(window.__copyToast);
                window.__copyToast = setTimeout(() => copyToast.classList.add('opacity-0', 'translate-y-2'), 2200);
            }
            button.setAttribute('aria-label', copyToast?.textContent.trim());
        });
    });

});

