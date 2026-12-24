<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\CityGuide;
use App\Models\CityGuideSection;
use App\Models\ShopProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Bir kayıt bir dile GERÇEKTEN çevrilmiş mi? (2026-12-25, çok dilli SEO)
 *
 * Çevirisi olmayan alan sitede İngilizcesiyle görünür (spatie fallback_locale = en). Böyle bir /de/… sayfası
 * İngilizce sayfanın kopyasıdır: Yandex 156 aynı başlık / 154 aynı açıklama bildirdi, Google kopya ve zayıf sayfa sayar.
 * Kural: kayıt o dilde "tam" değilse sayfası noindex, follow + canonical İngilizce adres; hreflang listesinde ve o dilin
 * site haritasında yer almaz. İngilizce her zaman tamdır.
 *
 * "Tam" = İngilizcede dolu olan her alan bu dilde de dolu VE ana metinler (gövde, özet, SEO başlığı/açıklaması)
 * İngilizcenin aynısı değil VE gövdenin paragraflarının çeyreğinden fazlası İngilizceden kalmamış (yarım çeviri)
 * VE Latin olmayan dillerde (ar, ru, ja, zh, ko) gövde metninin yarıdan fazlası Latin harfi değil.
 * Kısa metinler (25 karakterden kısa: yer / ürün adı, "Colosseum Tickets") İngilizceyle aynı olabilir.
 */
class Translated
{
    /**
     * Tür → [zorunlu alanlar (İngilizcesi doluysa), İngilizceyle aynı olamayacak alanlar, gövde (HTML) alanları].
     * SSS'ler ve etiketler sayılmaz (sayfanın ana metni değil).
     */
    public const RULES = [
        Blog::class => [
            'required' => ['title', 'excerpt', 'content', 'meta_title', 'meta_description'],
            'distinct' => ['title', 'excerpt', 'content', 'meta_title', 'meta_description'],
            'body' => ['content'],
        ],
        Activity::class => [
            'required' => ['name', 'description', 'meta_title', 'meta_description', 'highlights', 'included', 'excluded', 'meeting_point', 'important_info', 'cancellation'],
            'distinct' => ['description', 'meta_title', 'meta_description', 'highlights'],
            'body' => ['description'],
        ],
        Attraction::class => [
            'required' => ['name', 'summary', 'content', 'meta_title', 'meta_description', 'opening_hours', 'closed_days', 'getting_there', 'dress_code', 'good_to_know'],
            'distinct' => ['summary', 'content', 'meta_title', 'meta_description', 'getting_there', 'good_to_know'],
            'body' => ['content'],
        ],
        ShopProduct::class => [
            'required' => ['name', 'description', 'highlights', 'features', 'sizing', 'shipping', 'meta_title', 'meta_description'],
            'distinct' => ['description', 'meta_title', 'meta_description'],
            'body' => ['description'],
        ],
        // Şehir sayfasının üst başlığı/açıklaması (sayfanın meta açıklaması da bu) + kısa bilgiler
        CityGuide::class => [
            'required' => ['title', 'description', 'fact_best_time', 'fact_days', 'fact_budget', 'fact_airport', 'fact_transport', 'fact_currency', 'fact_language', 'fact_tipping', 'fact_power', 'fact_emergency'],
            'distinct' => ['title', 'description'],
            'body' => ['description'],
        ],
        // Şehir rehberinin bölümleri (başlık çoğu zaman yer adı: aynı olabilir)
        CityGuideSection::class => [
            'required' => ['title', 'content'],
            'distinct' => ['content'],
            'body' => ['content'],
        ],
    ];

    /** Bu uzunluktan kısa metin İngilizceyle aynı olabilir (özel ad, ürün adı) */
    public const MIN_DISTINCT_LENGTH = 25;

    /** Gövdede İngilizceden aynen kalan uzun paragrafların payı bunu geçerse yarım çeviri */
    public const MAX_ENGLISH_PARAGRAPHS = 0.25;

    /** Latin olmayan yazılı diller: gövdenin bu payından fazlası Latin harfiyse çevrilmemiş */
    public const NON_LATIN = ['ar', 'ru', 'ja', 'zh', 'ko'];

    public const MAX_LATIN_SHARE = 0.5;

    /** @var array<string, string|null> aynı kayıt (aynı metinler) için tekrar hesaplanmaz (site haritası 12 dil × kayıt) */
    private static array $memo = [];

