<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Gömülebilir araçlar (başka sitelere iframe ile konan küçük kutular): tatil listesi, yerel saat, iki şehir arası mesafe;
 * içerik kutuları: rehber yazısı kartı, şehrin en iyi rehberleri, şehirde yapılacaklar, tek aktivite kartı.
 * Amaç geri bağlantı: kodu kopyalayan site iframe'in altına bizim sayfamıza normal, görünür bir bağlantı koyar.
 * Gömme adresleri dil ön eki almaz (/embed/…?lang=tr): oturum / dil yönlendirmesi çalışmaz, çerez yazılmaz, tek adres
 * bütün dillere hizmet eder; sayfalar zaten noindex (Google'a girmez, hreflang gerekmez).
 * Sayfalar: App\Http\Controllers\EmbedController; kod kutusu: resources/views/embed/box.blade.php.
 */
class Embed
{
    /** Kutu türleri: iframe yüksekliği ve en fazla genişliği (px) */
    public const TYPES = [
        'holidays' => ['height' => 440, 'width' => 640],
        'time' => ['height' => 210, 'width' => 480],
        'distance' => ['height' => 280, 'width' => 600],
        // içerik kutuları (2026-12-25): rehber yazısı, şehrin rehberleri, şehirde yapılacaklar, tek aktivite
        'guide' => ['height' => 250, 'width' => 640],
        'city-guides' => ['height' => 440, 'width' => 480],
        'things-to-do' => ['height' => 440, 'width' => 480],
        'activity' => ['height' => 250, 'width' => 640],
    ];

    /** Kutu türünün adresteki parçası (/embed/guide/{post}): kod kutusu bu adla seçilir */
    public const PARTS = [
        'holidays' => 'country',
        'time' => 'city',
        'guide' => 'post',
        'city-guides' => 'city',
        'things-to-do' => 'city',
        'activity' => 'activity',
    ];

    public const THEMES = ['light', 'dark', 'auto'];

    /** @return list<string> sitenin dilleri */
    public static function langs(): array
    {
        return array_keys(config('laravellocalization.supportedLocales', ['en' => []]));
    }

    /**
     * Adresteki ?lang= ve ?theme= (bilinmeyen değer varsayılana döner: önbellekte sınırsız kopya oluşmasın).
     *
     * @return array{0: string, 1: string}
     */
    public static function options(Request $request): array
    {
        $lang = (string) $request->query('lang', 'en');
        $theme = (string) $request->query('theme', 'light');

        return [
            in_array($lang, self::langs(), true) ? $lang : 'en',
            in_array($theme, self::THEMES, true) ? $theme : 'light',
        ];
    }

    public static function dir(string $lang): string
    {
        $script = config("laravellocalization.supportedLocales.{$lang}.script");

        return in_array($script, ['Arab', 'Hebr', 'Thaa', 'Syrc', 'Nkoo'], true) ? 'rtl' : 'ltr';
    }

    /** Sitenin o dildeki adresi: /tr/holidays/spain */
    public static function site(string $lang, string $path = ''): string
    {
        return url('/' . $lang . ($path === '' ? '' : '/' . ltrim($path, '/')));
    }

    /**
     * Yazının o dildeki adresi; yazı o dile tam çevrilmemişse (sayfası noindex) İngilizce adresi: gömme kodunun altındaki
     * bağlantı yalnızca Google'a açık sayfaya gider (App\Support\Translated).
     */
    public static function postUrl(\App\Models\Blog $blog, string $lang): string
    {
        return Translated::isComplete($blog, $lang)
            ? self::site($lang, 'blog/' . $blog->localSlug($lang))
            : self::site('en', 'blog/' . $blog->slug);
    }

    /** Aktivitenin o dildeki adresi (tam çevrilmemişse İngilizce adresi) */
    public static function activityUrl(\App\Models\Activity $activity, string $lang): string
    {
        return Translated::isComplete($activity, $lang)
            ? self::site($lang, 'activities/' . $activity->localSlug($lang))
            : self::site('en', 'activities/' . $activity->slug);
    }

    /**
     * Kod altındaki bağlantının metni: bağlantı hangi dildeki sayfaya gidiyorsa o dildeki başlık (İngilizce sayfaya
     * Türkçe başlıkla bağlantı verilmez).
     */
    public static function postTitle(\App\Models\Blog $blog, string $lang): string
    {
        return (string) $blog->getTranslation('title', Translated::isComplete($blog, $lang) ? $lang : 'en');
    }

    public static function activityTitle(\App\Models\Activity $activity, string $lang): string
    {
        return (string) $activity->getTranslation('name', Translated::isComplete($activity, $lang) ? $lang : 'en');
    }

    /** HTML'den kısa düz metin (paragraflar boşlukla ayrılır) */
    public static function plain(?string $html, int $limit): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<[^>]+>/', ' $0', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), $limit);
    }

    /** Tarihin dile uygun kısa hali (ör. "1 Oca", "Jan 1", "1月1日"): PHP intl'in kalıbı */
    public static function date(\DateTimeInterface $date, string $lang, string $skeleton): string
    {
        if (!class_exists(\IntlDatePatternGenerator::class)) {
            return $date->format($skeleton === 'EEE' ? 'D' : 'j M');
        }
        $pattern = (new \IntlDatePatternGenerator($lang))->getBestPattern($skeleton);
        $formatter = new \IntlDateFormatter($lang, \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'UTC', null, $pattern);

        return (string) $formatter->format(new \DateTimeImmutable($date->format('Y-m-d'), new \DateTimeZone('UTC')));
    }

    public static function number(float $n, string $lang): string
    {
        return class_exists(\NumberFormatter::class) ? (string) (new \NumberFormatter($lang, \NumberFormatter::DECIMAL))->format(round($n)) : number_format($n);
    }

    /**
     * Kod kutusunun (embed/box) ayarları: kutu türü, seçili değerler ve adları, adres kalıpları, sayfanın dilindeki metinler.
     *
     * @param  array<string, array{0: string, 1: string}>  $values  parça adı => [slug, ad] (holidays: country; time: city; distance: a, b)
     * @param  list<string>|null  $indexed  distance: Google'a verilen çiftler ("a|b"); null = kontrol yok
     * @param  array<string, array<string, string>>  $links  parça adı => [slug => bağlantı]: yazı ve aktivitede kod altındaki
     *                                                        bağlantı sunucuda hesaplanır (dile göre adres, çeviri kuralı)
     */
    public static function box(string $type, array $values, ?array $indexed = null, array $links = []): array
    {
        $lang = app()->getLocale();
        // tatil: Google'a açık ülke sayfaları (Holidays::isIndexed); kod altındaki bağlantı yalnızca onlara gider
        if ($type === 'holidays' && $indexed === null) {
            $ours = Holidays::ourCountryCodes();
            $indexed = Holidays::countries()->filter(fn ($c) => in_array($c->code, $ours, true))->pluck('slug')->values()->all();
        }

        return [
            'type' => $type,
            'values' => array_map(fn ($v) => $v[0], $values),
            'labels' => array_map(fn ($v) => [$v[0] => $v[1]], $values),
            'embed' => url('/embed'),
            'site' => self::site($lang),
            'lang' => $lang,
            'rtl' => self::dir($lang) === 'rtl',
            'height' => self::TYPES[$type]['height'],
            'width' => self::TYPES[$type]['width'],
            'anchor' => __('embed.anchor_' . str_replace('-', '_', $type)),
            'credit' => __('embed.credit'),
            'indexed' => $indexed,
            'part' => self::PARTS[$type] ?? null,
            'links' => (object) $links,
        ];
    }
}
