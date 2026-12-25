<?php

namespace App\Support;

use App\Http\Controllers\CityController;
use App\Http\Middleware\PageCache;
use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Arama dizini (App\Support\SearchEngine): yayındaki şehirler (rehberi olan), gezilecek yerler, aktiviteler ve yazılar.
 * Her dil için hazırlanır ve dosya önbelleğinde durur.
 *
 * Ziyaretçi dizinin hazırlanmasını beklemez (canlıda 3-4 sn sürüyordu): içerik ya da kod değişince (page_cache_version) o
 * anki arama eldeki dizinle cevaplanır, yenisi cevap gittikten sonra hazırlanır. Asıl yenilemeyi 30 dakikada bir
 * search:index yapar (routes/console.php). Yalnızca hiç dizin yokken (ilk kurulum) arama bekler.
 * Panelde aramayı ilgilendirmeyen bir şey değiştiyse (fingerprint aynı) dizin yeniden hazırlanmaz.
 */
class SearchIndex
{
    private const VERSION = 3;

    /** Dizin dosyası bu kadar saklanır (sn); içerik değişmese de günde bir yenilenir */
    private const KEEP = 7 * 86400;

    private const MAX_AGE = 86400;

    /** Arama yüzünden aynı dilde en sık bu kadar (sn) aralıkla yenilenir (panelde art arda kayıt sırasında sunucu yorulmasın) */
    private const MIN_GAP = 300;

    /** Bütün site araması */
    public static function engine(?string $locale = null): SearchEngine
    {
        return self::load($locale ?? app()->getLocale())['main'];
    }

    /** Görünür bütün şehirler, rehberi olmayanlar da (App\Support\TravelSearch: şehrin otel sayfası) */
    public static function cities(?string $locale = null): SearchEngine
    {
        return self::load($locale ?? app()->getLocale())['cities'];
    }

    /** @return array{main: SearchEngine, cities: SearchEngine} */
    private static function load(string $locale): array
    {
        $bound = 'search-index.' . $locale; // istek boyunca bir kez okunur
        if (app()->bound($bound)) {
            return app($bound);
        }

        $index = self::read($locale);
        if ($index === null) {
            // hiç dizin yok: aynı anda gelen aramalar aynı işi yapmasın, ilki hazırlasın
            $lock = self::store()->lock(self::key($locale, 'lock'), 60);
            $locked = rescue(fn () => $lock->block(20), false, false);
            try {
                $index = self::read($locale) ?? self::rebuild($locale);
            } finally {
                $locked && $lock->release();
            }
        } elseif (self::isStale($locale)) {
            if (!PageCache::canRefreshInBackground()) {
                self::refresh($locale); // yerel sunucu ve testler: cevap erken kapatılamıyor, hemen yenilenir
                $index = self::read($locale) ?? $index;
            } elseif (now()->getTimestamp() - (int) (self::meta($locale)['at'] ?? 0) >= self::MIN_GAP && !ServerLoad::high()) {
                app()->terminating(fn () => self::refreshLocked($locale));
            }
        }
        app()->instance($bound, $index);

        return $index;
    }

    private static function refreshLocked(string $locale): void
    {
        @ignore_user_abort(true);
        @set_time_limit(60);
        $lock = self::store()->lock('search-index:refresh', 120); // sunucuda aynı anda tek yenileme
        if (rescue(fn () => $lock->get(), false, false)) {
            try {
                rescue(fn () => self::isStale($locale) && self::refresh($locale));
            } finally {
                $lock->release();
            }
        }
    }

    /** Dizin yok ya da içerik / kod / gün değişti */
    public static function isStale(string $locale): bool
    {
        $meta = self::meta($locale);

        return ($meta['version'] ?? null) !== self::version() || now()->getTimestamp() - (int) ($meta['built'] ?? 0) >= self::MAX_AGE;
    }

    /** Gerekiyorsa yeniden hazırlar; aranan içerik aynıysa yalnızca "güncel" diye işaretler. Hazırladıysa true */
    public static function refresh(string $locale): bool
    {
        $meta = self::meta($locale);
        if (($meta['fingerprint'] ?? null) === self::fingerprint() && now()->getTimestamp() - (int) ($meta['built'] ?? 0) < self::MAX_AGE
            && self::store()->has(self::key($locale))) {
            self::store()->put(self::key($locale, 'meta'), ['version' => self::version(), 'at' => now()->getTimestamp()] + $meta, self::KEEP);

            return false;
        }
        self::rebuild($locale);

        return true;
    }

    /** @return array{main: SearchEngine, cities: SearchEngine} */
    public static function rebuild(string $locale): array
    {
        // işaretler okumadan önce alınır: hazırlanırken panelde kayıt olursa dizin eski sayılır, bir daha yenilenir
        $meta = ['version' => self::version(), 'fingerprint' => self::fingerprint(), 'at' => now()->getTimestamp(), 'built' => now()->getTimestamp()];
        $index = ['main' => new SearchEngine(self::docs($locale)), 'cities' => new SearchEngine(self::cityDocs($locale))];
        rescue(function () use ($locale, $index, $meta) {
            self::store()->put(self::key($locale), $index, self::KEEP);
            self::store()->put(self::key($locale, 'meta'), $meta, self::KEEP);
        }, null, false);

        return $index;
    }

