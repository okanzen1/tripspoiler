<?php

namespace App\Support;

/**
 * Site araması: puanlı, yazım hatasına dayanıklı arama (dış servis yok; dizin PHP dizisi, App\Support\SearchIndex hazırlar).
 *
 * Belge: ['type', 'title', 'sub', 'img', 'url' => [route adı, değer], 'rank' (0-1 popülerlik), 'f' => [alan => metin]]
 *
 * Her aramada dosyadan yüklenir, o yüzden saklanan hali küçüktür: aranan metinler ('f') saklanmaz, kelime → belge listeleri
 * ve kartlar sıkışık metin olarak durur, yalnızca aramada geçenler açılır.
 * Alanlar ve ağırlıkları WEIGHTS'te: başlıkta geçen kelime en değerli, sonra şehir, gezilecek yer adı, tür…
 *
 * Arama:
 *  - Kelimeler sadeleşir (küçük harf, aksansız, "ı" → "i", çoğul eki: tickets = ticket, museums = museum).
 *  - Her kelime için: birebir > eş anlamlı (ticket = entry = admission = bilet…) > yazmaya devam (ista → istanbul)
 *    > yazım hatası (eifel → eiffel, colloseum → colosseum).
 *  - Aranan bütün kelimeleri içeren sonuçlar önce gelir; hiçbiri hepsini içermiyorsa bir eksik olanlar gösterilir.
 *  - "things", "guide", "best" gibi zayıf kelimeler sonucu daraltmaz, sadece sıralamaya az katkı verir.
 *  - Çince/Japonca/Korece gibi boşluksuz yazılarda kelime içinde geçme aranır.
 */
class SearchEngine
{
    public const WEIGHTS = ['title' => 10.0, 'place' => 6.0, 'city' => 6.0, 'kw' => 4.0, 'country' => 3.0, 'tags' => 3.0, 'desc' => 1.0];

    /** Sonucu daraltmayan kelimeler (sıralamaya az katkı) */
    private const WEAK = ['thing', 'things', 'do', 'visit', 'visiting', 'guide', 'travel', 'best', 'top', 'see', 'worth', 'tip', 'tips',
        'yapilacak', 'yapilacaklar', 'gezilecek', 'yer', 'yerler', 'rehber', 'rehberi', 'en', 'iyi', 'gezi'];

    /** Hiç aranmayan kelimeler */
    private const STOP = ['the', 'a', 'an', 'of', 'in', 'on', 'at', 'to', 'for', 'and', 'or', 'with', 'from', 'by', 'is', 'are', 'it', 'how', 'what',
        'my', 'your', 'near', 'de', 'la', 'le', 'el', 'los', 'las', 'les', 'des', 'du', 'di', 'da', 'del', 'der', 'die', 'das', 'und', 'im',
        've', 'ile', 'icin', 'bir', 'mi', 'mu', 'ne', 'nasil', 'et', 'e', 'y', 'o', 'i'];

    /** Eş anlamlılar (sadeleşmiş hâlleri) */
    private const SYNONYMS = [
        ['ticket', 'entry', 'admission', 'entrance', 'bilet', 'bileti', 'billet', 'biglietto', 'entrada', 'ingresso', 'eintritt', 'giris'],
        ['museum', 'muze', 'muzesi', 'museo', 'musee', 'muzeum'],
        ['tour', 'excursion', 'tur', 'turu', 'visite', 'fuhrung', 'gezisi'],
        ['cruise', 'boat', 'tekne', 'bateau', 'barco', 'crociera', 'croisiere', 'ferry'],
        ['pass', 'card', 'kart', 'karti', 'tessera', 'tarjeta'],
        ['palace', 'saray', 'sarayi', 'palacio', 'palais', 'palazzo', 'palast'],
        ['mosque', 'cami', 'camii', 'mezquita', 'mosquee', 'moschea', 'moschee'],
        ['skip', 'priority', 'fast', 'fasttrack'],
        ['free', 'ucretsiz', 'gratis', 'gratuit', 'kostenlos'],
        ['food', 'culinary', 'gastronomy', 'yemek', 'lezzet'],
        ['airport', 'havalimani', 'havaalani', 'aeropuerto', 'aeroport', 'aeroporto', 'flughafen'],
        ['castle', 'kale', 'kalesi', 'castillo', 'chateau', 'castello', 'schloss', 'burg'],
        ['church', 'cathedral', 'kilise', 'katedral', 'iglesia', 'eglise', 'chiesa', 'kirche', 'dom'],
        ['day', 'daytrip', 'gunubirlik'],
        ['night', 'evening', 'gece', 'aksam'],
        ['kid', 'child', 'family', 'cocuk', 'aile'],
    ];

