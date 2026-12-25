<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Yer sayfasındaki "Hangi bileti almalıyım?" karşılaştırması (rakip analizi, eksik 1). Yalnızca kendi ürün verimizden:
 * tür, neler dahil, süre, rehber, dil, iptal, kime uygun. FİYAT YOK (sahibin kuralı); karar cümlesi de yalnızca veriden
 * (pass bu yerle birlikte hangi yerlere bağlıysa onlar), hiçbir bilgi uydurulmaz.
 *
 * - En az 2 seçenek yoksa hiçbir şey dönmez (blok çizilmez)
 * - Sütunlar: tür + kime uygun her zaman; diğerleri satırların yarısından fazlasında doluysa görünür
 * - İngilizce metne bakarak sınıflandırılır (tür / rehber); gösterilen metin her zaman ziyaretçinin dilindedir.
 *   Dilde karşılığı bulunamayan satır (ör. çeviride madde sayısı farklı) boş bırakılır, İngilizce karıştırılmaz.
 */
class WhichTicket
{
    public const MAX_ROWS = 6;

    /** Fiyat / para birimi geçen madde hiç gösterilmez (sahibin kuralı: sitede fiyat yok) */
    public const PRICE = '/(?:[€$£¥₺₹₩]|\b(?:EUR|USD|GBP|TRY|TL|CHF|JPY|HUF|CZK|AED)\b)\s?\d|\d[\d.,]*\s?(?:[€$£¥₺₹₩]|\b(?:EUR|USD|GBP|TRY|TL|CHF|JPY|HUF|CZK|AED|euros?|dollars?)\b)|\b(?:price|prices|priced|cost|costs)\b/iu';

    /** Bu türler rehbersiz satılır: rehber bilgisi yoksa "Rehber yok" yazılır */
    private const SELF_GUIDED = ['entry', 'skip_line', 'pass'];

    /** @return array{rows: array, columns: array<string, bool>, recommendation: ?string}|null */
    public static function build(Attraction $attraction, Collection $tickets): ?array
    {
        $tickets = $tickets->values()->take(self::MAX_ROWS);
        if ($tickets->count() < 2) {
            return null;
        }

        $rows = $tickets->map(fn (Activity $a) => self::row($attraction, $a))->all();
        $n = count($rows);
        $filled = fn (string $key) => count(array_filter($rows, fn ($r) => !empty($r[$key]))) * 2 > $n;

        return [
            'rows' => $rows,
            'columns' => [
                'included' => $filled('included'),
                'duration' => $filled('duration'),
                'guide' => $filled('guide'),
                'languages' => $filled('languages'),
                'cancellation' => $filled('cancellation'),
            ],
            'recommendation' => self::recommendation($attraction, $rows),
        ];
    }

    private static function row(Attraction $attraction, Activity $a): array
    {
        $guide = self::guide($a);
        $kind = self::kind($a, $guide);
        if ($guide === null && in_array($kind, self::SELF_GUIDED, true)) {
            $guide = 'none';
        }

        return [
            'activity' => $a,
            'kind' => $kind,
            'kind_label' => __('which-ticket.kind_' . $kind),
            'included' => self::included($a),
            'duration' => self::hasPrice((string) $a->duration) ? '' : trim((string) $a->duration),
            'guide' => $guide,
            'guide_label' => $guide ? __('which-ticket.guide_' . $guide) : null,
            'languages' => self::languages($a),
            'cancellation' => self::cancellation($a),
            'best_for' => self::bestFor($attraction, $kind, $guide),
            'others' => in_array($kind, ['pass', 'combo'], true) ? self::otherPlaces($attraction, $a) : [],
        ];
    }

    // ---------- sınıflandırma (İngilizce metin) ----------

    private static function en(Activity $a, string $field): string
    {
        return (string) $a->getTranslation($field, 'en');
    }

    /** @return string[] */
    private static function enLines(Activity $a, string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', self::en($a, $field))), 'strlen'));
    }

