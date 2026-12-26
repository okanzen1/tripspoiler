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
        'agra' => ['en' => 'Agra', 'tr' => 'Agra', 'de' => 'Agra', 'fr' => 'Agra', 'es' => 'Agra', 'it' => 'Agra', 'pt' => 'Agra', 'ru' => 'Агра', 'ar' => 'أغرة', 'ja' => 'アーグラ', 'ko' => '아그라', 'zh' => '阿格拉'],
        'alanya' => ['en' => 'Alanya', 'tr' => 'Alanya', 'de' => 'Alanya', 'fr' => 'Alanya', 'es' => 'Alanya', 'it' => 'Alanya', 'pt' => 'Alanya', 'ru' => 'Аланья', 'ar' => 'ألانيا', 'ja' => 'アランヤ', 'ko' => '알라니아', 'zh' => '阿拉尼亚'],
        'auckland' => ['en' => 'Auckland', 'tr' => 'Auckland', 'de' => 'Auckland', 'fr' => 'Auckland', 'es' => 'Auckland', 'it' => 'Auckland', 'pt' => 'Auckland', 'ru' => 'Окленд', 'ar' => 'أوكلاند', 'ja' => 'オークランド', 'ko' => '오클랜드', 'zh' => '奥克兰'],
        'bali' => ['en' => 'Bali', 'tr' => 'Bali', 'de' => 'Bali', 'fr' => 'Bali', 'es' => 'Bali', 'it' => 'Bali', 'pt' => 'Bali', 'ru' => 'Бали', 'ar' => 'بالي', 'ja' => 'バリ島', 'ko' => '발리', 'zh' => '巴厘岛'],
        'beijing' => ['en' => 'Beijing', 'tr' => 'Pekin', 'de' => 'Peking', 'fr' => 'Pékin', 'es' => 'Pekín', 'it' => 'Pechino', 'pt' => 'Pequim', 'ru' => 'Пекин', 'ar' => 'بكين', 'ja' => '北京', 'ko' => '베이징', 'zh' => '北京'],
        'bergen' => ['en' => 'Bergen', 'tr' => 'Bergen', 'de' => 'Bergen', 'fr' => 'Bergen', 'es' => 'Bergen', 'it' => 'Bergen', 'pt' => 'Bergen', 'ru' => 'Берген', 'ar' => 'بيرغن', 'ja' => 'ベルゲン', 'ko' => '베르겐', 'zh' => '卑尔根'],
        'bled' => ['en' => 'Bled', 'tr' => 'Bled', 'de' => 'Bled', 'fr' => 'Bled', 'es' => 'Bled', 'it' => 'Bled', 'pt' => 'Bled', 'ru' => 'Блед', 'ar' => 'بليد', 'ja' => 'ブレッド', 'ko' => '블레드', 'zh' => '布莱德'],
        'bodrum' => ['en' => 'Bodrum', 'tr' => 'Bodrum', 'de' => 'Bodrum', 'fr' => 'Bodrum', 'es' => 'Bodrum', 'it' => 'Bodrum', 'pt' => 'Bodrum', 'ru' => 'Бодрум', 'ar' => 'بودروم', 'ja' => 'ボドルム', 'ko' => '보드룸', 'zh' => '博德鲁姆'],
        'boston' => ['en' => 'Boston', 'tr' => 'Boston', 'de' => 'Boston', 'fr' => 'Boston', 'es' => 'Boston', 'it' => 'Boston', 'pt' => 'Boston', 'ru' => 'Бостон', 'ar' => 'بوسطن', 'ja' => 'ボストン', 'ko' => '보스턴', 'zh' => '波士顿'],
        'bruges' => ['en' => 'Bruges', 'tr' => 'Brugge', 'de' => 'Brügge', 'fr' => 'Bruges', 'es' => 'Brujas', 'it' => 'Bruges', 'pt' => 'Bruges', 'ru' => 'Брюгге', 'ar' => 'بروج', 'ja' => 'ブルージュ', 'ko' => '브뤼헤', 'zh' => '布鲁日'],
        'buenos-aires' => ['en' => 'Buenos Aires', 'tr' => 'Buenos Aires', 'de' => 'Buenos Aires', 'fr' => 'Buenos Aires', 'es' => 'Buenos Aires', 'it' => 'Buenos Aires', 'pt' => 'Buenos Aires', 'ru' => 'Буэнос-Айрес', 'ar' => 'بوينس آيرس', 'ja' => 'ブエノスアイレス', 'ko' => '부에노스아이레스', 'zh' => '布宜诺斯艾利斯'],
        'cabo-san-lucas' => ['en' => 'Cabo San Lucas', 'tr' => 'Cabo San Lucas', 'de' => 'Cabo San Lucas', 'fr' => 'Cabo San Lucas', 'es' => 'Cabo San Lucas', 'it' => 'Cabo San Lucas', 'pt' => 'Cabo San Lucas', 'ru' => 'Кабо-Сан-Лукас', 'ar' => 'كابو سان لوكاس', 'ja' => 'カボ・サン・ルーカス', 'ko' => '카보산루카스', 'zh' => '卡波圣卢卡斯'],
        'cairns' => ['en' => 'Cairns', 'tr' => 'Cairns', 'de' => 'Cairns', 'fr' => 'Cairns', 'es' => 'Cairns', 'it' => 'Cairns', 'pt' => 'Cairns', 'ru' => 'Кэрнс', 'ar' => 'كيرنز', 'ja' => 'ケアンズ', 'ko' => '케언스', 'zh' => '凯恩斯'],
        'cairo' => ['en' => 'Cairo', 'tr' => 'Kahire', 'de' => 'Kairo', 'fr' => 'Le Caire', 'es' => 'El Cairo', 'it' => 'Il Cairo', 'pt' => 'Cairo', 'ru' => 'Каир', 'ar' => 'القاهرة', 'ja' => 'カイロ', 'ko' => '카이로', 'zh' => '开罗'],
        'cancun' => ['en' => 'Cancún', 'tr' => 'Cancun', 'de' => 'Cancún', 'fr' => 'Cancún', 'es' => 'Cancún', 'it' => 'Cancún', 'pt' => 'Cancún', 'ru' => 'Канкун', 'ar' => 'كانكون', 'ja' => 'カンクン', 'ko' => '칸쿤', 'zh' => '坎昆'],
        'cape-town' => ['en' => 'Cape Town', 'tr' => 'Cape Town', 'de' => 'Kapstadt', 'fr' => 'Le Cap', 'es' => 'Ciudad del Cabo', 'it' => 'Città del Capo', 'pt' => 'Cidade do Cabo', 'ru' => 'Кейптаун', 'ar' => 'كيب تاون', 'ja' => 'ケープタウン', 'ko' => '케이프타운', 'zh' => '开普敦'],
        'cartagena' => ['en' => 'Cartagena', 'tr' => 'Cartagena', 'de' => 'Cartagena', 'fr' => 'Carthagène des Indes', 'es' => 'Cartagena de Indias', 'it' => 'Cartagena de Indias', 'pt' => 'Cartagena das Índias', 'ru' => 'Картахена', 'ar' => 'كارتاخينا', 'ja' => 'カルタヘナ', 'ko' => '카르타헤나', 'zh' => '卡塔赫纳'],
        'catania' => ['en' => 'Catania', 'tr' => 'Katanya', 'de' => 'Catania', 'fr' => 'Catane', 'es' => 'Catania', 'it' => 'Catania', 'pt' => 'Catânia', 'ru' => 'Катания', 'ar' => 'كاتانيا', 'ja' => 'カターニア', 'ko' => '카타니아', 'zh' => '卡塔尼亚'],
        'chiang-mai' => ['en' => 'Chiang Mai', 'tr' => 'Chiang Mai', 'de' => 'Chiang Mai', 'fr' => 'Chiang Mai', 'es' => 'Chiang Mai', 'it' => 'Chiang Mai', 'pt' => 'Chiang Mai', 'ru' => 'Чиангмай', 'ar' => 'شيانغ ماي', 'ja' => 'チェンマイ', 'ko' => '치앙마이', 'zh' => '清迈'],
        'chicago' => ['en' => 'Chicago', 'tr' => 'Şikago', 'de' => 'Chicago', 'fr' => 'Chicago', 'es' => 'Chicago', 'it' => 'Chicago', 'pt' => 'Chicago', 'ru' => 'Чикаго', 'ar' => 'شيكاغو', 'ja' => 'シカゴ', 'ko' => '시카고', 'zh' => '芝加哥'],
        'colombo' => ['en' => 'Colombo', 'tr' => 'Kolombo', 'de' => 'Colombo', 'fr' => 'Colombo', 'es' => 'Colombo', 'it' => 'Colombo', 'pt' => 'Colombo', 'ru' => 'Коломбо', 'ar' => 'كولومبو', 'ja' => 'コロンボ', 'ko' => '콜롬보', 'zh' => '科伦坡'],
        'corfu' => ['en' => 'Corfu', 'tr' => 'Korfu', 'de' => 'Korfu', 'fr' => 'Corfou', 'es' => 'Corfú', 'it' => 'Corfù', 'pt' => 'Corfu', 'ru' => 'Корфу', 'ar' => 'كورفو', 'ja' => 'コルフ島', 'ko' => '코르푸', 'zh' => '科孚岛'],
        'crete' => ['en' => 'Crete', 'tr' => 'Girit', 'de' => 'Kreta', 'fr' => 'Crète', 'es' => 'Creta', 'it' => 'Creta', 'pt' => 'Creta', 'ru' => 'Крит', 'ar' => 'كريت', 'ja' => 'クレタ島', 'ko' => '크레타', 'zh' => '克里特岛'],
        'cusco' => ['en' => 'Cusco', 'tr' => 'Cusco', 'de' => 'Cusco', 'fr' => 'Cuzco', 'es' => 'Cusco', 'it' => 'Cusco', 'pt' => 'Cusco', 'ru' => 'Куско', 'ar' => 'كوسكو', 'ja' => 'クスコ', 'ko' => '쿠스코', 'zh' => '库斯科'],
        'da-nang' => ['en' => 'Da Nang', 'tr' => 'Da Nang', 'de' => 'Da Nang', 'fr' => 'Da Nang', 'es' => 'Da Nang', 'it' => 'Da Nang', 'pt' => 'Da Nang', 'ru' => 'Дананг', 'ar' => 'دا نانغ', 'ja' => 'ダナン', 'ko' => '다낭', 'zh' => '岘港'],
        'delhi' => ['en' => 'Delhi', 'tr' => 'Delhi', 'de' => 'Delhi', 'fr' => 'Delhi', 'es' => 'Delhi', 'it' => 'Delhi', 'pt' => 'Deli', 'ru' => 'Дели', 'ar' => 'دلهي', 'ja' => 'デリー', 'ko' => '델리', 'zh' => '德里'],
        'doha' => ['en' => 'Doha', 'tr' => 'Doha', 'de' => 'Doha', 'fr' => 'Doha', 'es' => 'Doha', 'it' => 'Doha', 'pt' => 'Doha', 'ru' => 'Доха', 'ar' => 'الدوحة', 'ja' => 'ドーハ', 'ko' => '도하', 'zh' => '多哈'],
        'dublin' => ['en' => 'Dublin', 'tr' => 'Dublin', 'de' => 'Dublin', 'fr' => 'Dublin', 'es' => 'Dublín', 'it' => 'Dublino', 'pt' => 'Dublin', 'ru' => 'Дублин', 'ar' => 'دبلن', 'ja' => 'ダブリン', 'ko' => '더블린', 'zh' => '都柏林'],
        'dubrovnik' => ['en' => 'Dubrovnik', 'tr' => 'Dubrovnik', 'de' => 'Dubrovnik', 'fr' => 'Dubrovnik', 'es' => 'Dubrovnik', 'it' => 'Dubrovnik', 'pt' => 'Dubrovnik', 'ru' => 'Дубровник', 'ar' => 'دوبروفنيك', 'ja' => 'ドゥブロヴニク', 'ko' => '두브로브니크', 'zh' => '杜布罗夫尼克'],
        'edinburgh' => ['en' => 'Edinburgh', 'tr' => 'Edinburgh', 'de' => 'Edinburgh', 'fr' => 'Édimbourg', 'es' => 'Edimburgo', 'it' => 'Edimburgo', 'pt' => 'Edimburgo', 'ru' => 'Эдинбург', 'ar' => 'إدنبرة', 'ja' => 'エディンバラ', 'ko' => '에든버러', 'zh' => '爱丁堡'],
        'fes' => ['en' => 'Fes', 'tr' => 'Fes', 'de' => 'Fès', 'fr' => 'Fès', 'es' => 'Fez', 'it' => 'Fes', 'pt' => 'Fez', 'ru' => 'Фес', 'ar' => 'فاس', 'ja' => 'フェズ', 'ko' => '페스', 'zh' => '非斯'],
        'fethiye' => ['en' => 'Fethiye', 'tr' => 'Fethiye', 'de' => 'Fethiye', 'fr' => 'Fethiye', 'es' => 'Fethiye', 'it' => 'Fethiye', 'pt' => 'Fethiye', 'ru' => 'Фетхие', 'ar' => 'فتحية', 'ja' => 'フェティエ', 'ko' => '페티예', 'zh' => '费特希耶'],
        'funchal' => ['en' => 'Funchal', 'tr' => 'Funchal', 'de' => 'Funchal', 'fr' => 'Funchal', 'es' => 'Funchal', 'it' => 'Funchal', 'pt' => 'Funchal', 'ru' => 'Фуншал', 'ar' => 'فونشال', 'ja' => 'フンシャル', 'ko' => '푼샬', 'zh' => '丰沙尔'],
        'granada' => ['en' => 'Granada', 'tr' => 'Granada', 'de' => 'Granada', 'fr' => 'Grenade', 'es' => 'Granada', 'it' => 'Granada', 'pt' => 'Granada', 'ru' => 'Гранада', 'ar' => 'غرناطة', 'ja' => 'グラナダ', 'ko' => '그라나다', 'zh' => '格拉纳达'],
        'hanoi' => ['en' => 'Hanoi', 'tr' => 'Hanoi', 'de' => 'Hanoi', 'fr' => 'Hanoï', 'es' => 'Hanói', 'it' => 'Hanoi', 'pt' => 'Hanói', 'ru' => 'Ханой', 'ar' => 'هانوي', 'ja' => 'ハノイ', 'ko' => '하노이', 'zh' => '河内'],
        'hiroshima' => ['en' => 'Hiroshima', 'tr' => 'Hiroşima', 'de' => 'Hiroshima', 'fr' => 'Hiroshima', 'es' => 'Hiroshima', 'it' => 'Hiroshima', 'pt' => 'Hiroshima', 'ru' => 'Хиросима', 'ar' => 'هيروشيما', 'ja' => '広島', 'ko' => '히로시마', 'zh' => '广岛'],
        'ho-chi-minh-city' => ['en' => 'Ho Chi Minh City', 'tr' => 'Ho Chi Minh', 'de' => 'Ho-Chi-Minh-Stadt', 'fr' => 'Hô Chi Minh-Ville', 'es' => 'Ciudad Ho Chi Minh', 'it' => 'Ho Chi Minh', 'pt' => 'Cidade de Ho Chi Minh', 'ru' => 'Хошимин', 'ar' => 'مدينة هو تشي منه', 'ja' => 'ホーチミン', 'ko' => '호찌민', 'zh' => '胡志明市'],
        'hong-kong' => ['en' => 'Hong Kong', 'tr' => 'Hong Kong', 'de' => 'Hongkong', 'fr' => 'Hong Kong', 'es' => 'Hong Kong', 'it' => 'Hong Kong', 'pt' => 'Hong Kong', 'ru' => 'Гонконг', 'ar' => 'هونغ كونغ', 'ja' => '香港', 'ko' => '홍콩', 'zh' => '香港'],
        'honolulu' => ['en' => 'Honolulu', 'tr' => 'Honolulu', 'de' => 'Honolulu', 'fr' => 'Honolulu', 'es' => 'Honolulu', 'it' => 'Honolulu', 'pt' => 'Honolulu', 'ru' => 'Гонолулу', 'ar' => 'هونولولو', 'ja' => 'ホノルル', 'ko' => '호놀룰루', 'zh' => '檀香山'],
        'hurghada' => ['en' => 'Hurghada', 'tr' => 'Hurgada', 'de' => 'Hurghada', 'fr' => 'Hurghada', 'es' => 'Hurgada', 'it' => 'Hurghada', 'pt' => 'Hurghada', 'ru' => 'Хургада', 'ar' => 'الغردقة', 'ja' => 'ハルガダ', 'ko' => '후르가다', 'zh' => '赫尔格达'],
        'interlaken' => ['en' => 'Interlaken', 'tr' => 'Interlaken', 'de' => 'Interlaken', 'fr' => 'Interlaken', 'es' => 'Interlaken', 'it' => 'Interlaken', 'pt' => 'Interlaken', 'ru' => 'Интерлакен', 'ar' => 'إنترلاكن', 'ja' => 'インターラーケン', 'ko' => '인터라켄', 'zh' => '因特拉肯'],
        'izmir' => ['en' => 'Izmir', 'tr' => 'İzmir', 'de' => 'Izmir', 'fr' => 'Izmir', 'es' => 'Esmirna', 'it' => 'Smirne', 'pt' => 'Esmirna', 'ru' => 'Измир', 'ar' => 'إزمير', 'ja' => 'イズミル', 'ko' => '이즈미르', 'zh' => '伊兹密尔'],
        'koh-samui' => ['en' => 'Koh Samui', 'tr' => 'Koh Samui', 'de' => 'Koh Samui', 'fr' => 'Koh Samui', 'es' => 'Koh Samui', 'it' => 'Koh Samui', 'pt' => 'Koh Samui', 'ru' => 'Самуи', 'ar' => 'كوه ساموي', 'ja' => 'サムイ島', 'ko' => '코사무이', 'zh' => '苏梅岛'],
        'kotor' => ['en' => 'Kotor', 'tr' => 'Kotor', 'de' => 'Kotor', 'fr' => 'Kotor', 'es' => 'Kotor', 'it' => 'Kotor', 'pt' => 'Kotor', 'ru' => 'Котор', 'ar' => 'كوتور', 'ja' => 'コトル', 'ko' => '코토르', 'zh' => '科托尔'],
        'krabi' => ['en' => 'Krabi', 'tr' => 'Krabi', 'de' => 'Krabi', 'fr' => 'Krabi', 'es' => 'Krabi', 'it' => 'Krabi', 'pt' => 'Krabi', 'ru' => 'Краби', 'ar' => 'كرابي', 'ja' => 'クラビ', 'ko' => '끄라비', 'zh' => '甲米'],
        'krakow' => ['en' => 'Kraków', 'tr' => 'Krakov', 'de' => 'Krakau', 'fr' => 'Cracovie', 'es' => 'Cracovia', 'it' => 'Cracovia', 'pt' => 'Cracóvia', 'ru' => 'Краков', 'ar' => 'كراكوف', 'ja' => 'クラクフ', 'ko' => '크라쿠프', 'zh' => '克拉科夫'],
        'kuala-lumpur' => ['en' => 'Kuala Lumpur', 'tr' => 'Kuala Lumpur', 'de' => 'Kuala Lumpur', 'fr' => 'Kuala Lumpur', 'es' => 'Kuala Lumpur', 'it' => 'Kuala Lumpur', 'pt' => 'Kuala Lumpur', 'ru' => 'Куала-Лумпур', 'ar' => 'كوالالمبور', 'ja' => 'クアラルンプール', 'ko' => '쿠알라룸푸르', 'zh' => '吉隆坡'],
        'kusadasi' => ['en' => 'Kusadasi', 'tr' => 'Kuşadası', 'de' => 'Kuşadası', 'fr' => 'Kuşadası', 'es' => 'Kuşadası', 'it' => 'Kuşadası', 'pt' => 'Kuşadası', 'ru' => 'Кушадасы', 'ar' => 'كوساداسي', 'ja' => 'クシャダス', 'ko' => '쿠샤다스', 'zh' => '库沙达瑟'],
        'kyoto' => ['en' => 'Kyoto', 'tr' => 'Kyoto', 'de' => 'Kyoto', 'fr' => 'Kyoto', 'es' => 'Kioto', 'it' => 'Kyoto', 'pt' => 'Quioto', 'ru' => 'Киото', 'ar' => 'كيوتو', 'ja' => '京都', 'ko' => '교토', 'zh' => '京都'],
        'las-vegas' => ['en' => 'Las Vegas', 'tr' => 'Las Vegas', 'de' => 'Las Vegas', 'fr' => 'Las Vegas', 'es' => 'Las Vegas', 'it' => 'Las Vegas', 'pt' => 'Las Vegas', 'ru' => 'Лас-Вегас', 'ar' => 'لاس فيغاس', 'ja' => 'ラスベガス', 'ko' => '라스베이거스', 'zh' => '拉斯维加斯'],
        'lima' => ['en' => 'Lima', 'tr' => 'Lima', 'de' => 'Lima', 'fr' => 'Lima', 'es' => 'Lima', 'it' => 'Lima', 'pt' => 'Lima', 'ru' => 'Лима', 'ar' => 'ليما', 'ja' => 'リマ', 'ko' => '리마', 'zh' => '利马'],
        'los-angeles' => ['en' => 'Los Angeles', 'tr' => 'Los Angeles', 'de' => 'Los Angeles', 'fr' => 'Los Angeles', 'es' => 'Los Ángeles', 'it' => 'Los Angeles', 'pt' => 'Los Angeles', 'ru' => 'Лос-Анджелес', 'ar' => 'لوس أنجلوس', 'ja' => 'ロサンゼルス', 'ko' => '로스앤젤레스', 'zh' => '洛杉矶'],
        'lucerne' => ['en' => 'Lucerne', 'tr' => 'Luzern', 'de' => 'Luzern', 'fr' => 'Lucerne', 'es' => 'Lucerna', 'it' => 'Lucerna', 'pt' => 'Lucerna', 'ru' => 'Люцерн', 'ar' => 'لوسيرن', 'ja' => 'ルツェルン', 'ko' => '루체른', 'zh' => '卢塞恩'],
        'luxor' => ['en' => 'Luxor', 'tr' => 'Luksor', 'de' => 'Luxor', 'fr' => 'Louxor', 'es' => 'Luxor', 'it' => 'Luxor', 'pt' => 'Luxor', 'ru' => 'Луксор', 'ar' => 'الأقصر', 'ja' => 'ルクソール', 'ko' => '룩소르', 'zh' => '卢克索'],
        'lyon' => ['en' => 'Lyon', 'tr' => 'Lyon', 'de' => 'Lyon', 'fr' => 'Lyon', 'es' => 'Lyon', 'it' => 'Lione', 'pt' => 'Lyon', 'ru' => 'Лион', 'ar' => 'ليون', 'ja' => 'リヨン', 'ko' => '리옹', 'zh' => '里昂'],
        'malaga' => ['en' => 'Málaga', 'tr' => 'Malaga', 'de' => 'Málaga', 'fr' => 'Malaga', 'es' => 'Málaga', 'it' => 'Malaga', 'pt' => 'Málaga', 'ru' => 'Малага', 'ar' => 'مالقة', 'ja' => 'マラガ', 'ko' => '말라가', 'zh' => '马拉加'],
        'male' => ['en' => 'Male', 'tr' => 'Male', 'de' => 'Malé', 'fr' => 'Malé', 'es' => 'Malé', 'it' => 'Malé', 'pt' => 'Malé', 'ru' => 'Мале', 'ar' => 'ماليه', 'ja' => 'マレ', 'ko' => '말레', 'zh' => '马累'],
        'marmaris' => ['en' => 'Marmaris', 'tr' => 'Marmaris', 'de' => 'Marmaris', 'fr' => 'Marmaris', 'es' => 'Marmaris', 'it' => 'Marmaris', 'pt' => 'Marmaris', 'ru' => 'Мармарис', 'ar' => 'مرمريس', 'ja' => 'マルマリス', 'ko' => '마르마리스', 'zh' => '马尔马里斯'],
        'marseille' => ['en' => 'Marseille', 'tr' => 'Marsilya', 'de' => 'Marseille', 'fr' => 'Marseille', 'es' => 'Marsella', 'it' => 'Marsiglia', 'pt' => 'Marselha', 'ru' => 'Марсель', 'ar' => 'مرسيليا', 'ja' => 'マルセイユ', 'ko' => '마르세유', 'zh' => '马赛'],
        'melbourne' => ['en' => 'Melbourne', 'tr' => 'Melbourne', 'de' => 'Melbourne', 'fr' => 'Melbourne', 'es' => 'Melbourne', 'it' => 'Melbourne', 'pt' => 'Melbourne', 'ru' => 'Мельбурн', 'ar' => 'ملبورن', 'ja' => 'メルボルン', 'ko' => '멜버른', 'zh' => '墨尔本'],
        'mexico-city' => ['en' => 'Mexico City', 'tr' => 'Mexico City', 'de' => 'Mexiko-Stadt', 'fr' => 'Mexico', 'es' => 'Ciudad de México', 'it' => 'Città del Messico', 'pt' => 'Cidade do México', 'ru' => 'Мехико', 'ar' => 'مكسيكو سيتي', 'ja' => 'メキシコシティ', 'ko' => '멕시코시티', 'zh' => '墨西哥城'],
        'miami' => ['en' => 'Miami', 'tr' => 'Miami', 'de' => 'Miami', 'fr' => 'Miami', 'es' => 'Miami', 'it' => 'Miami', 'pt' => 'Miami', 'ru' => 'Майами', 'ar' => 'ميامي', 'ja' => 'マイアミ', 'ko' => '마이애미', 'zh' => '迈阿密'],
        'milan' => ['en' => 'Milan', 'tr' => 'Milano', 'de' => 'Mailand', 'fr' => 'Milan', 'es' => 'Milán', 'it' => 'Milano', 'pt' => 'Milão', 'ru' => 'Милан', 'ar' => 'ميلانو', 'ja' => 'ミラノ', 'ko' => '밀라노', 'zh' => '米兰'],
        'montreal' => ['en' => 'Montréal', 'tr' => 'Montreal', 'de' => 'Montreal', 'fr' => 'Montréal', 'es' => 'Montreal', 'it' => 'Montréal', 'pt' => 'Montreal', 'ru' => 'Монреаль', 'ar' => 'مونتريال', 'ja' => 'モントリオール', 'ko' => '몬트리올', 'zh' => '蒙特利尔'],
        'munich' => ['en' => 'Munich', 'tr' => 'Münih', 'de' => 'München', 'fr' => 'Munich', 'es' => 'Múnich', 'it' => 'Monaco di Baviera', 'pt' => 'Munique', 'ru' => 'Мюнхен', 'ar' => 'ميونخ', 'ja' => 'ミュンヘン', 'ko' => '뮌헨', 'zh' => '慕尼黑'],
        'muscat' => ['en' => 'Muscat', 'tr' => 'Maskat', 'de' => 'Maskat', 'fr' => 'Mascate', 'es' => 'Mascate', 'it' => 'Mascate', 'pt' => 'Mascate', 'ru' => 'Маскат', 'ar' => 'مسقط', 'ja' => 'マスカット', 'ko' => '무스카트', 'zh' => '马斯喀特'],
        'mykonos' => ['en' => 'Mykonos', 'tr' => 'Mykonos', 'de' => 'Mykonos', 'fr' => 'Mykonos', 'es' => 'Mykonos', 'it' => 'Mykonos', 'pt' => 'Mykonos', 'ru' => 'Миконос', 'ar' => 'ميكونوس', 'ja' => 'ミコノス島', 'ko' => '미코노스', 'zh' => '米科诺斯岛'],
        'nairobi' => ['en' => 'Nairobi', 'tr' => 'Nairobi', 'de' => 'Nairobi', 'fr' => 'Nairobi', 'es' => 'Nairobi', 'it' => 'Nairobi', 'pt' => 'Nairobi', 'ru' => 'Найроби', 'ar' => 'نيروبي', 'ja' => 'ナイロビ', 'ko' => '나이로비', 'zh' => '内罗毕'],
        'naples' => ['en' => 'Naples', 'tr' => 'Napoli', 'de' => 'Neapel', 'fr' => 'Naples', 'es' => 'Nápoles', 'it' => 'Napoli', 'pt' => 'Nápoles', 'ru' => 'Неаполь', 'ar' => 'نابولي', 'ja' => 'ナポリ', 'ko' => '나폴리', 'zh' => '那不勒斯'],
        'new-orleans' => ['en' => 'New Orleans', 'tr' => 'New Orleans', 'de' => 'New Orleans', 'fr' => 'La Nouvelle-Orléans', 'es' => 'Nueva Orleans', 'it' => 'New Orleans', 'pt' => 'Nova Orleães', 'ru' => 'Новый Орлеан', 'ar' => 'نيو أورلينز', 'ja' => 'ニューオーリンズ', 'ko' => '뉴올리언스', 'zh' => '新奥尔良'],
        'new-york' => ['en' => 'New York', 'tr' => 'New York', 'de' => 'New York', 'fr' => 'New York', 'es' => 'Nueva York', 'it' => 'New York', 'pt' => 'Nova Iorque', 'ru' => 'Нью-Йорк', 'ar' => 'نيويورك', 'ja' => 'ニューヨーク', 'ko' => '뉴욕', 'zh' => '纽约'],
        'nice' => ['en' => 'Nice', 'tr' => 'Nice', 'de' => 'Nizza', 'fr' => 'Nice', 'es' => 'Niza', 'it' => 'Nizza', 'pt' => 'Nice', 'ru' => 'Ницца', 'ar' => 'نيس', 'ja' => 'ニース', 'ko' => '니스', 'zh' => '尼斯'],
        'orlando' => ['en' => 'Orlando', 'tr' => 'Orlando', 'de' => 'Orlando', 'fr' => 'Orlando', 'es' => 'Orlando', 'it' => 'Orlando', 'pt' => 'Orlando', 'ru' => 'Орландо', 'ar' => 'أورلاندو', 'ja' => 'オーランド', 'ko' => '올랜도', 'zh' => '奥兰多'],
        'osaka' => ['en' => 'Osaka', 'tr' => 'Osaka', 'de' => 'Osaka', 'fr' => 'Osaka', 'es' => 'Osaka', 'it' => 'Osaka', 'pt' => 'Osaka', 'ru' => 'Осака', 'ar' => 'أوساكا', 'ja' => '大阪', 'ko' => '오사카', 'zh' => '大阪'],
        'oslo' => ['en' => 'Oslo', 'tr' => 'Oslo', 'de' => 'Oslo', 'fr' => 'Oslo', 'es' => 'Oslo', 'it' => 'Oslo', 'pt' => 'Oslo', 'ru' => 'Осло', 'ar' => 'أوسلو', 'ja' => 'オスロ', 'ko' => '오슬로', 'zh' => '奥斯陆'],
        'palermo' => ['en' => 'Palermo', 'tr' => 'Palermo', 'de' => 'Palermo', 'fr' => 'Palerme', 'es' => 'Palermo', 'it' => 'Palermo', 'pt' => 'Palermo', 'ru' => 'Палермо', 'ar' => 'باليرمو', 'ja' => 'パレルモ', 'ko' => '팔레르모', 'zh' => '巴勒莫'],
        'pamukkale' => ['en' => 'Pamukkale', 'tr' => 'Pamukkale', 'de' => 'Pamukkale', 'fr' => 'Pamukkale', 'es' => 'Pamukkale', 'it' => 'Pamukkale', 'pt' => 'Pamukkale', 'ru' => 'Памуккале', 'ar' => 'باموكالي', 'ja' => 'パムッカレ', 'ko' => '파묵칼레', 'zh' => '棉花堡'],
        'petra' => ['en' => 'Petra', 'tr' => 'Petra', 'de' => 'Petra', 'fr' => 'Pétra', 'es' => 'Petra', 'it' => 'Petra', 'pt' => 'Petra', 'ru' => 'Петра', 'ar' => 'البتراء', 'ja' => 'ペトラ', 'ko' => '페트라', 'zh' => '佩特拉'],
        'phuket' => ['en' => 'Phuket', 'tr' => 'Phuket', 'de' => 'Phuket', 'fr' => 'Phuket', 'es' => 'Phuket', 'it' => 'Phuket', 'pt' => 'Phuket', 'ru' => 'Пхукет', 'ar' => 'بوكيت', 'ja' => 'プーケット', 'ko' => '푸켓', 'zh' => '普吉岛'],
        'punta-cana' => ['en' => 'Punta Cana', 'tr' => 'Punta Cana', 'de' => 'Punta Cana', 'fr' => 'Punta Cana', 'es' => 'Punta Cana', 'it' => 'Punta Cana', 'pt' => 'Punta Cana', 'ru' => 'Пунта-Кана', 'ar' => 'بونتا كانا', 'ja' => 'プンタ・カナ', 'ko' => '푼타카나', 'zh' => '蓬塔卡纳'],
        'queenstown' => ['en' => 'Queenstown', 'tr' => 'Queenstown', 'de' => 'Queenstown', 'fr' => 'Queenstown', 'es' => 'Queenstown', 'it' => 'Queenstown', 'pt' => 'Queenstown', 'ru' => 'Квинстаун', 'ar' => 'كوينزتاون', 'ja' => 'クイーンズタウン', 'ko' => '퀸스타운', 'zh' => '皇后镇'],
        'reykjavik' => ['en' => 'Reykjavík', 'tr' => 'Reykjavik', 'de' => 'Reykjavík', 'fr' => 'Reykjavik', 'es' => 'Reikiavik', 'it' => 'Reykjavík', 'pt' => 'Reykjavík', 'ru' => 'Рейкьявик', 'ar' => 'ريكيافيك', 'ja' => 'レイキャビク', 'ko' => '레이캬비크', 'zh' => '雷克雅未克'],
        'rhodes' => ['en' => 'Rhodes', 'tr' => 'Rodos', 'de' => 'Rhodos', 'fr' => 'Rhodes', 'es' => 'Rodas', 'it' => 'Rodi', 'pt' => 'Rodes', 'ru' => 'Родос', 'ar' => 'رودس', 'ja' => 'ロドス島', 'ko' => '로도스', 'zh' => '罗得岛'],
        'rio-de-janeiro' => ['en' => 'Rio de Janeiro', 'tr' => 'Rio de Janeiro', 'de' => 'Rio de Janeiro', 'fr' => 'Rio de Janeiro', 'es' => 'Río de Janeiro', 'it' => 'Rio de Janeiro', 'pt' => 'Rio de Janeiro', 'ru' => 'Рио-де-Жанейро', 'ar' => 'ريو دي جانيرو', 'ja' => 'リオデジャネイロ', 'ko' => '리우데자네이루', 'zh' => '里约热内卢'],
        'rovaniemi' => ['en' => 'Rovaniemi', 'tr' => 'Rovaniemi', 'de' => 'Rovaniemi', 'fr' => 'Rovaniemi', 'es' => 'Rovaniemi', 'it' => 'Rovaniemi', 'pt' => 'Rovaniemi', 'ru' => 'Рованиеми', 'ar' => 'روفانييمي', 'ja' => 'ロヴァニエミ', 'ko' => '로바니에미', 'zh' => '罗瓦涅米'],
        'salzburg' => ['en' => 'Salzburg', 'tr' => 'Salzburg', 'de' => 'Salzburg', 'fr' => 'Salzbourg', 'es' => 'Salzburgo', 'it' => 'Salisburgo', 'pt' => 'Salzburgo', 'ru' => 'Зальцбург', 'ar' => 'سالزبورغ', 'ja' => 'ザルツブルク', 'ko' => '잘츠부르크', 'zh' => '萨尔茨堡'],
        'san-diego' => ['en' => 'San Diego', 'tr' => 'San Diego', 'de' => 'San Diego', 'fr' => 'San Diego', 'es' => 'San Diego', 'it' => 'San Diego', 'pt' => 'San Diego', 'ru' => 'Сан-Диего', 'ar' => 'سان دييغو', 'ja' => 'サンディエゴ', 'ko' => '샌디에이고', 'zh' => '圣迭戈'],
        'san-francisco' => ['en' => 'San Francisco', 'tr' => 'San Francisco', 'de' => 'San Francisco', 'fr' => 'San Francisco', 'es' => 'San Francisco', 'it' => 'San Francisco', 'pt' => 'São Francisco', 'ru' => 'Сан-Франциско', 'ar' => 'سان فرانسيسكو', 'ja' => 'サンフランシスコ', 'ko' => '샌프란시스코', 'zh' => '旧金山'],
        'santorini' => ['en' => 'Santorini', 'tr' => 'Santorini', 'de' => 'Santorin', 'fr' => 'Santorin', 'es' => 'Santorini', 'it' => 'Santorini', 'pt' => 'Santorini', 'ru' => 'Санторини', 'ar' => 'سانتوريني', 'ja' => 'サントリーニ島', 'ko' => '산토리니', 'zh' => '圣托里尼'],
        'seoul' => ['en' => 'Seoul', 'tr' => 'Seul', 'de' => 'Seoul', 'fr' => 'Séoul', 'es' => 'Seúl', 'it' => 'Seul', 'pt' => 'Seul', 'ru' => 'Сеул', 'ar' => 'سول', 'ja' => 'ソウル', 'ko' => '서울', 'zh' => '首尔'],
        'shanghai' => ['en' => 'Shanghai', 'tr' => 'Şanghay', 'de' => 'Shanghai', 'fr' => 'Shanghai', 'es' => 'Shanghái', 'it' => 'Shanghai', 'pt' => 'Xangai', 'ru' => 'Шанхай', 'ar' => 'شانغهاي', 'ja' => '上海', 'ko' => '상하이', 'zh' => '上海'],
        'sharm-el-sheikh' => ['en' => 'Sharm El Sheikh', 'tr' => 'Şarm El Şeyh', 'de' => 'Scharm El-Scheich', 'fr' => 'Charm el-Cheikh', 'es' => 'Sharm el-Sheij', 'it' => 'Sharm el-Sheikh', 'pt' => 'Sharm el-Sheikh', 'ru' => 'Шарм-эш-Шейх', 'ar' => 'شرم الشيخ', 'ja' => 'シャルム・エル・シェイク', 'ko' => '샤름엘셰이크', 'zh' => '沙姆沙伊赫'],
        'siem-reap' => ['en' => 'Siem Reap', 'tr' => 'Siem Reap', 'de' => 'Siem Reap', 'fr' => 'Siem Reap', 'es' => 'Siem Reap', 'it' => 'Siem Reap', 'pt' => 'Siem Reap', 'ru' => 'Сиемреап', 'ar' => 'سيام ريب', 'ja' => 'シェムリアップ', 'ko' => '씨엠립', 'zh' => '暹粒'],
        'singapore' => ['en' => 'Singapore', 'tr' => 'Singapur', 'de' => 'Singapur', 'fr' => 'Singapour', 'es' => 'Singapur', 'it' => 'Singapore', 'pt' => 'Singapura', 'ru' => 'Сингапур', 'ar' => 'سنغافورة', 'ja' => 'シンガポール', 'ko' => '싱가포르', 'zh' => '新加坡'],
        'sorrento' => ['en' => 'Sorrento', 'tr' => 'Sorrento', 'de' => 'Sorrent', 'fr' => 'Sorrente', 'es' => 'Sorrento', 'it' => 'Sorrento', 'pt' => 'Sorrento', 'ru' => 'Сорренто', 'ar' => 'سورينتو', 'ja' => 'ソレント', 'ko' => '소렌토', 'zh' => '索伦托'],
        'split' => ['en' => 'Split', 'tr' => 'Split', 'de' => 'Split', 'fr' => 'Split', 'es' => 'Split', 'it' => 'Spalato', 'pt' => 'Split', 'ru' => 'Сплит', 'ar' => 'سبليت', 'ja' => 'スプリト', 'ko' => '스플리트', 'zh' => '斯普利特'],
        'taipei' => ['en' => 'Taipei', 'tr' => 'Taipei', 'de' => 'Taipeh', 'fr' => 'Taipei', 'es' => 'Taipéi', 'it' => 'Taipei', 'pt' => 'Taipé', 'ru' => 'Тайбэй', 'ar' => 'تايبيه', 'ja' => '台北', 'ko' => '타이베이', 'zh' => '台北'],
        'tallinn' => ['en' => 'Tallinn', 'tr' => 'Tallinn', 'de' => 'Tallinn', 'fr' => 'Tallinn', 'es' => 'Tallin', 'it' => 'Tallinn', 'pt' => 'Tallinn', 'ru' => 'Таллин', 'ar' => 'تالين', 'ja' => 'タリン', 'ko' => '탈린', 'zh' => '塔林'],
        'tenerife' => ['en' => 'Tenerife', 'tr' => 'Tenerife', 'de' => 'Teneriffa', 'fr' => 'Tenerife', 'es' => 'Tenerife', 'it' => 'Tenerife', 'pt' => 'Tenerife', 'ru' => 'Тенерифе', 'ar' => 'تينيريفي', 'ja' => 'テネリフェ島', 'ko' => '테네리페', 'zh' => '特内里费岛'],
        'toronto' => ['en' => 'Toronto', 'tr' => 'Toronto', 'de' => 'Toronto', 'fr' => 'Toronto', 'es' => 'Toronto', 'it' => 'Toronto', 'pt' => 'Toronto', 'ru' => 'Торонто', 'ar' => 'تورونتو', 'ja' => 'トロント', 'ko' => '토론토', 'zh' => '多伦多'],
        'tromso' => ['en' => 'Tromsø', 'tr' => 'Tromsø', 'de' => 'Tromsø', 'fr' => 'Tromsø', 'es' => 'Tromsø', 'it' => 'Tromsø', 'pt' => 'Tromsø', 'ru' => 'Тромсё', 'ar' => 'ترومسو', 'ja' => 'トロムソ', 'ko' => '트롬쇠', 'zh' => '特罗姆瑟'],
        'valencia-es' => ['en' => 'Valencia', 'tr' => 'Valensiya', 'de' => 'Valencia', 'fr' => 'Valence', 'es' => 'Valencia', 'it' => 'Valencia', 'pt' => 'Valência', 'ru' => 'Валенсия', 'ar' => 'فالنسيا', 'ja' => 'バレンシア', 'ko' => '발렌시아', 'zh' => '巴伦西亚'],
        'valletta' => ['en' => 'Valletta', 'tr' => 'Valletta', 'de' => 'Valletta', 'fr' => 'La Valette', 'es' => 'La Valeta', 'it' => 'La Valletta', 'pt' => 'Valeta', 'ru' => 'Валлетта', 'ar' => 'فاليتا', 'ja' => 'バレッタ', 'ko' => '발레타', 'zh' => '瓦莱塔'],
        'vancouver' => ['en' => 'Vancouver', 'tr' => 'Vancouver', 'de' => 'Vancouver', 'fr' => 'Vancouver', 'es' => 'Vancouver', 'it' => 'Vancouver', 'pt' => 'Vancouver', 'ru' => 'Ванкувер', 'ar' => 'فانكوفر', 'ja' => 'バンクーバー', 'ko' => '밴쿠버', 'zh' => '温哥华'],
        'warsaw' => ['en' => 'Warsaw', 'tr' => 'Varşova', 'de' => 'Warschau', 'fr' => 'Varsovie', 'es' => 'Varsovia', 'it' => 'Varsavia', 'pt' => 'Varsóvia', 'ru' => 'Варшава', 'ar' => 'وارسو', 'ja' => 'ワルシャワ', 'ko' => '바르샤바', 'zh' => '华沙'],
        'washington' => ['en' => 'Washington, D.C.', 'tr' => 'Washington', 'de' => 'Washington, D.C.', 'fr' => 'Washington', 'es' => 'Washington D. C.', 'it' => 'Washington', 'pt' => 'Washington, D.C.', 'ru' => 'Вашингтон', 'ar' => 'واشنطن', 'ja' => 'ワシントンD.C.', 'ko' => '워싱턴 D.C.', 'zh' => '华盛顿'],
        'zanzibar' => ['en' => 'Zanzibar', 'tr' => 'Zanzibar', 'de' => 'Sansibar', 'fr' => 'Zanzibar', 'es' => 'Zanzíbar', 'it' => 'Zanzibar', 'pt' => 'Zanzibar', 'ru' => 'Занзибар', 'ar' => 'زنجبار', 'ja' => 'ザンジバル', 'ko' => '잔지바르', 'zh' => '桑给巴尔'],
        'zurich' => ['en' => 'Zürich', 'tr' => 'Zürih', 'de' => 'Zürich', 'fr' => 'Zurich', 'es' => 'Zúrich', 'it' => 'Zurigo', 'pt' => 'Zurique', 'ru' => 'Цюрих', 'ar' => 'زيورخ', 'ja' => 'チューリッヒ', 'ko' => '취리히', 'zh' => '苏黎世'],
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
