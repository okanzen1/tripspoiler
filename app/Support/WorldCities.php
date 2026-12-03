<?php

namespace App\Support;

use App\Models\City;
use Illuminate\Support\Collection;

/**
 * Hava durumu için dünya şehirleri: sitede yayında olmasalar da (aktivitesi yok) hava durumu sayfasında ve
 * döviz şeridindeki dönen kutularda görünür. Konumları cities tablosunda kayıtlı; panelden açmaya gerek yok.
 * Adlar veritabanında İngilizce; burada sitenin dillerinde.
 */
class WorldCities
{
    /** adres adı (cities.slug) => dile göre ad (yoksa İngilizce) */
    public const NAMES = [
        'london' => ['en' => 'London', 'tr' => 'Londra', 'de' => 'London', 'fr' => 'Londres', 'es' => 'Londres', 'it' => 'Londra', 'pt' => 'Londres', 'ru' => 'Лондон', 'ar' => 'لندن', 'ja' => 'ロンドン', 'ko' => '런던', 'zh' => '伦敦'],
        'paris' => ['en' => 'Paris', 'tr' => 'Paris', 'de' => 'Paris', 'fr' => 'Paris', 'es' => 'París', 'it' => 'Parigi', 'pt' => 'Paris', 'ru' => 'Париж', 'ar' => 'باريس', 'ja' => 'パリ', 'ko' => '파리', 'zh' => '巴黎'],
        'new-york-city' => ['en' => 'New York', 'tr' => 'New York', 'de' => 'New York', 'fr' => 'New York', 'es' => 'Nueva York', 'it' => 'New York', 'pt' => 'Nova Iorque', 'ru' => 'Нью-Йорк', 'ar' => 'نيويورك', 'ja' => 'ニューヨーク', 'ko' => '뉴욕', 'zh' => '纽约'],
        'tokyo' => ['en' => 'Tokyo', 'tr' => 'Tokyo', 'de' => 'Tokio', 'fr' => 'Tokyo', 'es' => 'Tokio', 'it' => 'Tokyo', 'pt' => 'Tóquio', 'ru' => 'Токио', 'ar' => 'طوكيو', 'ja' => '東京', 'ko' => '도쿄', 'zh' => '东京'],
        'dubai' => ['en' => 'Dubai', 'tr' => 'Dubai', 'de' => 'Dubai', 'fr' => 'Dubaï', 'es' => 'Dubái', 'it' => 'Dubai', 'pt' => 'Dubai', 'ru' => 'Дубай', 'ar' => 'دبي', 'ja' => 'ドバイ', 'ko' => '두바이', 'zh' => '迪拜'],
        'rome' => ['en' => 'Rome', 'tr' => 'Roma', 'de' => 'Rom', 'fr' => 'Rome', 'es' => 'Roma', 'it' => 'Roma', 'pt' => 'Roma', 'ru' => 'Рим', 'ar' => 'روما', 'ja' => 'ローマ', 'ko' => '로마', 'zh' => '罗马'],
        'barcelona' => ['en' => 'Barcelona', 'tr' => 'Barselona', 'de' => 'Barcelona', 'fr' => 'Barcelone', 'es' => 'Barcelona', 'it' => 'Barcellona', 'pt' => 'Barcelona', 'ru' => 'Барселона', 'ar' => 'برشلونة', 'ja' => 'バルセロナ', 'ko' => '바르셀로나', 'zh' => '巴塞罗那'],
        'amsterdam' => ['en' => 'Amsterdam', 'tr' => 'Amsterdam', 'de' => 'Amsterdam', 'fr' => 'Amsterdam', 'es' => 'Ámsterdam', 'it' => 'Amsterdam', 'pt' => 'Amesterdão', 'ru' => 'Амстердам', 'ar' => 'أمستردام', 'ja' => 'アムステルダム', 'ko' => '암스테르담', 'zh' => '阿姆斯特丹'],
        'berlin' => ['en' => 'Berlin', 'tr' => 'Berlin', 'de' => 'Berlin', 'fr' => 'Berlin', 'es' => 'Berlín', 'it' => 'Berlino', 'pt' => 'Berlim', 'ru' => 'Берлин', 'ar' => 'برلين', 'ja' => 'ベルリン', 'ko' => '베를린', 'zh' => '柏林'],
        'sydney' => ['en' => 'Sydney', 'tr' => 'Sidney', 'de' => 'Sydney', 'fr' => 'Sydney', 'es' => 'Sídney', 'it' => 'Sydney', 'pt' => 'Sydney', 'ru' => 'Сидней', 'ar' => 'سيدني', 'ja' => 'シドニー', 'ko' => '시드니', 'zh' => '悉尼'],
        'bangkok' => ['en' => 'Bangkok', 'tr' => 'Bangkok', 'de' => 'Bangkok', 'fr' => 'Bangkok', 'es' => 'Bangkok', 'it' => 'Bangkok', 'pt' => 'Banguecoque', 'ru' => 'Бангкок', 'ar' => 'بانكوك', 'ja' => 'バンコク', 'ko' => '방콕', 'zh' => '曼谷'],
        'istanbul' => ['en' => 'Istanbul', 'tr' => 'İstanbul', 'de' => 'Istanbul', 'fr' => 'Istanbul', 'es' => 'Estambul', 'it' => 'Istanbul', 'pt' => 'Istambul', 'ru' => 'Стамбул', 'ar' => 'إسطنبول', 'ja' => 'イスタンブール', 'ko' => '이스탄불', 'zh' => '伊斯坦布尔'],
    ];