    /** @return list<string> sitenin dilleri (en başta) */
    public static function supported(): array
    {
        $codes = array_keys(LaravelLocalization::getSupportedLocales());

        return array_values(array_unique(['en', ...$codes]));
    }

    public static function isComplete(Model $model, string $locale): bool
    {
        return self::reason($model, $locale) === null;
    }

    /**
     * Tam değilse kısa sebep (komut çıktısı ve testler için), tamsa null.
     */
    public static function reason(Model $model, string $locale): ?string
    {
        if ($locale === 'en') {
            return null;
        }

        if ($model instanceof City) {
            [$guide, $sections] = self::cityParts($model);

            return self::cityReason($guide, $sections, $locale);
        }

        $rules = self::RULES[$model::class] ?? null;
        if ($rules === null || !method_exists($model, 'getTranslation')) {
            return null; // çevrilen alanı olmayan kayıt: metni dil dosyasından gelir
        }

        // anahtar: kaydın çevrilen alanlarının kendisi (aynı istekte değişen kayıt eski sonucu almasın)
        $key = $model::class . ':' . $model->getKey() . ':' . $locale . ':'
            . md5(serialize(array_intersect_key($model->getAttributes(), array_flip($model->getTranslatableAttributes()))));
        if (array_key_exists($key, self::$memo)) {
            return self::$memo[$key];
        }
        if (count(self::$memo) > 5000) {
            self::$memo = [];
        }

        return self::$memo[$key] = self::fieldsReason($model, $rules, $locale);
    }

    /**
     * Kaydın tam olduğu diller (en her zaman, sitenin dil sırasıyla).
     *
     * @return list<string>
     */
    public static function locales(Model $model): array
    {
        return array_values(array_filter(self::supported(), fn ($locale) => self::isComplete($model, $locale)));
    }

    /**
     * Şehir sayfası: rehber girişi (varsa) ve sitede görünen her rehber bölümü bu dilde tam olmalı.
     * Rehberi olmayan şehir sayfasının metni dil dosyasından gelir: tam sayılır.
     *
     * @param  Collection<int, CityGuideSection>  $sections  şehrin açık ve İngilizcesi yazılmış bölümleri
     * @return list<string>
     */
    public static function cityLocales(?CityGuide $guide, Collection $sections): array
    {
        return array_values(array_filter(self::supported(), fn ($locale) => $locale === 'en' || self::cityReason($guide, $sections, $locale) === null));
    }

    /**
     * Bir dil dosyasından gelen sayfa (gizlilik, koşullar): dosya o dilde yoksa metin İngilizce görünür.
     *
     * @return list<string>
     */
    public static function langFileLocales(string $file): array
    {
        return array_values(array_filter(self::supported(), fn ($locale) => $locale === 'en' || is_file(lang_path("{$locale}/{$file}.php"))));
    }

    /*
    |--------------------------------------------------------------------------
    | Sayfa: layouts/app.blade.php hreflang / canonical / robots kararını buradan alır
    |--------------------------------------------------------------------------
    */

    /** Sayfanın kaydını bildir (LocalUrl::current bunu kendisi çağırır; şehir sayfası CityController'da) */
    public static function forPage(Model $model): void
    {
        request()->attributes->set('translated_locales', $model instanceof City ? self::cityLocales(...self::cityParts($model)) : self::locales($model));
    }

    /** Metni bir dil dosyasından gelen sayfa (görünümün başında çağrılır; layout'tan önce çalışır) */
    public static function forLangFile(string $file): void
    {
        request()->attributes->set('translated_locales', self::langFileLocales($file));
    }

    /**
     * Bu sayfanın hreflang'da gösterilecek dilleri. Kayıt bildirilmemişse (liste, sabit sayfa) bütün diller.
     *
     * @return list<string>
     */
    public static function pageLocales(): array
    {
        $locales = request()->attributes->get('translated_locales');

        return is_array($locales) ? $locales : self::supported();
    }

    /** Bu sayfa bu dilde çevrilmemiş mi (noindex + canonical İngilizce) */
    public static function pageUntranslated(?string $locale = null): bool
    {
        return !in_array($locale ?? app()->getLocale(), self::pageLocales(), true);
    }

    /*
    |--------------------------------------------------------------------------
    | İç kurallar
    |--------------------------------------------------------------------------
    */

