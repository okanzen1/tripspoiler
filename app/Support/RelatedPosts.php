<?php

namespace App\Support;

use App\Models\Attraction;
use App\Models\Blog;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Sayfalar arası yazı bağlantıları (Google için iç bağlantı, ziyaretçi için okuma):
 * - for(): aktivite ve yer sayfalarının altındaki "… gezi rehberleri" (bağlı yazılar, sonra öncelikli, sonra şehrin en yenileri)
 * - mentionIndex() / placesIn() / aboutPlace() / sharingPlaces(): yazıda adı geçen yerler (Kolezyum, Ayasofya…) ve aynı
 *   yerden bahseden diğer yazılar
 * - neighbours(): yazının altındaki "diğer rehberler": aynı şehirde tarihçe yazıya en yakın yazılar. Her yazı öncekine ve
 *   sonrakine bağlandığı için eski yazılar da bağlantı alır (eskiden hep şehrin en yeni 3 yazısı çıkıyordu).
 * seo:link-graph komutu da aynı yöntemleri kullanır: sayfa ile sayım ayrışmasın.
 */
class RelatedPosts
{
    /** Yer adı bu uzunluktan kısaysa eşleştirilmez ("Bar" gibi adlar her yazıda geçer) */
    private const MIN_NAME = 4;

    /**
     * @param  list<int>  $activityIds
     * @param  list<int>  $priorityIds  bağlı yazılardan sonra öne alınacak yazılar (ör. bu yerden bahsedenler)
     * @return Collection<int, Blog>
     */
    public static function for(?int $cityId, array $activityIds = [], int $limit = 3, array $priorityIds = []): Collection
    {
        if (!$cityId && !$activityIds && !$priorityIds) {
            return collect();
        }
        $priorityIds = array_values(array_unique(array_map('intval', $priorityIds)));

        return Blog::published()->guides()->whereNotNull('slug')
            ->where(fn ($q) => $q
                ->when($activityIds, fn ($q) => $q->orWhereHas('activities', fn ($a) => $a->whereIn('activities.id', $activityIds)))
                ->when($priorityIds, fn ($q) => $q->orWhereIn('blogs.id', $priorityIds))
                ->when($cityId, fn ($q) => $q->orWhere('city_id', $cityId)->orWhereHas('cities', fn ($c) => $c->whereKey($cityId))))
            ->withCount(['activities as linked' => fn ($a) => $a->whereIn('activities.id', $activityIds ?: [0])])
            ->orderByDesc('linked')
            ->when($priorityIds, fn ($q) => $q->orderByRaw('CASE WHEN blogs.id IN (' . implode(',', $priorityIds) . ') THEN 0 ELSE 1 END'))
            ->latest('published_at')->latest('id')
            ->limit($limit)->get();
    }

    /**
     * Aktivite sayfasının "… gezi rehberleri": bu aktiviteye bağlı yazılar, sonra aktivitenin yerlerinden bahseden
     * yazılar, sonra şehrin en yenileri.
     *
     * @return Collection<int, Blog>
     */
    public static function forActivity(\App\Models\Activity $activity, int $limit = 3): Collection
    {
        $placeIds = $activity->attractions()->visible()->pluck('attractions.id')->all();
        $aboutIds = $placeIds ? collect(self::mentionIndex((int) $activity->city_id))
            ->filter(fn ($places) => array_intersect($placeIds, $places))->keys()->all() : [];

        return self::for($activity->city_id, [$activity->id], $limit, $aboutIds);
    }

    /**
     * Yer sayfasının "… gezi rehberleri": bu yerden bahseden yazılar önce (ilk 3'ü kart, kalanı kısa liste); 3'e
     * tamamlanmazsa bu yerin turlarına bağlı ve aynı şehrin yazıları. aboutTitle: kartların hepsi bu yer hakkında.
     *
     * @param  list<int>  $ticketIds  yerin görünür aktiviteleri
     * @return array{cards: Collection<int, Blog>, more: Collection<int, Blog>, aboutTitle: bool}
     */
    public static function forPlace(Attraction $place, array $ticketIds): array
    {
        $about = self::aboutPlace($place, InternalLinks::PLACE_POSTS);
        $cards = $about->take(3)->values();
        if ($cards->count() < 3) {
            $cards = $cards->concat(self::for($place->city_id, $ticketIds, 3)->whereNotIn('id', $cards->pluck('id')))->take(3)->values();
        }

        return ['cards' => $cards, 'more' => $about->slice(3)->values(), 'aboutTitle' => $about->count() >= 3];
    }