    /** Alan ağırlıkları (kelime listelerinde sıra numarasıyla) */
    private const LEVELS = [10.0, 6.0, 4.0, 3.0, 1.0];

    /** @var array<string, string> kelime → belgeler ve en yüksek alan ağırlığı: her biri 4 bayt (belge × 8 + LEVELS sırası) */
    private array $postings = [];

    /** @var array<string, string> ilk harf → kelimeler, satır satır (yazmaya devam ve yazım hatası araması için) */
    private array $byFirst = [];

    /** @var array<int, string> belge → sade başlık (tam ifade bonusu ve boşluksuz diller için) */
    private array $titles = [];

    /** @var list<string> sade şehir/yer metinleri (boşluksuz diller için); aynı şehrin belgeleri aynı metni paylaşır */
    private array $places = [];

    /** @var array<int, int> belge → $places sırası */
    private array $placeOf = [];

    /** @var array<int, string> belge → tür */
    private array $types = [];

    /** @var array<int, float> belge → popülerlik */
    private array $ranks = [];

    /** @var array<int, string> belge → kart (JSON) */
    private array $cards = [];

    /** @var array<string, true> şehir adlarının kelimeleri (aramada şehir adı geçerse sonuç o şehirden olmalı) */
    private array $cityNames = [];

    private static ?array $synonymMap = null;

    /** @param list<array> $docs */
    public function __construct(array $docs)
    {
        $postings = [];
        $places = [];
        $tokens = []; // aynı metin (şehir, ülke adları) binlerce belgede geçer: bir kez bölünür
        foreach ($docs as $i => $doc) {
            foreach ($doc['f'] as $field => $text) {
                $weight = self::WEIGHTS[$field] ?? 1.0;
                $words = $field === 'city' || $field === 'country' ? $tokens[$text] ??= self::tokens((string) $text) : self::tokens((string) $text);
                foreach ($words as $token) {
                    if (($postings[$token][$i] ?? 0) < $weight) {
                        $postings[$token][$i] = $weight;
                    }
                }
            }
            $this->titles[$i] = self::flat($doc['f']['title'] ?? '');
            $this->placeOf[$i] = $places[($doc['f']['city'] ?? '') . ' ' . ($doc['f']['place'] ?? '')] ??= count($places);
            $this->types[$i] = $doc['type'];
            $this->ranks[$i] = (float) ($doc['rank'] ?? 0);
            if ($doc['type'] === 'city') {
                foreach (self::tokens((string) ($doc['f']['city'] ?? $doc['f']['title'] ?? '')) as $token) {
                    $this->cityNames[$token] = true;
                }
            }
            unset($doc['f']);
            $this->cards[$i] = json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }
        $this->places = array_map(fn ($text) => self::flat((string) $text), array_keys($places));
        $byFirst = [];
        foreach ($postings as $token => $found) {
            $packed = '';
            foreach ($found as $doc => $weight) {
                $packed .= pack('V', $doc * 8 + array_search($weight, self::LEVELS, true));
            }
            $this->postings[$token] = $packed;
            $byFirst[mb_substr((string) $token, 0, 1)][] = (string) $token;
        }
        $this->byFirst = array_map(fn ($words) => implode("\n", $words), $byFirst);
    }

