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
     *  2. sonra en çok aranan/ilgi görenler: ürünün Wikipedia sayfasının son 30 gün okunma sayısı (panel her gece günceller),
     *  3. eşitse yıldızlı (is_popular), sonra paneldeki sıra.
     * Hesap her açılışta yapılır: yeni eklenen ürün de sayısı gelince kendiliğinden yerini alır.
     */
    public static function cityOrder(Builder|\Illuminate\Database\Eloquent\Relations\Relation $query): Builder|\Illuminate\Database\Eloquent\Relations\Relation
    {
        $query->orderByRaw("CASE WHEN activities.type = 'pass' THEN 0 ELSE 1 END");
        if (self::hasWikiViews()) {
            $query->orderByRaw('COALESCE(activities.wiki_views, 0) DESC');
        }
        $query->orderByDesc('activities.is_popular');

        return $query->orderBy('activities.sort_order')->orderBy('activities.id');
    }

    /**
     * Bütün ürünlerden seçim yapılan listeler (ana sayfa: her şehrin en popüleri) için hafif sıralama: önce yalnızca
     * id + şehir çekilir. Eskiden sitedeki BÜTÜN ürünler 12 dilli açıklamalarıyla birlikte yükleniyordu (ana sayfa ~3 sn).
     * Seçilenlerin tam kaydı sonra loadInOrder() ile, aynı sırayla gelir.
     *
     * @return Collection<int, \App\Models\Activity>  yalnızca id ve city_id dolu
     */
    public static function lightRanked(Builder $query): Collection
    {
        return self::rank((clone $query)->setEagerLoads([]))->get(['activities.id', 'activities.city_id']);
    }

    /** lightRanked() ile seçilenlerin tam kayıtları (ilişkileriyle), seçim sırasıyla */
    public static function loadInOrder(Builder $query, Collection $picked): Collection
    {
        $ids = $picked->pluck('id')->all();
        if ($ids === []) {
            return collect();
        }
        $models = (clone $query)->whereIn('activities.id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $models->get($id))->filter()->values();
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