    /**
     * @param  array{required: list<string>, distinct: list<string>, body: list<string>}  $rules
     */
    private static function fieldsReason(Model $model, array $rules, string $locale): ?string
    {
        $translatable = $model->getTranslatableAttributes();

        foreach ($rules['required'] as $field) {
            if (!in_array($field, $translatable, true)) {
                continue;
            }
            $en = self::text($model->getTranslation($field, 'en', false));
            if ($en === '') {
                continue;
            }
            $local = self::text($model->getTranslation($field, $locale, false));
            if ($local === '') {
                return "{$field}: missing";
            }
            if (in_array($field, $rules['distinct'], true) && mb_strlen($en) >= self::MIN_DISTINCT_LENGTH && self::norm($en) === self::norm($local)) {
                return "{$field}: same as English";
            }
        }

        foreach ($rules['body'] as $field) {
            if (!in_array($field, $translatable, true)) {
                continue;
            }
            $en = (string) self::raw($model->getTranslation($field, 'en', false));
            $local = (string) self::raw($model->getTranslation($field, $locale, false));
            if (trim($en) === '' || trim($local) === '') {
                continue;
            }
            if (self::englishParagraphShare($en, $local) > self::MAX_ENGLISH_PARAGRAPHS) {
                return "{$field}: half translated";
            }
            if (in_array($locale, self::NON_LATIN, true) && self::latinShare($local) > self::MAX_LATIN_SHARE) {
                return "{$field}: mostly Latin script";
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, CityGuideSection>  $sections
     */
    public static function cityReason(?CityGuide $guide, Collection $sections, string $locale): ?string
    {
        if ($locale === 'en') {
            return null;
        }
        if ($guide && ($reason = self::reason($guide, $locale))) {
            return 'guide ' . $reason;
        }
        foreach ($sections as $section) {
            if ($reason = self::reason($section, $locale)) {
                return 'section #' . $section->getKey() . ' ' . $reason;
            }
        }

        return null;
    }

    /**
     * Şehrin rehber girişi + sitede görünen bölümleri (CityController::show ile aynı süzgeç, İngilizcesine göre).
     *
     * @return array{0: ?CityGuide, 1: Collection<int, CityGuideSection>}
     */
    public static function cityParts(City $city): array
    {
        try {
            $guide = CityGuide::where('city_id', $city->id)->first();
            $sections = CityGuideSection::where('city_id', $city->id)->where('active', true)->with('topic')->get();
        } catch (\Throwable) {
            return [null, collect()];
        }

        return [$guide, self::writtenSections($sections)];
    }

    /**
     * @param  Collection<int, CityGuideSection>  $sections
     * @return Collection<int, CityGuideSection>
     */
    public static function writtenSections(Collection $sections): Collection
    {
        return $sections->filter(fn (CityGuideSection $section) => $section->topic
            && self::text($section->getTranslation('title', 'en', false)) !== ''
            && trim(strip_tags((string) $section->getTranslation('content', 'en', false), '<img>')) !== '')->values();
    }

    private static function raw(mixed $value): string
    {
        return is_array($value) ? implode("\n", array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $value)) : (string) $value;
    }

    /** Görünen metin: etiketsiz, boşluklar tek */
    private static function text(mixed $value): string
    {
        $text = html_entity_decode(strip_tags(self::raw($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', $text)));
    }

    private static function norm(string $text): string
    {
        return mb_strtolower(self::text($text));
    }

    /** @return list<string> 60 karakterden uzun paragraflar (kısa satırlar adres, saat, ad olabilir) */
    private static function paragraphs(string $html): array
    {
        $parts = preg_split('~</(?:p|li|h[1-6]|div|td|blockquote)>|<br\s*/?>|\R~iu', $html) ?: [];

        return array_values(array_filter(array_map(fn ($part) => self::norm($part), $parts), fn ($part) => mb_strlen($part) >= 60));
    }

    private static function englishParagraphShare(string $en, string $local): float
    {
        $localParagraphs = self::paragraphs($local);
        if ($localParagraphs === []) {
            return 0.0;
        }
        $english = array_flip(self::paragraphs($en));
        $same = count(array_filter($localParagraphs, fn ($paragraph) => isset($english[$paragraph])));

        return $same / count($localParagraphs);
    }

    private static function latinShare(string $html): float
    {
        $text = self::text($html);
        $letters = preg_match_all('/\p{L}/u', $text);
        if ($letters < 200) {
            return 0.0; // kısa metinde özel adlar oranı bozar
        }

        return preg_match_all('/\p{Latin}/u', $text) / $letters;
    }
}