    public function count(): int
    {
        return count($this->types);
    }

    /** @return list<string> bu harfle başlayan kelimeler */
    private function wordsBy(string $first): array
    {
        return isset($this->byFirst[$first]) ? explode("\n", $this->byFirst[$first]) : [];
    }

    /**
     * Sonuçta 'full': aranan bütün kelimeler bu belgede geçiyor.
     *
     * @return array{results: list<array>, corrected: ?string, partial: bool}
     */
    public function search(string $query, int $limit = 200): array
    {
        $query = trim(mb_substr($query, 0, 120));
        $flatQuery = self::flat($query);
        $words = array_slice(array_values(array_unique(self::tokens($query))), 0, 8);
        $cjk = self::cjkRuns($query);

        if ($words === [] && $cjk === []) {
            return ['results' => [], 'corrected' => null, 'partial' => false];
        }

        $strong = array_values(array_filter($words, fn ($w) => !in_array($w, self::WEAK, true)));
        if ($strong === [] && $cjk === []) {
            $strong = $words;
        }
        $weak = array_values(array_diff($words, $strong));

        $scores = [];   // belge → puan
        $coverage = []; // belge → eşleşen güçlü kelime (açıklamada geçmesi yarım sayılır)
        $mustHave = []; // belge → aramadaki şehir adlarından eşleştikleri
        $corrections = [];
        $cityWords = array_values(array_filter($strong, fn ($w) => isset($this->cityNames[$w])));

        $total = max(1, count($this->types));
        $matched = [];  // belge → eşleştiği kelimeler
        $rarest = null; // en az belgede geçen (en belirleyici) kelime
        $rarestCount = PHP_INT_MAX;
        foreach ($strong as $word) {
            [$hits, $fix] = $this->match($word);
            if ($hits !== [] && count($hits) < $rarestCount) {
                [$rarest, $rarestCount] = [$word, count($hits)];
            }
            if ($fix !== null) {
                $corrections[$word] = $fix;
            }
            // nadir kelime daha belirleyici (bosphorus > tour): az belgede geçen kelimenin puanı yükselir
            $rarity = 1 + log($total / (1 + count($hits))) / 3;
            foreach ($hits as $doc => [$score, $weight]) {
                $scores[$doc] = ($scores[$doc] ?? 0) + $score * $rarity;
                $coverage[$doc] = ($coverage[$doc] ?? 0) + ($weight >= 3 ? 1 : 0.5);
                $matched[$doc][$word] = true;
                if (in_array($word, $cityWords, true) && $weight >= self::WEIGHTS['city']) {
                    $mustHave[$doc] = ($mustHave[$doc] ?? 0) + 1;
                }
            }
        }

        // Boşluksuz yazılar (东京, 런던, 東京タワー): başlıkta / şehirde geçme
        foreach ($cjk as $run) {
            foreach ($this->titles as $doc => $title) {
                $score = str_contains($title, $run) ? self::WEIGHTS['title'] : (str_contains($this->places[$this->placeOf[$doc]], $run) ? self::WEIGHTS['city'] : 0);
                if ($score > 0) {
                    $scores[$doc] = ($scores[$doc] ?? 0) + $score;
                    $coverage[$doc] = ($coverage[$doc] ?? 0) + 1;
                }
            }
        }

        $need = count($strong) + count($cjk);
        foreach ($weak as $word) {
            foreach ($this->match($word)[0] as $doc => [$score]) {
                if (isset($scores[$doc])) {
                    $scores[$doc] += $score * 0.3;
                }
            }
        }

        // Aday: aranan kelimelerin hepsi ya da (2+ kelimede) en az yarısı; aramada şehir adı varsa sonuç o şehirden olmalı
        $typeBonus = ['city' => 3.0, 'attraction' => 2.0, 'activity' => 1.5, 'blog' => 0.0];
        $ranked = [];
        $eligible = fn ($doc) => ($mustHave[$doc] ?? 0) >= count($cityWords);
        $anyFull = (bool) array_filter($coverage, fn ($cov, $doc) => $cov >= $need && $eligible($doc), ARRAY_FILTER_USE_BOTH);
        foreach ($coverage as $doc => $cov) {
            $full = $cov >= $need;
            if ($cov < ($need >= 2 ? $need / 2 : $need) || !$eligible($doc)
                // tam eşleşen varsa yarım eşleşen ancak en belirleyici kelimeyi içeriyorsa (ayasofya bilet → Eyfel bileti değil)
                || (!$full && $anyFull && $rarest !== null && !isset($matched[$doc][$rarest]))) {
                continue;
            }
            $score = $scores[$doc] * ($cov / $need) ** 2 + ($full ? 6 : 0) + ($typeBonus[$this->types[$doc]] ?? 0) + 2 * $this->ranks[$doc];
            // aranan ifadenin tamamı başlıkta: güçlü bonus; başlık tam olarak aranan şey (şehir adı gibi): daha güçlü
            if ($flatQuery !== '' && str_contains($this->titles[$doc], $flatQuery)) {
                $score += $this->titles[$doc] === $flatQuery ? 30 : 12;
            }
            $ranked[] = [$score, $doc, $full];
        }
        $partial = $ranked !== [] && !$anyFull;
        usort($ranked, fn ($a, $b) => $b[0] <=> $a[0] ?: $a[1] <=> $b[1]);

        $results = array_map(fn ($r) => json_decode($this->cards[$r[1]], true) + ['score' => round($r[0], 2), 'full' => $r[2]], array_slice($ranked, 0, $limit));

        // Yazım hatası düzeltildiyse "şunu mu demek istediniz" için düzeltilmiş arama
        $corrected = null;
        if ($corrections !== [] && $results !== []) {
            $corrected = implode(' ', array_map(fn ($w) => $corrections[$w] ?? $w, $words));
        }

        return ['results' => $results, 'corrected' => $corrected, 'partial' => $partial];
    }