    /** "live", "live_audio", "audio", "none" ya da bilinmiyor (null) */
    public static function guide(Activity $a): ?string
    {
        $text = implode("\n", [self::en($a, 'name'), ...self::enLines($a, 'included'), ...self::enLines($a, 'highlights'),
            ...self::section(self::en($a, 'description'), self::includedHeading($a))]);
        $audio = $a->audio_guide || preg_match('/audio[- ]?guide|audioguide|guide app/i', $text);
        $clean = preg_replace('/\b(no|without(?: an?)?|not including(?: an?)?)\s+(?:live\s+|tour\s+)?guide\b|audio[- ]?guides?|audioguides?|guide apps?|guidebooks?|self[- ]guided/i', '', $text);
        $live = (bool) preg_match('/\b(guided|guides?|tour leader)\b/i', $clean);
        $excludedGuide = (bool) preg_grep('/\bguide/i', preg_replace('/audio[- ]?guides?/i', '', self::enLines($a, 'excluded')));

        return match (true) {
            $live && $audio => 'live_audio',
            $live => 'live',
            (bool) $audio => 'audio',
            $excludedGuide => 'none',
            default => null,
        };
    }

    public static function kind(Activity $a, ?string $guide = null): string
    {
        $name = self::en($a, 'name');

        return match (true) {
            $a->type === 'pass' => 'pass',
            $a->type === 'package' => 'combo',
            in_array($guide, ['live', 'live_audio'], true) => 'guided_tour',
            (bool) preg_match('/skip[- ]the[- ]lines?|fast[- ]track|priority (entry|access)/i', $name) => 'skip_line',
            (bool) preg_match('/\s\+\s|\bcombo\b|\bcombined\b|\bcombination\b/i', $name) => 'combo',
            (bool) preg_match('/\b(tour|cruise|day trip|excursion)\b/i', $name) => 'tour',
            default => 'entry',
        };
    }

    // ---------- gösterilen bilgiler (ziyaretçinin dili) ----------

    /** Neler dahil: panelin "Dahil olanlar" alanı, yoksa açıklamadaki "What's included" listesi (en fazla 3 madde) */
    private static function included(Activity $a): array
    {
        $items = $a->lines('included');
        if (!$items) {
            $index = self::includedHeading($a);
            $html = (string) $a->description;
            $items = $index !== null && self::headingCount($html) === self::headingCount(self::en($a, 'description')) ? self::section($html, $index) : [];
        }

        $items = array_filter($items, fn ($i) => !self::hasPrice($i));

        return array_map(fn ($i) => Str::limit($i, 70), array_slice(array_values($items), 0, 3));
    }

