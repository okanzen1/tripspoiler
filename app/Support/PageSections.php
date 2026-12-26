<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Route;

/**
 * Sayfa bölümleri (anasayfa hariç): panelde her sayfa için sıra ve aç/kapa (Setting "page_sections_{sayfa}").
 * Değer: {"order": ["reviews", …], "on": ["reviews", "partners", …]}. Kayıt yoksa DEFAULTS kullanılır.
 * Panel de aynı listeyi kullanır (tripspoiler-admin/app/Support/PageSections.php).
 * Tüm sitede kapatılan bölüm (SiteSections) burada açık olsa da görünmez.
 */
class PageSections
{
    /** Sırası değiştirilebilen içerik bölümleri */
    public const CONTENT = ['popular', 'blog', 'city_entry', 'faq', 'weather', 'time', 'hotels', 'reviews', 'social', 'steps', 'intro'];

    /** Sayfanın ana içeriği de sıralamaya girer (her zaman açık): sayfa => anahtar "main" */
    public const MAIN = ['activities', 'hotels', 'activity', 'reviews', 'post', 'shop'];

    /** Yeri sabit, sadece aç/kapa */
    public const FIXED = ['announcements', 'partners'];

    /** Panelde ayar yapılmamışsa açık olan içerik bölümleri (sırasıyla) */
    public const DEFAULTS = [
        'activities' => ['weather', 'hotels', 'reviews', 'social'],
        // Oteller: otel listesinin altında şehrin turları, yazıları, soruları, yorumlar ve sosyal medya
        'hotels' => ['popular', 'blog', 'faq', 'reviews', 'social'],
        // Aktivite detayı: bölümler o aktiviteye göre dolar (yorumları, soruları, aynı şehirdeki benzerleri)
        'activity' => ['weather', 'hotels', 'reviews', 'faq'],
        // Blog yazısı: bölümler o yazıya ve şehrine göre dolar (kendi soruları, şehrin popülerleri)
        'post' => ['weather', 'hotels', 'reviews', 'faq'],
        'blog' => ['popular', 'weather', 'hotels', 'reviews', 'social'],
        'cities' => ['popular', 'hotels', 'weather', 'time', 'blog', 'reviews'],
        'reviews' => ['social'],
        'about' => [],
        'contact' => [],
        'privacy' => [],
        'rates' => ['faq'],
        'campaigns' => ['faq', 'reviews'],
        'weather' => ['hotels', 'faq'],
        'time' => ['hotels', 'faq'],
        'plan' => ['hotels', 'faq', 'reviews'],
        // Mağaza: ürün listesi + sayfanın SSS'i ve yorumlar
        'shop' => ['faq', 'reviews'],
    ];

    /** Route adı → sayfa anahtarı */
    public const ROUTES = [
        'activities.index' => 'activities',
        'activities.city' => 'activities',
        'activities.show' => 'activity',
        'hotels.index' => 'hotels',
        'hotels.city' => 'hotels',
        'blog.index' => 'blog',
        'blog.show' => 'post',
        'cities.show' => 'cities',
        'reviews.index' => 'reviews',
        'about' => 'about',
        'contact' => 'contact',
        'privacy' => 'privacy',
        'rates' => 'rates',
        'campaigns' => 'campaigns',
        'weather' => 'weather',
        'time' => 'time',
        'plan' => 'plan',
        'shop.index' => 'shop',
    ];

    private static array $cache = [];

    /** @return array{order: list<string>, on: list<string>} */
    public static function config(string $page): array
    {
        if (isset(self::$cache[$page])) {
            return self::$cache[$page];
        }

        $saved = json_decode((string) Setting::many(["page_sections_{$page}"])["page_sections_{$page}"], true);
        $defaults = self::DEFAULTS[$page] ?? [];

        $main = in_array($page, self::MAIN, true) ? ['main'] : [];
        $guide = self::guideKeys($page);
        $order = array_values(array_intersect($saved['order'] ?? [], [...$main, ...self::CONTENT, ...$guide]));
        // Ana içerik varsayılan olarak en üstte; rehber alanları içerikten önce; listede olmayan (yeni eklenen) bölümler sona
        $order = array_values(array_unique([...(in_array('main', $order, true) ? [] : $main), ...$order, ...$guide, ...$defaults, ...self::CONTENT]));
        // Şehir blokları kayıtlı sırada yoksa eski yerlerinde (banner'ın altında, en üstte) başlar (panelle aynı kural)
        if ($page === 'cities') {
            $order = array_values(array_unique([...array_diff(self::CITY_BLOCKS, $saved['order'] ?? []), ...$order]));
        }
        $order = self::placeHotels($page, $order, $saved['order'] ?? []);
        $on = is_array($saved['on'] ?? null) ? $saved['on'] : [...$defaults, ...self::FIXED];
        // Kayıtlı sırada hiç olmayan rehber alanı yenidir: açık başlar (panelle aynı kural)
        $on = array_values(array_unique([...$on, ...array_diff($guide, $saved['order'] ?? [])]));
        // Sonradan eklenen bölüm (kayıtlı sırada yok) bu sayfanın varsayılanındaysa açık başlar (panelle aynı kural)
        if (is_array($saved['order'] ?? null)) {
            $on = array_values(array_unique([...$on, ...array_intersect($defaults, array_diff(self::CONTENT, $saved['order']))]));
        }

        return self::$cache[$page] = ['order' => $order, 'on' => array_values($on)];
    }