    /** Sitedeki diğer şehirlerin dillere göre adları (yalnızca ad için; hava durumu listesine girmez) */
    public const SITE_NAMES = [
        'athens' => ['en' => 'Athens', 'tr' => 'Atina', 'de' => 'Athen', 'fr' => 'Athènes', 'es' => 'Atenas', 'it' => 'Atene', 'pt' => 'Atenas', 'ru' => 'Афины', 'ar' => 'أثينا', 'ja' => 'アテネ', 'ko' => '아테네', 'zh' => '雅典'],
        'budapest' => ['en' => 'Budapest', 'tr' => 'Budapeşte', 'de' => 'Budapest', 'fr' => 'Budapest', 'es' => 'Budapest', 'it' => 'Budapest', 'pt' => 'Budapeste', 'ru' => 'Будапешт', 'ar' => 'بودابست', 'ja' => 'ブダペスト', 'ko' => '부다페스트', 'zh' => '布达佩斯'],
        'madrid' => ['en' => 'Madrid', 'tr' => 'Madrid', 'de' => 'Madrid', 'fr' => 'Madrid', 'es' => 'Madrid', 'it' => 'Madrid', 'pt' => 'Madrid', 'ru' => 'Мадрид', 'ar' => 'مدريد', 'ja' => 'マドリード', 'ko' => '마드리드', 'zh' => '马德里'],
        'hamburg' => ['en' => 'Hamburg', 'tr' => 'Hamburg', 'de' => 'Hamburg', 'fr' => 'Hambourg', 'es' => 'Hamburgo', 'it' => 'Amburgo', 'pt' => 'Hamburgo', 'ru' => 'Гамбург', 'ar' => 'هامبورغ', 'ja' => 'ハンブルク', 'ko' => '함부르크', 'zh' => '汉堡'],
        'bucharest' => ['en' => 'Bucharest', 'tr' => 'Bükreş', 'de' => 'Bukarest', 'fr' => 'Bucarest', 'es' => 'Bucarest', 'it' => 'Bucarest', 'pt' => 'Bucareste', 'ru' => 'Бухарест', 'ar' => 'بوخارست', 'ja' => 'ブカレスト', 'ko' => '부쿠레슈티', 'zh' => '布加勒斯特'],
        'abu-dhabi' => ['en' => 'Abu Dhabi', 'tr' => 'Abu Dabi', 'de' => 'Abu Dhabi', 'fr' => 'Abou Dabi', 'es' => 'Abu Dabi', 'it' => 'Abu Dhabi', 'pt' => 'Abu Dhabi', 'ru' => 'Абу-Даби', 'ar' => 'أبوظبي', 'ja' => 'アブダビ', 'ko' => '아부다비', 'zh' => '阿布扎比'],
        'vienna' => ['en' => 'Vienna', 'tr' => 'Viyana', 'de' => 'Wien', 'fr' => 'Vienne', 'es' => 'Viena', 'it' => 'Vienna', 'pt' => 'Viena', 'ru' => 'Вена', 'ar' => 'فيينا', 'ja' => 'ウィーン', 'ko' => '빈', 'zh' => '维也纳'],
        'stockholm' => ['en' => 'Stockholm', 'tr' => 'Stockholm', 'de' => 'Stockholm', 'fr' => 'Stockholm', 'es' => 'Estocolmo', 'it' => 'Stoccolma', 'pt' => 'Estocolmo', 'ru' => 'Стокгольм', 'ar' => 'ستوكهولم', 'ja' => 'ストックホルム', 'ko' => '스톡홀름', 'zh' => '斯德哥尔摩'],
        'antalya' => ['en' => 'Antalya', 'tr' => 'Antalya', 'de' => 'Antalya', 'fr' => 'Antalya', 'es' => 'Antalya', 'it' => 'Antalya', 'pt' => 'Antália', 'ru' => 'Анталья', 'ar' => 'أنطاليا', 'ja' => 'アンタルヤ', 'ko' => '안탈리아', 'zh' => '安塔利亚'],
        'prague' => ['en' => 'Prague', 'tr' => 'Prag', 'de' => 'Prag', 'fr' => 'Prague', 'es' => 'Praga', 'it' => 'Praga', 'pt' => 'Praga', 'ru' => 'Прага', 'ar' => 'براغ', 'ja' => 'プラハ', 'ko' => '프라하', 'zh' => '布拉格'],
        'copenhagen' => ['en' => 'Copenhagen', 'tr' => 'Kopenhag', 'de' => 'Kopenhagen', 'fr' => 'Copenhague', 'es' => 'Copenhague', 'it' => 'Copenaghen', 'pt' => 'Copenhaga', 'ru' => 'Копенгаген', 'ar' => 'كوبنهاغن', 'ja' => 'コペンハーゲン', 'ko' => '코펜하겐', 'zh' => '哥本哈根'],
        'brussels' => ['en' => 'Brussels', 'tr' => 'Brüksel', 'de' => 'Brüssel', 'fr' => 'Bruxelles', 'es' => 'Bruselas', 'it' => 'Bruxelles', 'pt' => 'Bruxelas', 'ru' => 'Брюссель', 'ar' => 'بروكسل', 'ja' => 'ブリュッセル', 'ko' => '브뤼셀', 'zh' => '布鲁塞尔'],
        'marrakesh' => ['en' => 'Marrakesh', 'tr' => 'Marakeş', 'de' => 'Marrakesch', 'fr' => 'Marrakech', 'es' => 'Marrakech', 'it' => 'Marrakech', 'pt' => 'Marraquexe', 'ru' => 'Марракеш', 'ar' => 'مراكش', 'ja' => 'マラケシュ', 'ko' => '마라케시', 'zh' => '马拉喀什'],
        'sevilla' => ['en' => 'Seville', 'tr' => 'Sevilla', 'de' => 'Sevilla', 'fr' => 'Séville', 'es' => 'Sevilla', 'it' => 'Siviglia', 'pt' => 'Sevilha', 'ru' => 'Севилья', 'ar' => 'إشبيلية', 'ja' => 'セビリア', 'ko' => '세비야', 'zh' => '塞维利亚'],
        'lisbon' => ['en' => 'Lisbon', 'tr' => 'Lizbon', 'de' => 'Lissabon', 'fr' => 'Lisbonne', 'es' => 'Lisboa', 'it' => 'Lisbona', 'pt' => 'Lisboa', 'ru' => 'Лиссабон', 'ar' => 'لشبونة', 'ja' => 'リスボン', 'ko' => '리스본', 'zh' => '里斯本'],
        'palma' => ['en' => 'Palma', 'tr' => 'Palma', 'de' => 'Palma', 'fr' => 'Palma', 'es' => 'Palma', 'it' => 'Palma', 'pt' => 'Palma', 'ru' => 'Пальма', 'ar' => 'بالما', 'ja' => 'パルマ', 'ko' => '팔마', 'zh' => '帕尔马'],
        'florence' => ['en' => 'Florence', 'tr' => 'Floransa', 'de' => 'Florenz', 'fr' => 'Florence', 'es' => 'Florencia', 'it' => 'Firenze', 'pt' => 'Florença', 'ru' => 'Флоренция', 'ar' => 'فلورنسا', 'ja' => 'フィレンツェ', 'ko' => '피렌체', 'zh' => '佛罗伦萨'],
        'porto' => ['en' => 'Porto', 'tr' => 'Porto', 'de' => 'Porto', 'fr' => 'Porto', 'es' => 'Oporto', 'it' => 'Porto', 'pt' => 'Porto', 'ru' => 'Порту', 'ar' => 'بورتو', 'ja' => 'ポルト', 'ko' => '포르투', 'zh' => '波尔图'],
        'venice' => ['en' => 'Venice', 'tr' => 'Venedik', 'de' => 'Venedig', 'fr' => 'Venise', 'es' => 'Venecia', 'it' => 'Venezia', 'pt' => 'Veneza', 'ru' => 'Венеция', 'ar' => 'البندقية', 'ja' => 'ヴェネツィア', 'ko' => '베네치아', 'zh' => '威尼斯'],
        'cappadocia' => ['en' => 'Cappadocia', 'tr' => 'Kapadokya', 'de' => 'Kappadokien', 'fr' => 'Cappadoce', 'es' => 'Capadocia', 'it' => 'Cappadocia', 'pt' => 'Capadócia', 'ru' => 'Каппадокия', 'ar' => 'كابادوكيا', 'ja' => 'カッパドキア', 'ko' => '카파도키아', 'zh' => '卡帕多奇亚'],
    ];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::NAMES);
    }

    /** Şehrin sitenin dilindeki adı (listede yoksa veritabanındaki ad) */
    public static function name(City $city, ?string $locale = null): string
    {
        return self::localized($city->slug, $locale) ?? $city->getRawOriginal('name') ?? $city->name;
    }

    /** Adres adına (slug) göre şehrin o dildeki adı; listede yoksa null (City::name bunu kullanır) */
    public static function localized(?string $slug, ?string $locale = null): ?string
    {
        $names = self::NAMES[$slug] ?? self::SITE_NAMES[$slug] ?? null;

        return $names ? ($names[$locale ?? app()->getLocale()] ?? $names['en']) : null;
    }

    /** Dünya şehirleri (konumu kayıtlı olanlar), listedeki sırayla; adları sitenin dilinde (yalnızca gösterim için, kaydedilmez) */
    public static function cities(): Collection
    {
        return City::with('country')->whereIn('slug', self::slugs())->whereNotNull('latitude')->get()
            ->sortBy(fn (City $c) => array_search($c->slug, self::slugs()))->values()
            ->each(fn (City $c) => $c->setAttribute('name', self::name($c)));
    }
}
