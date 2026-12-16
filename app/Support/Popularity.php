<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * "En popüler" sıralaması (panel: Aktiviteler):
 *  1. panelde yıldızla elle öne çıkarılanlar (is_popular),
 *  2. sonra Wikipedia ilgisi (son 30 gün okunma, panel her gece günceller),
 *  3. sonra paneldeki sıra.
 * Wikipedia sütunu henüz yoksa (panel migrate edilmeden önce) 3. adımla devam eder.
 */
class Popularity
{
    public static function rank(Builder $query): Builder
    {
        $query->orderByDesc('activities.is_popular');
        if (self::hasWikiViews()) {
            $query->orderByRaw('COALESCE(activities.wiki_views, 0) DESC');
        }

        return $query->orderBy('activities.sort_order')->orderBy('activities.id');
    }

    /**
     * Şehir içi aktivite listesi sırası (aktiviteler sayfası, yer sayfası, "bunlar da ilgini çekebilir"):
     *  1. passler her zaman en başta,
     *  2. sonra en çok talep görenler: son 90 günde partner linkine tıklanma sayısı,
     *  3. eşitse yıldızlı (is_popular), Wikipedia ilgisi, paneldeki sıra.
     * Hesap her açılışta yapılır: yeni eklenen ürün de kendiliğinden bu kurala göre yerini alır.
     */
    public static function cityOrder(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query): Builder|\Illuminate\Database\Eloquent\Relations\Relation
    {
        $query->orderByRaw("CASE WHEN activities.type = 'pass' THEN 0 ELSE 1 END");
        if (self::hasTable('affiliate_clicks')) {
            $query->orderByDesc(\App\Models\AffiliateClick::query()->selectRaw('COUNT(*)')
                ->whereColumn('affiliate_clicks.activity_id', 'activities.id')
                ->where('affiliate_clicks.created_at', '>=', now()->subDays(90)));
        }

        $query->orderByDesc('activities.is_popular');
        if (self::hasWikiViews()) {
            $query->orderByRaw('COALESCE(activities.wiki_views, 0) DESC');
        }

        return $query->orderBy('activities.sort_order')->orderBy('activities.id');
    }

    private static function hasTable(string $table): bool
    {
        static $has = [];

        return $has[$table] ??= (bool) Cache::remember("schema:table.$table", now()->addHour(), fn () => Schema::hasTable($table));
    }

    /**
     * Şehirleri karıştır: sıralı listeden her şehrin en iyisi, sonra ikincisi… (en güçlü şehir başta).
     * $perCity: bir şehirden en fazla kaç tane. $shuffleCities: şehir sırası rastgele (her şehrin kendi içindeki sırası aynı kalır).
     */
    public static function mix(Collection $ranked, int $limit, int $perCity = PHP_INT_MAX, bool $shuffleCities = false): Collection
    {
        $groups = $ranked->groupBy('city_id')->map->values()->values();
        if ($shuffleCities) {
            // her açılışta şehir sırası değişir: fazladan yeri (ör. 5 kartta 3+2) hep aynı şehir almaz
            $groups = $groups->shuffle()->values();
        }
        $mixed = collect();

        for ($round = 0; $round < $perCity && $mixed->count() < $limit; $round++) {
            $added = false;
            foreach ($groups as $group) {
                if (isset($group[$round]) && $mixed->count() < $limit) {
                    $mixed->push($group[$round]);
                    $added = true;
                }
            }
            if (!$added) {
                break;
            }
        }

        return $mixed;
    }

    private static function hasWikiViews(): bool
    {
        static $has;
        if ($has !== null) {
            return $has;
        }
        if (Cache::get('schema:activities.wiki_views')) {
            return $has = true;
        }
        $has = Schema::hasColumn('activities', 'wiki_views');
        // var olduğu kesinleşince hep hatırlanır; yoksa 10 dakikada bir yeniden bakılır
        $has ? Cache::forever('schema:activities.wiki_views', true) : Cache::put('schema:activities.wiki_views', false, now()->addMinutes(10));

        return $has;
    }
}