    /**
     * Bir kelimenin eşleştiği belgeler ve puanları; yazım hatası düzeltmesi yapıldıysa düzeltilmiş kelime.
     *
     * @return array{0: array<int, array{0: float, 1: float}>, 1: ?string}
     */
    private function match(string $word): array
    {
        $candidates = []; // kelime → katsayı

        if (isset($this->postings[$word])) {
            $candidates[$word] = 1.0;
        }
        foreach (self::synonymsOf($word) as $syn) {
            if (isset($this->postings[$syn])) {
                $candidates[$syn] = max($candidates[$syn] ?? 0, 0.8);
            }
        }
        // yazmaya devam ediyor (ista → istanbul): en fazla 40 kelime, kısa olanlar önce
        if (mb_strlen($word) >= 3) {
            $prefixed = [];
            foreach ($this->wordsBy(mb_substr($word, 0, 1)) as $token) {
                if ($token !== $word && str_starts_with($token, $word)) {
                    $prefixed[] = $token;
                }
            }
            usort($prefixed, fn ($a, $b) => strlen($a) <=> strlen($b));
            foreach (array_slice($prefixed, 0, 40) as $token) {
                $candidates[$token] = max($candidates[$token] ?? 0, 0.85);
            }
        }

        $fix = null;
        // birebir / ön ek yoksa yazım hatası: 4-6 harfte 1, 7+ harfte 2 harf farkı
        if ($candidates === [] && mb_strlen($word) >= 4 && !preg_match('/\d/', $word)) {
            $max = mb_strlen($word) >= 7 ? 2 : 1;
            $best = [];
            $pool = $this->wordsBy(mb_substr($word, 0, 1));
            // ilk harf yanlış yazılmış olabilir (uzun kelimelerde): ikinci harfle başlayanlar da
            if (mb_strlen($word) >= 6) {
                foreach (array_keys($this->byFirst) as $first) {
                    if ((string) $first !== mb_substr($word, 0, 1)) {
                        foreach ($this->wordsBy((string) $first) as $token) {
                            // uzunluğu tutmayan kelime aşağıda zaten elenir; harflerine bakmaya gerek yok
                            if (abs(strlen($token) - strlen($word)) <= $max && mb_substr($token, 1, 2) === mb_substr($word, 1, 2)) {
                                $pool[] = $token;
                            }
                        }
                    }
                }
            }
            foreach ($pool as $token) {
                if (abs(strlen($token) - strlen($word)) > $max) {
                    continue;
                }
                $distance = levenshtein($word, $token);
                if ($distance <= $max) {
                    $best[$token] = $distance;
                }
            }
            if ($best !== []) {
                asort($best);
                $min = reset($best);
                foreach ($best as $token => $distance) {
                    if ($distance === $min) {
                        $candidates[$token] = 0.75 - 0.1 * $distance;
                    }
                }
                // en çok belgede geçen düzeltme
                $fix = array_reduce(array_keys(array_filter($best, fn ($d) => $d === $min)),
                    fn ($carry, $t) => $carry === null || strlen($this->postings[$t]) > strlen($this->postings[$carry]) ? $t : $carry);
            }
        }

        $hits = []; // belge → [puan, alan ağırlığı]
        foreach ($candidates as $token => $factor) {
            foreach (unpack('V*', $this->postings[$token]) as $entry) {
                [$doc, $weight] = [$entry >> 3, self::LEVELS[$entry & 7]];
                $score = $weight * $factor;
                if ($score > ($hits[$doc][0] ?? 0)) {
                    $hits[$doc] = [$score, $weight];
                }
            }
        }

        return [$hits, $fix];
    }

