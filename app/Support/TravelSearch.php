<?php

namespace App\Support;

/**
 * Aramada seyahat sayfaları (şimdilik oteller): "roma otel", "hotels in rome", "where to stay in Paris" şehrin otel sayfasını,
 * yalnızca "otel" yazılınca /hotels'i bulur. Tek tek otel aranmaz. Aranan şey otelle ilgili değilse hiçbir şey eklenmez:
 * diğer sonuçlar ve sıraları olduğu gibi kalır. Yeni tür (araba) için WORDS, PHRASES ve LABELS'a satır eklenir.
 */
class TravelSearch
{
    /** Türü anlatan kelimeler, 12 dilde (SearchEngine::flat ile sadeleşir: aksan ve büyük harf önemsiz) */
    private const WORDS = [
        TravelLinks::HOTEL => [
            'hotel', 'hotels', 'hostel', 'hostels', 'motel', 'motels', 'aparthotel', 'accommodation', 'accommodations', 'accomodation', 'lodging', 'stay', 'stays',
            'otel', 'oteli', 'oteller', 'otelleri', 'otelde', 'konaklama', 'konaklamak', 'pansiyon', 'pansiyonlar', 'pansiyonlari',
            'unterkunft', 'unterkünfte', 'übernachtung', 'übernachtungen', 'übernachten', 'pension',
            'hoteles', 'hostal', 'hostales', 'alojamiento', 'alojamientos', 'alojarse', 'hospedaje', 'hospedarse',
            'hôtel', 'hôtels', 'hébergement', 'hébergements', 'auberge', 'auberges',
            'albergo', 'alberghi', 'alloggio', 'alloggi', 'ostello', 'ostelli',
            'hotéis', 'alojamento', 'alojamentos', 'hospedagem', 'hospedagens', 'pousada', 'pousadas',
            'فندق', 'فنادق', 'الفنادق', 'الفندق', 'إقامة', 'الإقامة', 'اقامة', 'الاقامة',
            'отель', 'отели', 'отелей', 'отеля', 'отелях', 'гостиница', 'гостиницы', 'гостиницу', 'гостиниц', 'гостиницах', 'хостел', 'хостелы', 'жилье', 'проживание',
            'ホテル', '宿泊', '旅館', '宿',
            '酒店', '宾馆', '旅馆', '旅店', '住宿', '饭店', '飯店', '民宿',
            '호텔', '숙소', '숙박',
        ],
    ];

    /** Kelime kelime bakılınca anlaşılmayan kalıplar ("nerede kalınır") */
    private const PHRASES = [
        TravelLinks::HOTEL => [
            'where to stay', 'where should i stay', 'where can i stay', 'where to sleep', 'places to stay', 'place to stay', 'areas to stay', 'area to stay',
            'nerede kalınır', 'nerede kalmalı', 'nerede kalinmali', 'nerede konaklanır', 'nerede kalabilirim', 'nerede kalsam', 'kalınacak yerler', 'kalınacak yer', 'konaklanacak yerler',
            'wo übernachten', 'wo wohnen', 'wo schlafen',
            'dónde alojarse', 'dónde dormir', 'dónde quedarse', 'dónde hospedarse',
            'où dormir', 'où loger', 'où séjourner',
            'dove dormire', 'dove alloggiare', 'dove soggiornare',
            'onde ficar', 'onde dormir', 'onde se hospedar',
            'أين تقيم', 'اين تقيم', 'أين أقيم', 'مكان الإقامة',
            'где остановиться', 'где жить', 'где переночевать',
            'どこに泊まる', '泊まる場所', '泊まる',
            '住在哪里', '住哪里', '哪里住', '住哪',
            '어디서 묵을까', '묵을 곳', '어디에서 묵',
        ],
    ];

    /** Şehri değiştirmeyen kelimeler: "best hotels in Rome city center" */
    private const FILLER = ['best', 'top', 'good', 'nice', 'cheap', 'budget', 'luxury', 'boutique', 'book', 'booking', 'reserve', 'reservation', 'find', 'deal', 'price', 'city',
        'center', 'centre', 'downtown', 'area', 'place', 'family', 'room', 'en', 'iyi', 'güzel', 'ucuz', 'uygun', 'lüks', 'butik', 'rezervasyon', 'fiyat', 'fiyatları', 'merkez', 'merkezi',
        'merkezinde', 'tavsiye', 'tavsiyeleri', 'öneri', 'önerileri', 'yer', 'yerler', 'beste', 'günstig', 'günstige', 'buchen', 'zentrum', 'mejores', 'baratos', 'reservar', 'centro',
        'meilleurs', 'réserver', 'migliori', 'economici', 'prenotare', 'melhores', 'em', 'no', 'na', 'à', 'au', 'aux', 'dans', 'al', 'nel', 'nella', 'zu', 'bei',
        'في', 'أفضل', 'افضل', 'حجز', 'в', 'во', 'лучшие', 'недорогие', 'забронировать'];

