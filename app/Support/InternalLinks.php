<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * İç bağlantı ağı (şehir merkezi → yerler, yazılar, aktiviteler; yazı / yer / aktivite → şehir ve birbirleri).
 * Sayfalardaki küçük "Keşfetmeye devam" kutularının verisi buradan gelir; seo:link-graph komutu da aynı yöntemleri
 * çağırır (sayım sayfayla birebir aynı kalsın). Bağlantılar kısa metin listesi: resim yok, sayfa hafif kalır.
 */
class InternalLinks
{
    /** Şehir sayfasındaki "yapılacaklar" listesinde en fazla kaç aktivite (fazlası şehrin aktivite listesinde) */
    public const CITY_ACTIVITIES = 40;

    /** Şehir sayfasındaki kısa yazı listesi */
    public const CITY_POSTS = 8;

    /** Yazıdaki yer çipleri */
    public const POST_PLACES = 8;

    /** Yazının "X hakkında daha fazlası" listesi */
    public const POST_ABOUT = 5;

    /** Yazının altındaki "diğer rehberler" kartları */
    public const POST_RELATED = 3;

    /** Yer sayfasında "bu yer hakkında yazılar" (kartlar + kısa liste toplamı) */
    public const PLACE_POSTS = 12;

    /**
     * Şehrin "yapılacaklar" listesi: temiz adres (/activities/city/{şehir}) varsa o, yoksa ?city= adresi.
     */
    public static function activitiesUrl(City $city): string
    {
        return Route::has('activities.city')
            ? route('activities.city', ['city' => $city->slug])
            : route('activities.index', ['city' => $city->slug]);
    }

    /**
     * Kendi rehber yazısı olan şehirler (yazı sayısıyla, ada göre): /blog/city/{şehir} listesi bunlarda dizinde
     * (site haritasıyla aynı kural; yalnızca genel yazısı olan şehrin listesi noindex).
     *
     * @return Collection<int, City>
     */
    public static function blogCities(): Collection
    {
        return once(fn () => City::visible()
            ->whereHas('blogs', fn ($q) => $q->published()->guides())
            ->withCount(['blogs' => fn ($q) => $q->published()->guides()])
            ->get(['id', 'name', 'slug'])
            ->sortBy(fn (City $city) => Search::norm($city->name))
            ->values());
    }

    /** Şehrin kendi yazı listesi (/blog/city/…) dizinde mi */
    public static function hasBlogList(City $city): bool
    {
        return self::blogCities()->contains('id', $city->id);
    }