    /** Metni arama kelimelerine böler (sade, tekil, durak kelimesiz) */
    public static function tokens(string $text): array
    {
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', self::flat($text), -1, PREG_SPLIT_NO_EMPTY) as $token) {
            if (self::isCjk($token)) {
                continue; // boşluksuz yazılar ayrı aranır (cjkRuns)
            }
            $token = self::stem($token);
            if (mb_strlen($token) < 2 && !ctype_digit($token) || in_array($token, self::STOP, true)) {
                continue;
            }
            $out[] = $token;
        }

        return $out;
    }

    /** Sade metin: küçük harf, aksansız, "ı" → "i" (Search::norm), kesme işaretleri atılır (Paris'te = paristе değil, paris te) */
    public static function flat(string $text): string
    {
        return Search::norm(str_replace(['’', "'", '`'], ' ', $text));
    }

    /** İngilizce çoğul eki (tickets → ticket, museums → museum, cities → city); Latin dışı kelimeye dokunulmaz */
    private static function stem(string $token): string
    {
        $len = strlen($token);
        if ($len < 4 || !preg_match('/^[a-z]+$/', $token)) {
            return $token;
        }
        if ($len > 4 && str_ends_with($token, 'ies')) {
            return substr($token, 0, -3) . 'y';
        }
        if (preg_match('/(ss|us|is|os|as)$/', $token)) {
            return $token;
        }
        if (str_ends_with($token, 's')) {
            return substr($token, 0, -1);
        }

        return $token;
    }

    private static function isCjk(string $text): bool
    {
        return (bool) preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}]/u', $text);
    }

    /** Boşluksuz yazı parçaları (en az 2 harf; Korece boşluklu yazılır ama kelimeler ek alır, o yüzden o da burada) */
    private static function cjkRuns(string $query): array
    {
        preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}\p{Thai}ー]{2,}/u', self::flat($query), $m);

        return array_values(array_unique($m[0]));
    }

    /** @return list<string> */
    private static function synonymsOf(string $word): array
    {
        if (self::$synonymMap === null) {
            self::$synonymMap = [];
            foreach (self::SYNONYMS as $group) {
                foreach ($group as $w) {
                    self::$synonymMap[$w] = array_merge(self::$synonymMap[$w] ?? [], array_diff($group, [$w]));
                }
            }
        }

        return self::$synonymMap[$word] ?? [];
    }
}