    private static function read(string $locale): ?array
    {
        $index = rescue(fn () => self::store()->get(self::key($locale)), null, false);

        return is_array($index) && ($index['main'] ?? null) instanceof SearchEngine && ($index['cities'] ?? null) instanceof SearchEngine ? $index : null;
    }

    private static function meta(string $locale): array
    {
        return (array) rescue(fn () => self::store()->get(self::key($locale, 'meta')), [], false);
    }

    /** Testlerin dizini yerel sitenin dosyalarına karışmasın */
    private static function store(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store(app()->runningUnitTests() ? 'array' : 'file');
    }

    private static function key(string $locale, string $part = 'data'): string
    {
        return 'search-index:' . self::VERSION . ":{$locale}:{$part}";
    }

    private static function version(): string
    {
        return (string) (Setting::many(['page_cache_version'])['page_cache_version'] ?? '0') . '|' . PageCache::commit();
    }

    /** Dizine giren kayıtların özeti (hafif sorgular) + dizini hazırlayan kod: aynıysa dizin de aynı çıkar */
    private static function fingerprint(): string
    {
        $parts = [];
        foreach (['cities', 'countries', 'attractions', 'activities', 'activity_images', 'blogs', 'city_guide_sections', 'page_banners'] as $table) {
            $parts[] = rescue(fn () => (array) DB::table($table)->selectRaw('count(*) as n, max(updated_at) as t')->first(), null, false);
        }
        foreach (['blog_city' => ['blog_id', 'city_id'], 'activity_attraction' => ['activity_id', 'attraction_id']] as $table => [$a, $b]) {
            $parts[] = rescue(fn () => (array) DB::table($table)->selectRaw("count(*) as n, sum({$a} * 31 + {$b}) as s, sum({$a} * {$b}) as m")->first(), null, false);
        }
        $parts[] = rescue(fn () => Blog::published()->count(), null, false); // yayın saati gelen yazı
        $parts[] = \App\Models\ActivityImage::mediaUrl('x'); // resimlerin adresi (ana alan adı / panel)
        foreach (['SearchIndex', 'SearchEngine', 'Search', 'WorldCities', 'CityImages'] as $class) {
            $parts[] = @md5_file(__DIR__ . "/{$class}.php");
        }

        return md5(serialize($parts));
    }

    /**
     * Tablonun aramada gerekmeyen uzun metinleri hariç sütunları: 12 dilli açıklamalar okununca dizin 500 MB'tan fazla
     * bellek istiyordu. Listelenen sütun tabloda yoksa sorun olmaz.
     *
     * @return list<string>
     */
    private static function columns(string $table, array $except): array
    {
        return array_values(array_diff(Schema::getColumnListing($table), $except));
    }

    /** Seyahat sayfaları için şehirler: kalabalık şehir önce */
    private static function cityDocs(string $locale): array
    {
        return self::in($locale, function () {
            $images = CityImages::all();

            return City::with('country')->visible()->orderByDesc('population')->orderBy('id')->get()
                ->map(fn (City $city) => self::cityDoc($city, $images))->all();
        });
    }

    private static function cityDoc(City $city, array $images): array
    {
        return [
            'type' => 'city',
            'title' => $city->name,
            'sub' => $city->country?->name,
            'img' => $images[$city->id] ?? null,
            'url' => ['cities.show', $city->slug],
            'rank' => 0,
            'f' => ['title' => $city->name, 'city' => self::cityNames($city), 'country' => self::countryNames($city)],
        ];
    }