    /**
     * Sayfasında gösterilecek bir şey olan şehirler: yazılmış rehber alanı, görünür yer ya da görünür aktivite.
     * Şehir sayfasındaki şehir seçici bunları listeler (her şehir sayfası ana sayfadan iki tıkta); boş şehir sayfasına
     * bağlanılmaz.
     *
     * @return list<int>
     */
    public static function hubCityIds(): array
    {
        return once(fn () => collect(\App\Http\Controllers\CityController::guideCityIds())
            ->merge(Attraction::visible()->distinct()->pluck('city_id'))
            ->merge(Activity::visible()->distinct()->pluck('city_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    /** Şehir sayfasında gösterilecek bir şey var mı (hubCityIds) */
    public static function hubHasContent(City $city): bool
    {
        return in_array($city->id, self::hubCityIds(), true);
    }

    /**
     * Şehrin ana sayfaları (yazı ve yer sayfalarında kısa bağlantılar): şehir rehberi, yapılacaklar (görünür
     * aktivitesi varsa), oteller (panelden açıksa), şehrin yazı listesi (dizindeyse).
     *
     * @return list<array{0: string, 1: string}>  [adres, metin]
     */
    public static function cityLinks(City $city): array
    {
        // yazının şehri sonradan gizlenmiş olabilir: kapalı sayfaya bağlanılmaz
        if (!City::visible()->whereKey($city->id)->exists()) {
            return [];
        }

        return array_values(array_filter([
            [route('cities.show', ['slug' => $city->slug]), __('links.hub', ['city' => $city->name])],
            Activity::visible()->where('city_id', $city->id)->exists() ? [self::activitiesUrl($city), __('links.city_things', ['city' => $city->name])] : null,
            ($hotels = TravelLinks::page(TravelLinks::HOTEL, $city)) ? [$hotels, __('hotels.title_city', ['city' => $city->name])] : null,
            self::hasBlogList($city) ? [route('blog.city', ['city' => $city->slug]), __('links.all_guides', ['city' => $city->name])] : null,
        ]));
    }

    /**
     * Şehir sayfasının "Keşfet" kutusu: şehrin bütün aktiviteleri (sınırlı), en yeni kendi yazıları ve — sayfada
     * "Gezilecek yerler" bölümü kapalıysa — yerleri. Her biri kısa bağlantı.
     *
     * @return array{activities: Collection, activitiesTotal: int, posts: Collection, postsTotal: int, places: Collection}
     */
    public static function cityExplore(City $city): array
    {
        $activities = Popularity::cityOrder(Activity::visible()->where('city_id', $city->id))->get(['activities.id', 'activities.name', 'activities.slug', 'activities.slugs', 'activities.type']);
        $posts = Blog::published()->guides()->whereNotNull('slug')
            ->where(fn ($q) => $q->where('city_id', $city->id)->orWhereHas('cities', fn ($c) => $c->whereKey($city->id)));
        $placesShown = in_array('city_places', PageSections::content('cities'), true);

        return [
            'activities' => $activities->take(self::CITY_ACTIVITIES)->values(),
            'activitiesTotal' => $activities->count(),
            'posts' => (clone $posts)->latest('published_at')->latest('id')->limit(self::CITY_POSTS)->get(['id', 'title', 'slug', 'slugs']),
            'postsTotal' => (clone $posts)->count(),
            'places' => $placesShown ? collect() : Attraction::visible()->where('city_id', $city->id)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'slug']),
        ];
    }

    /**
     * Yazının "Keşfetmeye devam" kutusu ve altındaki kartlar:
     * places = yazıda adı geçen yerler, about = aynı yerlerden bahseden yazılar, aboutPlace = hepsi tek yerden
     * bahsediyorsa o yer (başlık "X hakkında daha fazlası"), related = şehirde tarihçe en yakın yazılar.
     *
     * @return array{places: Collection, about: Collection, aboutPlace: ?Attraction, related: Collection}
     */
    public static function postExplore(Blog $blog): array
    {
        $places = $blog->isNews() ? collect() : RelatedPosts::placesIn($blog, self::POST_PLACES);
        $about = RelatedPosts::sharingPlaces($blog, $places, self::POST_ABOUT);
        $primary = $places->first();

        return [
            'places' => $places,
            'about' => $about,
            'aboutPlace' => $primary && RelatedPosts::allMention($about, $primary) ? $primary : null,
            'related' => RelatedPosts::neighbours($blog, self::POST_RELATED, $about->pluck('id')->all()),
        ];
    }

    /**
     * Yazının önerdiği aktiviteler: panelde bağlananlar (görünür olanlar), yoksa kendiliğinden seçilenler (haberde yok).
     *
     * @return Collection<int, Activity>
     */
    public static function postActivities(Blog $blog): Collection
    {
        $linked = $blog->relationLoaded('activities') ? $blog->activities : $blog->activities()->visible()->get();

        return $linked->isEmpty() && !$blog->isNews() ? self::suggestedActivities($blog) : $linked;
    }

    /**
     * Aktivite bağlanmamış yazı için en fazla 3 aktivite: önce yazıda adı geçen yerlerin (Ayasofya, Kolezyum…) biletleri,
     * kalan yer yazının şehrinin popüler aktiviteleriyle dolar. Şehri olmayan genel yazıda sadece adı geçen yerlerinkiler.
     * Arama motorundan bloga gelen okur bir sonraki adımda bilete gidebilsin. Seçim bir gün önbellekte.
     */
    public static function suggestedActivities(Blog $blog): Collection
    {
        $cityIds = $blog->cities()->pluck('cities.id')->push($blog->city_id)->filter()->unique()->values()->all();

        $ids = Cache::remember('blog-picks:' . $blog->id . ':' . md5((string) $blog->updated_at), now()->addDay(), function () use ($blog, $cityIds) {
            $text = mb_strtolower(strip_tags((string) $blog->getTranslation('title', 'en', false) . ' ' . $blog->getTranslation('content', 'en', false)));
            $mentioned = Attraction::visible()
                ->when($cityIds, fn ($q) => $q->whereIn('city_id', $cityIds))
                ->get(['id', 'name'])
                ->filter(function ($place) use ($text) {
                    $name = mb_strtolower(trim((string) $place->getTranslation('name', 'en', false)));

                    return mb_strlen($name) >= 4 && str_contains($text, $name);
                })
                ->pluck('id');

            $picks = $mentioned->isEmpty() ? collect() : Activity::visible()
                ->whereHas('attractions', fn ($q) => $q->whereIn('attractions.id', $mentioned))
                ->orderByDesc('is_popular')->orderBy('sort_order')->limit(3)->pluck('id');

            if ($picks->count() < 3 && $cityIds) {
                $picks = $picks->concat(Activity::visible()->whereIn('city_id', $cityIds)->whereNotIn('id', $picks)
                    ->orderByDesc('is_popular')->orderBy('sort_order')->orderBy('id')->limit(3 - $picks->count())->pluck('id'));
            }

            return $picks->values()->all();
        });

        if (!$ids) {
            return collect();
        }

        return Activity::visible()->with(['city.country', 'cover'])->whereIn('id', $ids)->get()
            ->sortBy(fn ($activity) => array_search($activity->id, $ids, true))->values();
    }

    /**
     * Yazı metni, içinde geçen yer adları o yerin sayfasına bağlanmış olarak (App\Support\AutoLinks).
     * Yazının şehir(ler)inin yerleri; şehri olmayan genel yazıda bütün yerler. Yazı ya da yerler değişince yenilenir.
     * $cache = false: önbelleğe yazılmaz (seo:link-graph konsolda çalışır; orada adresler dil öneksiz üretilir, sitenin
     * önbelleğine karışmamalı).
     */
    public static function linkedContent(Blog $blog, string $locale, bool $cache = true): string
    {
        $html = (string) $blog->getTranslation('content', $locale);
        $cityIds = $blog->cities()->pluck('cities.id')->push($blog->city_id)->filter()->unique()->values()->all();
        $places = Attraction::visible()->when($cityIds, fn ($q) => $q->whereIn('city_id', $cityIds));
        $build = function () use ($html, $places, $locale) {
            $targets = [];
            foreach ($places->get(['id', 'slug', 'name']) as $place) {
                $url = route('attractions.show', ['slug' => $place->localSlug()]);
                foreach (array_unique(array_filter([$place->getTranslation('name', $locale, false), $place->getTranslation('name', 'en', false)])) as $name) {
                    $targets[$name] ??= $url;
                }
            }

            return AutoLinks::apply($html, $targets, $locale);
        };
        if (!$cache) {
            return $build();
        }
        $stamp = (clone $places)->max('updated_at') . '|' . (clone $places)->count();

        return Cache::remember('blog-links:' . $blog->id . ':' . $locale . ':' . md5($blog->updated_at . '|' . $stamp), now()->addDay(), $build);
    }
}