    private static function languages(Activity $a): ?string
    {
        foreach (['included', 'highlights', 'important_info'] as $field) {
            if (($line = self::alignedLine($a, $field, '/\blanguages?\b/i')) && !self::hasPrice($line)) {
                return Str::limit($line, 80);
            }
        }
        $en = self::en($a, 'description');
        $index = self::headingIndex($en, '/languages?/i');
        $html = (string) $a->description;
        if ($index !== null && self::headingCount($html) === self::headingCount($en)) {
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(self::sectionHtml($html, $index)), ENT_QUOTES | ENT_HTML5)));

            return $text !== '' && !self::hasPrice($text) ? Str::limit($text, 80) : null;
        }

        return null;
    }

    private static function cancellation(Activity $a): ?string
    {
        $text = trim((string) $a->cancellation);
        if ($text === '') {
            $text = (string) self::alignedLine($a, 'important_info', '/\b(free cancellation|cancel|refund)/i', '/unclear|check them/i');
        }
        if ($text === '' && $a->relationLoaded('faqs')) {
            $faq = $a->faqs->first(fn ($f) => preg_match('/\b(cancel|refund)/i', (string) $f->getTranslation('question', 'en')));
            $text = $faq ? trim(strip_tags((string) $faq->answer)) : '';
        }

        return $text !== '' && !self::hasPrice($text) ? Str::limit($text, 110) : null;
    }

    public static function hasPrice(string $text): bool
    {
        return (bool) preg_match(self::PRICE, $text);
    }

    private static function bestFor(Attraction $attraction, string $kind, ?string $guide): string
    {
        return match ($kind) {
            'pass' => __('which-ticket.best_pass'),
            'guided_tour' => __('which-ticket.best_guided'),
            'skip_line' => __('which-ticket.best_skip'),
            'combo' => __('which-ticket.best_combo', ['name' => $attraction->name]),
            'tour' => __('which-ticket.best_tour'),
            default => $guide === 'audio' ? __('which-ticket.best_entry_audio') : __('which-ticket.best_entry'),
        };
    }

    /** Pass / komboya bağlı, sitede görünen diğer yerler (yalnızca panelde yapılan eşleştirme) */
    private static function otherPlaces(Attraction $attraction, Activity $a): array
    {
        $places = $a->relationLoaded('attractions') ? $a->attractions : $a->attractions()->visible()->get();

        return $places->reject(fn ($p) => (int) $p->id === (int) $attraction->id)->pluck('name')->filter()->unique()->values()->all();
    }

    /**
     * Tek cümlelik karar, yalnızca veriden:
     *  1. giriş bileti + başka yerleri de kapsayan pass → "Sadece X: giriş bileti yeter; Y ve Z de varsa pass kapsar"
     *  2. giriş bileti + rehberli tur → "Kendi temponda: giriş bileti; hikâyesini rehberden dinlemek için: tur"
     *  3. yalnızca pass (başka yerleri de kapsar) → "Pass X ile birlikte Y ve Z'yi de kapsar"
     * Bunların hiçbiri yoksa cümle yazılmaz.
     */
    public static function recommendation(Attraction $attraction, array $rows): ?string
    {
        $entry = collect($rows)->first(fn ($r) => in_array($r['kind'], ['entry', 'skip_line'], true));
        $pass = collect($rows)->first(fn ($r) => $r['kind'] === 'pass' && $r['others']);
        $guided = collect($rows)->first(fn ($r) => $r['kind'] === 'guided_tour');

        if ($pass) {
            $others = self::list(array_slice($pass['others'], 0, 3));
            $params = ['name' => $attraction->name, 'others' => $others, 'pass' => $pass['activity']->name];

            return $entry ? __('which-ticket.rec_entry_pass', $params) : __('which-ticket.rec_pass', $params);
        }
        if ($entry && $guided) {
            return __('which-ticket.rec_entry_guided', ['name' => $attraction->name]);
        }

        return null;
    }

    private static function list(array $names): string
    {
        if (count($names) < 2) {
            return (string) ($names[0] ?? '');
        }
        $last = array_pop($names);

        return implode(__('which-ticket.comma'), $names) . __('which-ticket.and') . $last;
    }

    // ---------- metin yardımcıları ----------

    /** İngilizce satırlardan desene uyanın, bu dildeki karşılığı (aynı sıradaki satır; madde sayısı tutmuyorsa null) */
    private static function alignedLine(Activity $a, string $field, string $pattern, ?string $not = null): ?string
    {
        $en = self::enLines($a, $field);
        foreach ($en as $i => $line) {
            if (preg_match($pattern, $line) && !($not && preg_match($not, $line))) {
                $local = $a->lines($field);

                return count($local) === count($en) ? $local[$i] : null;
            }
        }

        return null;
    }

    /** Açıklamadaki başlıklar (h2 / h3) ve aralarındaki gövdeler: [başlık1, gövde1, başlık2, gövde2…] */
    private static function parts(string $html): array
    {
        $parts = preg_split('#<h[23][^>]*>(.*?)</h[23]>#isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        array_shift($parts);

        return $parts;
    }

    private static function headingCount(string $html): int
    {
        return intdiv(count(self::parts($html)), 2);
    }

    private static function headingIndex(string $html, string $pattern): ?int
    {
        foreach (array_chunk(self::parts($html), 2) as $i => $pair) {
            if (preg_match($pattern, trim(html_entity_decode(strip_tags($pair[0]), ENT_QUOTES | ENT_HTML5)))) {
                return $i;
            }
        }

        return null;
    }

    private static function includedHeading(Activity $a): ?int
    {
        return self::headingIndex(self::en($a, 'description'), '/^(what[\'’]?s included|what is included|included|inclusions|includes)\b/i');
    }

    private static function sectionHtml(string $html, int $index): string
    {
        return (string) (self::parts($html)[$index * 2 + 1] ?? '');
    }

    /** Bir bölümün maddeleri: <li> ya da "• " ile başlayan paragraflar */
    private static function section(string $html, ?int $index): array
    {
        if ($index === null) {
            return [];
        }
        $body = self::sectionHtml($html, $index);
        preg_match_all('#<li[^>]*>(.*?)</li>|<p[^>]*>\s*[•·▪-]\s*(.*?)</p>#isu', $body, $m, PREG_SET_ORDER);

        return array_values(array_filter(array_map(
            fn ($x) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(($x[2] ?? '') !== '' ? $x[2] : $x[1]), ENT_QUOTES | ENT_HTML5))),
            $m
        ), 'strlen'));
    }
}