    private static function in(string $locale, \Closure $callback): array
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);
        try {
            return $callback();
        } finally {
            app()->setLocale($previous);
        }
    }

    /** @return list<array> */
    public static function docs(string $locale): array
    {
        return self::in($locale, function () use ($locale) {
            $docs = [];
            $tr = fn ($model, string $field) => trim((string) $model->getTranslation($field, $locale));
            $en = fn ($model, string $field) => trim((string) $model->getTranslation($field, 'en'));
            $both = fn ($model, string $field) => implode(' ', array_unique(array_filter([$tr($model, $field), $en($model, $field)])));
            // yer adları bütün dillerde (İngilizce sitede "ayasofya", Türkçe sitede "hagia sophia" da bulunur)
            $every = fn ($model, string $field) => implode(' ', array_unique(array_filter(array_map('trim', array_map('strval', (array) $model->getTranslations($field))))));

            // Şehirler: sadece rehberi olanlar (boş şehir sayfasına götürmesin)
            $guideIds = CityController::guideCityIds();
            $images = CityImages::all();
            $cities = City::with('country')->visible()->get()->keyBy('id');
            foreach ($cities as $city) {
                if (!in_array($city->id, $guideIds, true)) {
                    continue;
                }
                $docs[] = self::cityDoc($city, $images);
            }
            $where = fn (?City $city) => collect([$city?->name, $city?->country?->name])->filter()->join(', ');

            // Gezilecek yerler (sayfaları "bilet, açılış saatleri" rehberi)
            $columns = self::columns('attractions', ['content', 'opening_hours', 'closed_days', 'getting_there', 'dress_code', 'good_to_know', 'meta_title', 'meta_description']);
            foreach (Attraction::visible()->select($columns)->with('city.country')->get() as $place) {
                $docs[] = [
                    'type' => 'attraction',
                    'title' => $tr($place, 'name'),
                    'sub' => $where($place->city),
                    'img' => $place->imageUrl('sm'),
                    'url' => ['attractions.show', $place->slug],
                    'rank' => 0,
                    'f' => [
                        'title' => $tr($place, 'name') . ' ' . $every($place, 'name'),
                        'city' => self::cityNames($place->city),
                        'country' => self::countryNames($place->city),
                        'kw' => 'ticket opening hours',
                        'desc' => Str::limit(strip_tags($tr($place, 'summary')), 300, ''),
                    ],
                ];
            }

            // Aktiviteler: başlık, şehir, içerdiği yerler, tür (kart / kombo / sesli rehber)
            // tekil üründe tür kelimesi eklenmez: "ticket" her ürüne eklenince aramada her ürün eşleşiyordu
            $typeWords = ['pass' => 'pass city card', 'package' => 'combo package'];
            $columns = self::columns('activities', ['description', 'meta_title', 'highlights', 'included', 'excluded', 'meeting_point', 'important_info', 'cancellation']);
            foreach (Activity::visible()->select($columns)->with(['city.country', 'cover', 'attractions' => fn ($q) => $q->select(['attractions.id', 'attractions.name'])])->get() as $activity) {
                $docs[] = [
                    'type' => 'activity',
                    'title' => $activity->name,
                    'sub' => $where($activity->city),
                    'img' => $activity->cover?->url('sm'),
                    'url' => ['activities.show', $activity->localSlug()],
                    'rank' => $activity->is_popular ? 1 : 0,
                    'f' => [
                        'title' => $both($activity, 'name'),
                        'city' => self::cityNames($activity->city),
                        'country' => self::countryNames($activity->city),
                        'place' => $activity->attractions->map(fn ($p) => $every($p, 'name'))->join(' '),
                        'kw' => trim(($typeWords[$activity->type] ?? '') . ($activity->audio_guide ? ' audio guide' : '')),
                        'desc' => Str::limit(strip_tags($tr($activity, 'meta_description')), 300, ''),
                    ],
                ];
            }

            // Yazılar (metnin kendisi okunmaz: başlık, özet, etiket, şehir)
            $columns = self::columns('blogs', ['content', 'meta_title', 'meta_description']);
            $blogs = Blog::published()->select($columns)->with(['city.country', 'cities.country'])->latest('published_at')->get();
            $guideLabel = __('search-modal.group_guides');
            foreach ($blogs as $i => $blog) {
                $blogCities = collect([$blog->city])->concat($blog->cities)->filter()->unique('id');
                $tags = $blog->getTranslation('tags', $locale);
                $docs[] = [
                    'type' => 'blog',
                    'title' => $tr($blog, 'title'),
                    'sub' => $blogCities->first()?->name ?? $guideLabel,
                    'img' => $blog->coverUrl('sm'),
                    'url' => ['blog.show', $blog->localSlug()],
                    // yeni yazı biraz önde
                    'rank' => max(0, 0.5 - $i / 2000),
                    'f' => [
                        'title' => $both($blog, 'title'),
                        'city' => $blogCities->map(fn ($c) => self::cityNames($c))->join(' '),
                        'tags' => is_array($tags) ? implode(' ', $tags) : (string) $tags,
                        'desc' => Str::limit(strip_tags($tr($blog, 'excerpt')), 300, ''),
                    ],
                ];
            }

            return $docs;
        });
    }

    /** Şehrin her dildeki adı (İstanbul, Estambul, Стамбул, イスタンブール…) */
    private static function cityNames(?City $city): string
    {
        if (!$city) {
            return '';
        }
        $names = [$city->getRawOriginal('name'), $city->name];
        array_push($names, ...array_values(WorldCities::NAMES[$city->slug] ?? WorldCities::SITE_NAMES[$city->slug] ?? []));

        return implode(' ', array_unique(array_filter($names)));
    }

    /** Ülkenin her dildeki adı */
    private static function countryNames(?City $city): string
    {
        $country = $city?->country;
        if (!$country) {
            return '';
        }
        $names = [$country->getRawOriginal('name'), $country->name];
        if ($country->code && class_exists(\Locale::class)) {
            foreach (array_keys(config('laravellocalization.supportedLocales', [])) as $locale) {
                $names[] = \Locale::getDisplayRegion('-' . $country->code, $locale);
            }
        }

        return implode(' ', array_unique(array_filter($names)));
    }
}