    /**
     * Şehirler sayfasındaki rehber alanları: "guide:{topic id}" (panelde Bölümler listesinde sıralanır).
     *
     * @return list<string>
     */
    /** Sayfaya özel içerik bölümleri (panelle aynı; görünümü resources/views/sections/{anahtar}.blade.php) */
    public const EXTRA = [
        'about' => ['about_story', 'about_how', 'about_values', 'about_cta'],
        'privacy' => ['privacy_who', 'privacy_collect', 'privacy_use', 'privacy_cookies', 'privacy_partners', 'privacy_storage', 'privacy_rights', 'privacy_changes'],
    ];

    /** Şehirler sayfasının kendi blokları (panelle aynı): Kısa bilgiler, Gezilecek yerler + pass karşılaştırması */
    public const CITY_BLOCKS = ['city_facts', 'city_places'];

    public static function guideKeys(string $page): array
    {
        if (isset(self::EXTRA[$page])) {
            return self::EXTRA[$page];
        }
        if ($page !== 'cities') {
            return [];
        }

        return [...self::CITY_BLOCKS, ...\App\Models\CityGuideTopic::orderBy('sort_order')->orderBy('id')->pluck('id')->map(fn ($id) => "guide:{$id}")->all()];
    }

    /**
     * Oteller alanı kayıtlı sırada yoksa (yeni bölüm): şehir rehberinde "Nerede kalınır"ın hemen altında, diğer
     * sayfalarda yorumların üstünde (ama ana içeriğin üstüne çıkmaz) başlar; diğer bölümlerin sırası değişmez. Hiç kayıt
     * yoksa varsayılan sıra geçerli. Panel ve site aynı kuralı kullanır.
     *
     * @param  list<string>  $order
     * @param  list<string>  $saved
     * @return list<string>
     */
    private static function placeHotels(string $page, array $order, array $saved): array
    {
        if (in_array('hotels', $saved, true) || !in_array('hotels', $order, true) || ($saved === [] && $page !== 'cities')) {
            return $order;
        }
        $order = array_values(array_diff($order, ['hotels']));
        $stay = $page === 'cities' ? array_search('guide:' . \App\Models\CityGuideTopic::where('key', 'stay')->value('id'), $order, true) : false;
        $reviews = array_search('reviews', $order, true);
        $main = array_search('main', $order, true);
        $at = max($reviews !== false ? $reviews : count($order), $main !== false ? $main + 1 : 0);
        array_splice($order, $stay !== false ? $stay + 1 : $at, 0, ['hotels']);

        return $order;
    }

    /**
     * Sayfada sırasıyla gösterilecek içerik bölümleri.
     *
     * @return list<string>
     */
    public static function content(string $page): array
    {
        $config = self::config($page);

        // Şehirle ilgisi olmayan sayfalarda şehre bağlı bölümler gösterilmez (panelle aynı kural)
        $skip = in_array($page, ['contact', 'about', 'privacy', 'reviews', 'rates', 'campaigns', 'weather', 'time', 'plan'], true) ? ['popular', 'blog', 'city_entry', 'weather', 'time'] : [];
        if ($page === 'reviews') {
            $skip[] = 'reviews'; // sayfanın kendisi yorum listesi
        }
        if ($page === 'hotels') {
            $skip[] = 'hotels'; // sayfanın kendisi oteller
        }
        if ($page === 'post') {
            $skip[] = 'blog'; // yazının altında zaten "Diğer rehberler" var
        }

        return array_values(array_filter($config['order'], fn ($key) => !in_array($key, $skip, true) && ($key === 'main' || (in_array($key, $config['on'], true) && SiteSections::enabled($key)))));
    }

    /**
     * Aktiviteler bağlantısı: aktiviteler sayfasındaysak listeye kaydırır (#activities-list), değilse sayfaya gider
     * (şehir verilirse şehrin kalıcı listesi /activities/city/…; ürünü yoksa aktiviteler sayfası).
     */
    public static function activitiesLink(?\App\Models\City $city = null): string
    {
        return in_array(Route::currentRouteName(), ['activities.index', 'activities.city'], true)
            ? '#activities-list'
            : \App\Http\Controllers\ActivityController::cityUrl($city);
    }

    /**
     * Duyuru şeridi / partner şeridi bu sayfada açık mı? Ayarı olmayan sayfalarda (anasayfa, detaylar) her zaman açık.
     */
    public static function fixedEnabled(string $key): bool
    {
        $page = self::ROUTES[Route::currentRouteName()] ?? null;

        return $page === null || in_array($key, self::config($page)['on'], true);
    }
}