    /** Yazının şehirleri: ana şehir + yayınlandığı şehirler (blog_city) */
    public static function cityIds(Blog $blog): array
    {
        return $blog->cities()->pluck('cities.id')->push($blog->city_id)->filter()->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Şehrin yayındaki yazılarında adı geçen yerler: [yazı id => [yer id, …]] (metindeki sıraya göre; başlıkta geçen önce).
     * İngilizce başlık + metin, kelime sınırıyla (AutoLinks gibi). Yazı ya da yer değişince yenilenir; bir gün önbellekte.
     *
     * @return array<int, list<int>>
     */
    public static function mentionIndex(int $cityId): array
    {
        // aynı istekte (yazı sayfası: yerler + aynı yerden bahsedenler) bir kez hesaplanır
        return once(fn () => self::buildMentionIndex($cityId));
    }

    /** @return array<int, list<int>> */
    private static function buildMentionIndex(int $cityId): array
    {
        $posts = Blog::published()->whereNotNull('slug')
            ->where(fn ($q) => $q->where('city_id', $cityId)->orWhereHas('cities', fn ($c) => $c->whereKey($cityId)));
        $places = Attraction::visible()->where('city_id', $cityId);
        $stamp = md5(implode('|', [(clone $posts)->max('updated_at'), (clone $posts)->count(), (clone $places)->max('updated_at'), (clone $places)->count()]));

        return Cache::remember("post-places:{$cityId}:{$stamp}", now()->addDay(), function () use ($posts, $places) {
            $names = [];
            foreach ($places->get(['id', 'name']) as $place) {
                $name = mb_strtolower(trim((string) $place->getTranslation('name', 'en', false)));
                if (mb_strlen($name) >= self::MIN_NAME) {
                    $names[$place->id] = '/(?<![\p{L}\p{N}])' . preg_quote($name, '/') . '(?![\p{L}\p{N}])/u';
                }
            }
            if (!$names) {
                return [];
            }

            $index = [];
            foreach ($posts->get(['id', 'title', 'content']) as $post) {
                // etiketler arası boşluk: "</p><p>" iki kelimeyi birleştirmesin
                $html = (string) $post->getTranslation('title', 'en', false) . ' ¶ ' . str_replace('>', '> ', (string) $post->getTranslation('content', 'en', false));
                $text = mb_strtolower(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $found = [];
                foreach ($names as $id => $pattern) {
                    if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                        $found[$id] = $m[0][1];
                    }
                }
                if ($found) {
                    asort($found);
                    $index[$post->id] = array_keys($found);
                }
            }

            return $index;
        });
    }

    /**
     * Yazıda adı geçen (görünür) yerler, metindeki sırayla.
     *
     * @return Collection<int, Attraction>
     */
    public static function placesIn(Blog $blog, int $limit = 8): Collection
    {
        $ids = collect(self::cityIds($blog))->flatMap(fn ($cityId) => self::mentionIndex($cityId)[$blog->id] ?? [])->unique()->take($limit)->values()->all();
        if (!$ids) {
            return collect();
        }

        return Attraction::visible()->whereIn('id', $ids)->get()->sortBy(fn ($place) => array_search($place->id, $ids, true))->values();
    }

    /**
     * Bu yerden bahseden yayındaki yazılar: adı başlıkta geçenler önce, sonra en yeniler.
     *
     * @param  list<int>  $exceptIds
     * @return Collection<int, Blog>
     */
    public static function aboutPlace(Attraction $place, int $limit = 12, array $exceptIds = []): Collection
    {
        $ids = collect(self::mentionIndex((int) $place->city_id))
            ->filter(fn ($places) => in_array($place->id, $places, true))
            ->keys()->diff($exceptIds)->values()->all();
        if (!$ids) {
            return collect();
        }

        $name = mb_strtolower((string) $place->getTranslation('name', 'en', false));

        return Blog::published()->whereNotNull('slug')->whereIn('id', $ids)->latest('published_at')->latest('id')->get()
            ->sortBy(fn (Blog $post) => str_contains(mb_strtolower((string) $post->getTranslation('title', 'en', false)), $name) ? 0 : 1)
            ->take($limit)->values();
    }

    /**
     * Yazıyla aynı yerlerden bahseden diğer yazılar: ilk yerden (ana konu) bahsedenler önce, sonra ortak yer sayısı,
     * sonra en yeni. Haberde yalnızca haberler, rehberde yalnızca rehberler.
     *
     * @param  Collection<int, Attraction>  $places  yazının yerleri (placesIn)
     * @return Collection<int, Blog>
     */
    public static function sharingPlaces(Blog $blog, Collection $places, int $limit = 5): Collection
    {
        $mine = $places->pluck('id')->all();
        if (!$mine) {
            return collect();
        }
        $primary = $mine[0];

        $scores = [];
        foreach (self::cityIds($blog) as $cityId) {
            foreach (self::mentionIndex($cityId) as $postId => $theirs) {
                $shared = array_intersect($mine, $theirs);
                if ($postId !== $blog->id && $shared) {
                    $scores[$postId] = max($scores[$postId] ?? 0, (in_array($primary, $theirs, true) ? 100 : 0) + count($shared));
                }
            }
        }
        if (!$scores) {
            return collect();
        }

        $posts = Blog::published()->whereNotNull('slug')->whereIn('id', array_keys($scores))
            ->when($blog->isNews(), fn ($q) => $q->news(), fn ($q) => $q->guides())
            ->latest('published_at')->latest('id')->get();

        // sortBy kararlı: eşit puanlıların arasında en yeni önce kalır
        return $posts->sortByDesc(fn (Blog $post) => $scores[$post->id])->take($limit)->values();
    }

    /** Yazıların hepsi verilen yerden mi bahsediyor ("X hakkında daha fazlası" başlığı için) */
    public static function allMention(Collection $posts, Attraction $place): bool
    {
        $map = self::mentionIndex((int) $place->city_id);

        return $posts->isNotEmpty() && $posts->every(fn (Blog $post) => in_array($place->id, $map[$post->id] ?? [], true));
    }

    /**
     * Yazının altındaki "diğer rehberler": yazının şehrindeki yazılar arasında tarihçe en yakın olanlar
     * (bir sonraki, bir önceki, iki sonraki…). Haberde diğer haberler; şehirsiz genel rehberde diğer genel rehberler.
     * Yetmezse eski kural: önce aynı şehir, sonra en yeni.
     *
     * @param  list<int>  $exceptIds  sayfada zaten bağlanan yazılar
     * @return Collection<int, Blog>
     */
    public static function neighbours(Blog $blog, int $limit = 3, array $exceptIds = []): Collection
    {
        $cityIds = self::cityIds($blog);
        $news = $blog->isNews();
        $skip = array_flip([...$exceptIds, $blog->id]);

        $pool = Blog::published()->whereNotNull('slug')
            ->when($news, fn ($q) => $q->news(), fn ($q) => $q->guides())
            ->when(!$news, fn ($q) => $cityIds
                ? $q->where(fn ($q) => $q->whereIn('city_id', $cityIds)->orWhereHas('cities', fn ($c) => $c->whereIn('cities.id', $cityIds)))
                : $q->whereNull('city_id')->doesntHave('cities'))
            ->latest('published_at')->latest('id')->pluck('id')->all();

        $at = array_search($blog->id, $pool, true);
        $picked = [];
        if ($at !== false) {
            for ($step = 1; count($picked) < $limit && ($at - $step >= 0 || $at + $step < count($pool)); $step++) {
                // önce bir sonraki (daha eski) yazı, sonra bir önceki (daha yeni)
                foreach ([$at + $step, $at - $step] as $i) {
                    if (isset($pool[$i]) && !isset($skip[$pool[$i]]) && count($picked) < $limit) {
                        $picked[] = $pool[$i];
                    }
                }
            }
        }

        if (count($picked) < $limit) {
            $picked = [...$picked, ...Blog::published()->whereNotNull('slug')
                ->when($news, fn ($q) => $q->news(), fn ($q) => $q->guides())
                ->whereNotIn('id', [...array_keys($skip), ...$picked])
                ->orderByRaw('CASE WHEN city_id = ? THEN 0 ELSE 1 END', [(int) $blog->city_id])
                ->latest('published_at')->latest('id')
                ->limit($limit - count($picked))->pluck('id')->all()];
        }
        if (!$picked) {
            return collect();
        }

        return Blog::published()->with('city')->whereIn('id', $picked)->get()
            ->sortBy(fn (Blog $post) => array_search($post->id, $picked, true))->values();
    }
}
