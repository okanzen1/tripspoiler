<?php

namespace App\Support;

use App\Http\Controllers\CityController;
use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Arama dizini (App\Support\SearchEngine): yayındaki şehirler (rehberi olan), gezilecek yerler, aktiviteler ve yazılar.
 * Her dil için bir kez hazırlanır ve dosya önbelleğinde durur; panelde içerik değişince (page_cache_version) ya da
 * yeni kod gelince yeniden hazırlanır. site:cache-refresh (panel, 10 dk'da bir) aramayı da ısıtır.
 */
class SearchIndex
{
    private const VERSION = 2;

    public static function engine(?string $locale = null): SearchEngine
    {
        static $memo = [];
        $locale ??= app()->getLocale();
        if (isset($memo[$locale])) {
            return $memo[$locale];
        }

        $version = (string) (Setting::many(['page_cache_version'])['page_cache_version'] ?? '0') . '|' . \App\Http\Middleware\PageCache::commit();
        $key = 'search-index:' . self::VERSION . ':' . $locale . ':' . md5($version);
        $store = Cache::store('file');

        $engine = rescue(fn () => $store->get($key), null, false);
        if (!$engine instanceof SearchEngine) {
            $engine = new SearchEngine(self::docs($locale));
            rescue(fn () => $store->put($key, $engine, now()->addDay()), null, false);
        }

        return $memo[$locale] = $engine;
    }

    /** @return list<array> */
    public static function docs(string $locale): array
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $docs = [];
            $tr = fn ($model, string $field) => trim((string) $model->getTranslation($field, $locale));
            $en = fn ($model, string $field) => trim((string) $model->getTranslation($field, 'en'));
            $both = fn ($model, string $field) => implode(' ', array_unique(array_filter([$tr($model, $field), $en($model, $field)])));
            // yer adları bütün dillerde (İngilizce sitede "ayasofya", Türkçe sitede "hagia sophia" da bulunur)
            $every = fn ($model, string $field) => implode(' ', array_unique(array_filter(array_map('trim', array_map('strval', (array) $model->getTranslations($field))))));

            // Şehirler: sadece rehberi olanlar (boş şehir sayfasına götürmesin)
            $guideIds = CityController::guideCityIds();
            $cities = City::with('country')->visible()->get()->keyBy('id');
            foreach ($cities as $city) {
                if (!in_array($city->id, $guideIds, true)) {
                    continue;
                }
                $docs[] = [
                    'type' => 'city',
                    'title' => $city->name,
                    'sub' => $city->country?->name,
                    'img' => null,
                    'url' => route('cities.show', ['slug' => $city->slug]),
                    'rank' => 0,
                    'f' => ['title' => $city->name, 'city' => self::cityNames($city), 'country' => self::countryNames($city)],
                ];
            }
            $where = fn (?City $city) => collect([$city?->name, $city?->country?->name])->filter()->join(', ');

            // Gezilecek yerler (sayfaları "bilet, açılış saatleri" rehberi)
            foreach (Attraction::visible()->with('city.country')->get() as $place) {
                $docs[] = [
                    'type' => 'attraction',
                    'title' => $tr($place, 'name'),
                    'sub' => $where($place->city),
                    'img' => $place->imageUrl('sm'),
                    'url' => route('attractions.show', ['slug' => $place->slug]),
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
            foreach (Activity::visible()->with(['city.country', 'cover', 'attractions'])->get() as $activity) {
                $docs[] = [
                    'type' => 'activity',
                    'title' => $activity->name,
                    'sub' => $where($activity->city),
                    'img' => $activity->cover?->url('sm'),
                    'url' => route('activities.show', $activity->localSlug()),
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
            $columns = array_values(array_diff(Schema::getColumnListing('blogs'), ['content']));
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
                    'url' => route('blog.show', $blog->localSlug()),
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
        } finally {
            app()->setLocale($previous);
        }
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
