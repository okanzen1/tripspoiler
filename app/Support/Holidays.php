<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tatil Takvimi (/holidays, /holidays/{ülke}/{yıl}): ülkelerin resmi tatilleri ve uzun hafta sonları.
 * Bilgiyi panel ayda bir ücretsiz Nager.Date servisinden çekip public_holidays / holiday_long_weekends tablolarına yazar
 * (panel: App\Services\Holidays); site yalnızca okur. Tablo yoksa (panel güncellenmeden) her şey boş döner,
 * footer bağlantısı ve sayfalar görünmez.
 */
class Holidays
{
    /** Hiç gösterilmeyen ülkeler (kullanıcı kararı, 2026-12-23: İsrail tanıtılmaz); panel de çekmez */
    public const EXCLUDED = ['IL'];

    /** @return Collection<int, object{code:string, slug:string, years:list<int>}> tatil bilgisi olan ülkeler (adı yok: dile göre name()) */
    public static function countries(): Collection
    {
        $cached = Cache::get('holidays:countries');
        if (is_array($cached)) {
            return collect($cached)->map(fn ($c) => (object) $c);
        }
        $list = (function () {
            try {
                if (!Schema::hasTable('public_holidays')) {
                    return [];
                }
                $years = DB::table('public_holidays')->select('country_code', 'year')->distinct()->get()
                    ->groupBy('country_code')->map(fn ($rows) => $rows->pluck('year')->map(fn ($y) => (int) $y)->sort()->values()->all());
                $slugs = DB::table('countries')->whereIn('code', $years->keys())->whereNotIn('code', self::EXCLUDED)->whereNotNull('slug')->pluck('slug', 'code');

                return $slugs->map(fn ($slug, $code) => ['code' => $code, 'slug' => $slug, 'years' => $years[$code]])->values()->all();
            } catch (\Throwable) {
                return [];
            }
        })();
        // Boş liste kısa tutulur: panel ilk güncellemeyi yapınca sayfalar en geç 5 dakikada açılsın
        Cache::put('holidays:countries', $list, $list ? now()->addHour() : now()->addMinutes(5));

        return collect($list)->map(fn ($c) => (object) $c);
    }

    public static function available(): bool
    {
        return self::countries()->isNotEmpty();
    }

    public static function find(string $slug): ?object
    {
        return self::countries()->firstWhere('slug', $slug);
    }

    public static function forCode(?string $code): ?object
    {
        return $code ? self::countries()->firstWhere('code', strtoupper($code)) : null;
    }

    /** Öne çıkan yıl: Ekim'den itibaren insanlar gelecek yılı arıyor */
    public static function focusYear(?object $country = null): int
    {
        $year = now()->month >= 10 ? now()->year + 1 : now()->year;
        if ($country && !in_array($year, $country->years, true)) {
            return (int) (end($country->years) ?: now()->year);
        }

        return (int) $year;
    }

    /** Ülkenin sitenin dilindeki adı (PHP intl) */
    public static function name(string $code, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-' . $code, $locale) : '';

        return $name && $name !== $code ? $name : (string) DB::table('countries')->where('code', $code)->value('name');
    }

    /** Ülke adlarını sitenin dilinin alfabesine göre sıralar (Türkçede Ç, İ, Ş doğru yerde) */
    public static function byName(): \Closure
    {
        $collator = class_exists(\Collator::class) ? new \Collator(app()->getLocale()) : null;

        return fn ($a, $b) => $collator ? $collator->compare($a->name, $b->name) : strcmp($a->name, $b->name);
    }

    public static function flag(string $code): string
    {
        return implode('', array_map(fn ($c) => mb_chr(0x1F1E6 + ord($c) - 65), str_split(strtoupper($code))));
    }

    /**
     * Bir ülkenin bir yılının tatilleri; her birine sitenin dilindeki adı (label) eklenir.
     *
     * @return Collection<int, object>
     */
    public static function holidays(string $code, int $year): Collection
    {
        $locale = app()->getLocale();
        $rows = DB::table('public_holidays')->where('country_code', $code)->where('year', $year)->orderBy('date')->orderBy('id')->get();
        $translations = $locale === 'en' ? collect() : DB::table('holiday_names')->whereIn('name', $rows->pluck('name')->unique())
            ->pluck('translations', 'name')->map(fn ($t) => json_decode((string) $t, true) ?: []);

        // Aynı gün aynı ad iki kez gelebiliyor (farklı tür): bir kez göster
        return $rows->unique(fn ($r) => $r->date . '|' . $r->name)->values()->map(function ($row) use ($translations, $locale) {
            $row->label = $locale === 'en' ? $row->name : ($translations[$row->name][$locale] ?? $row->name);
            $row->day = Carbon::parse($row->date);
            $row->counties = json_decode((string) $row->counties, true) ?: [];

            return $row;
        });
    }

    /** @return Collection<int, object> */
    public static function longWeekends(string $code, int $year): Collection
    {
        return DB::table('holiday_long_weekends')->where('country_code', $code)->where('year', $year)->orderBy('start_date')->get()
            ->map(function ($row) {
                $row->start = Carbon::parse($row->start_date);
                $row->end = Carbon::parse($row->end_date);
                $row->bridges = collect(json_decode((string) $row->bridge_days, true) ?: [])->map(fn ($d) => Carbon::parse($d));

                return $row;
            });
    }

    /** Kıta grupları (giriş sayfası): ülke kodu → kıta anahtarı (lang holidays.continent_*) */
    public static function continent(string $code): string
    {
        $map = [
            'europe' => 'AD AL AT AX BA BE BG BY CH CY CZ DE DK EE ES FI FO FR GB GG GI GR HR HU IE IM IS IT JE LI LT LU LV MC MD ME MK MT NL NO PL PT RO RS RU SE SI SJ SK SM UA VA',
            'asia' => 'AM BD BH CC CN CX GE HK ID IQ JP KH KR KZ MN PH SG SY TR VN YE',
            'africa' => 'AO BF BI BJ BW CD CF CG CI CM CV DJ DZ EG ER ET GA GH GM GN GQ GW KE KM LR LS LY MA MG ML MR MW MZ NA NE NG RW SC SD SH SL SN SO SS ST SZ TD TG TN TZ UG ZA ZM ZW',
            'north_america' => 'AG AI AW BB BL BM BQ BS BZ CA CR CU CW DM DO GD GL GP GT HN HT JM KN KY LC MF MQ MS MX NI PA PM PR SV SX TC TT US VC VG VI',
            'south_america' => 'AR BO BR CL CO EC FK GF GY PE PY SR UY VE',
            'oceania' => 'AU CK FM KI MH MP NC NF NR NU NZ PF PG PN PW SB TK TO TV VU WF WS',
        ];
        foreach ($map as $key => $codes) {
            if (str_contains(' ' . $codes . ' ', ' ' . strtoupper($code) . ' ')) {
                return $key;
            }
        }

        return 'other';
    }
}
