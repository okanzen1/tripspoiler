<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\City;
use App\Models\PageBanner;
use Illuminate\Support\Collection;

/**
 * Şehirler sayfası (/cities): sayfasında bir şey olan bütün şehirler (InternalLinks::hubCityIds), kıta › ülke › şehir.
 * Eskiden /cities tek bir şehre (seçili ya da en kalabalık) 302 ile yönleniyordu: her sayfadaki "Cities" bağlantısı
 * Google için Şanghay'a giden geçici yönlendirmeydi ve bütün şehirleri listeleyen sayfa yoktu (tarama raporu 2026-12-25).
 * Sayfa hafif: şehirler kısa metin bağlantısı + sayılar; resim yalnızca öne çıkan birkaç şehirde.
 */
class CityDirectory
{
    /** Öne çıkan (resimli) şehir sayısı */
    public const FEATURED = 6;

    /** Kıtaların sırası (adlar holidays.continent_* çevirilerinden) */
    public const CONTINENTS = ['europe', 'asia', 'north_america', 'south_america', 'africa', 'oceania', 'other'];

    /** Holidays::continent listesinde olmayan Asya / Orta Doğu ülkeleri (tatil verisi olmadığı için orada yoklar) */
    private const MORE_ASIA = 'AE AF BN BT IN IR JO KG KW LA LB LK MM MO MV MY NP OM PK QA SA TH TJ TL TM TW UZ';

    public static function continent(?string $code): string
    {
        if (!$code) {
            return 'other';
        }
        $continent = Holidays::continent($code);
        if ($continent === 'other' && str_contains(' ' . self::MORE_ASIA . ' ', ' ' . strtoupper($code) . ' ')) {
            return 'asia';
        }

        return $continent;
    }

    /**
     * @return array{total: int, countries: int, featured: Collection, groups: array<string, Collection>}
     *   groups: kıta => ülkeler [{code, name, flag, cities: [{city, places, things, guides, hasThings, hasGuides}]}]
     */
    public static function build(): array
    {
        $cities = City::visible()->whereNotNull('slug')->whereIn('id', InternalLinks::hubCityIds())
            ->with('country:id,code,name')
            ->get(['id', 'name', 'slug', 'country_id', 'population']);

        $places = Attraction::visible()->groupBy('city_id')->selectRaw('city_id, count(*) as n')->pluck('n', 'city_id');
        $things = Activity::visible()->groupBy('city_id')->selectRaw('city_id, count(*) as n')->pluck('n', 'city_id');
        // yazı listesi (/blog/city/…) yalnızca kendi rehber yazısı olan şehirde dizinde: sayı da oradan
        $guides = InternalLinks::blogCities()->pluck('blogs_count', 'id');

        $rows = $cities->map(fn (City $city) => (object) [
            'city' => $city,
            'places' => (int) ($places[$city->id] ?? 0),
            'things' => (int) ($things[$city->id] ?? 0),
            'guides' => (int) ($guides[$city->id] ?? 0),
        ]);

        $collator = class_exists(\Collator::class) ? new \Collator(app()->getLocale()) : null;
        $byName = fn ($a, $b) => $collator ? $collator->compare($a, $b) : strcmp($a, $b);

        $groups = $rows->groupBy(fn ($row) => (string) $row->city->country?->code)
            ->map(function (Collection $items, string $code) use ($byName) {
                return (object) [
                    'code' => $code,
                    'name' => $code !== '' ? Holidays::name($code) : '',
                    'flag' => $code !== '' ? Holidays::flag($code) : '📍',
                    'continent' => self::continent($code),
                    'cities' => $items->sort(fn ($a, $b) => $byName($a->city->name, $b->city->name))->values(),
                ];
            })
            ->sort(fn ($a, $b) => $byName($a->name, $b->name))
            ->groupBy('continent');

        $ordered = [];
        foreach (self::CONTINENTS as $key) {
            if (isset($groups[$key])) {
                $ordered[$key] = $groups[$key]->values();
            }
        }

        // Öne çıkanlar: şehrin kendi banner resmi olan en kalabalık şehirler (genel resim ya da ana sayfa resmi değil)
        $banners = rescue(fn () => PageBanner::where('page_key', 'cities')->whereNotNull('city_id')->whereNotNull('image')->where('image', '!=', '')
            ->whereIn('city_id', $cities->pluck('id'))->pluck('image', 'city_id'), collect(), false);
        $featured = $rows->filter(fn ($row) => $banners->has($row->city->id))
            ->sortByDesc(fn ($row) => [$row->things + $row->places, (int) $row->city->population])
            ->take(self::FEATURED)
            ->map(fn ($row) => (object) [...(array) $row, 'image' => \App\Models\ActivityImage::mediaUrl($banners[$row->city->id], 'sm')])
            ->values();

        return [
            'total' => $rows->count(),
            'countries' => $rows->pluck('city.country_id')->filter()->unique()->count(),
            'featured' => $featured,
            'groups' => $ordered,
        ];
    }
}