    /** Boşluksuz yazılarda şehir adına yapışan ekler: ローマの, 파리에서 */
    private const PARTICLES = '(?:の|で|に|的|在|에서|에|의)';

    private const LABELS = [TravelLinks::HOTEL => ['city' => 'hotels.title_city', 'all' => 'hotels.nav', 'all_sub' => 'travel.hotel.search_all', 'route' => 'hotels']];

    /** @return array<string, string> arama sonucu türü → grup başlığı */
    public static function groups(): array
    {
        return array_map(fn ($label) => __($label['all']), self::LABELS);
    }

    /** @return list<array> arama sonucu kartları (SearchEngine belgesiyle aynı biçimde); ilgisiz aramada boş */
    public static function find(string $query, int $limit = 24): array
    {
        $found = [];
        foreach (self::LABELS as $type => $label) {
            $place = self::place($type, $query);
            if ($place === null || !TravelLinks::available($type)) {
                continue;
            }
            if ($place === '') {
                $found[] = ['type' => $type, 'title' => __($label['all']), 'sub' => __($label['all_sub']), 'img' => null, 'url' => [$label['route'] . '.index', null]];

                continue;
            }
            foreach (array_slice(self::cities($place), 0, $limit) as $city) {
                $found[] = self::cityPage($type, $city);
            }
        }

        return $found;
    }

    /** Yalnızca şehir adı yazılınca ("roma") o şehrin sayfaları; birden çok şehir ya da ülke adıysa boş */
    public static function forCityName(string $query): array
    {
        $found = [];
        foreach (array_keys(self::LABELS) as $type) {
            if (self::place($type, $query) !== null || !TravelLinks::available($type)) {
                continue;
            }
            $cities = self::cities(trim(SearchEngine::flat(mb_substr($query, 0, 120))));
            if (count($cities) === 1) {
                $found[] = self::cityPage($type, $cities[0]);
            }
        }

        return $found;
    }

    private static function cityPage(string $type, array $city): array
    {
        $label = self::LABELS[$type];

        return ['type' => $type, 'title' => __($label['city'], ['city' => $city['title']]), 'url' => [$label['route'] . '.city', $city['url'][1]]] + $city;
    }

    /** Aramadan tür kelimeleri çıkınca kalan yer adı; aramada tür kelimesi yoksa null, yalnızca tür yazıldıysa "" */
    private static function place(string $type, string $query): ?string
    {
        static $patterns = [];
        [$spaced, $joined, $filler] = $patterns[$type] ??= self::patterns($type);

        $rest = preg_replace([$spaced, $joined], ' ', SearchEngine::flat(mb_substr($query, 0, 120)), -1, $count);

        return $count ? trim(preg_replace('/\s+/u', ' ', preg_replace($filler, ' ', $rest))) : null;
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function patterns(string $type): array
    {
        $list = collect([...self::PHRASES[$type], ...self::WORDS[$type]])->map(fn ($word) => SearchEngine::flat($word))
            ->unique()->sortByDesc(fn ($word) => mb_strlen($word))->map(fn ($word) => preg_quote($word, '~'));
        [$joined, $spaced] = $list->partition(fn ($word) => preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}]/u', $word) === 1);
        $particle = SearchEngine::flat(self::PARTICLES);
        $filler = collect(self::FILLER)->map(fn ($word) => preg_quote(SearchEngine::flat($word), '~'))->unique()->implode('|');

        return [
            '~(?<![\p{L}\p{N}])(?:' . $spaced->implode('|') . ')(?![\p{L}\p{N}])~u',
            '~' . $particle . '?\s*(?:' . $joined->implode('|') . ')' . $particle . '?~u',
            // yıl ve noktalama da şehir değildir
            '~(?<![\p{L}\p{N}])(?:' . $filler . '|20\d\d)(?![\p{L}\p{N}])|[^\p{L}\p{N}\p{M}\s]+~u',
        ];
    }

    /** Yer adının tamamına uyan şehirler (ülke adı da olur: "hotels in italy") */
    private static function cities(string $place): array
    {
        // olduğu gibi, sonra ekli yazılış: "pariste", "в москве" (Rusçada son bir-iki harf atılır)
        $tries = [$place, preg_replace('~(?<=\p{L}{3})(?:[dt][ae](?:ki)?|n[dt][ae])(?!\p{L})~u', '', $place)];
        if (preg_match('/\p{Cyrillic}/u', $place)) {
            array_push($tries, preg_replace('~(?<=\p{L}{3})\p{L}(?!\p{L})~u', '', $place), preg_replace('~(?<=\p{L}{3})\p{L}{2}(?!\p{L})~u', '', $place));
        }
        foreach (array_unique($tries) as $try) {
            $full = array_values(array_filter(SearchIndex::cities()->search($try)['results'], fn ($city) => $city['full']));
            if ($full !== []) {
                return $full;
            }
        }

        return [];
    }
}
