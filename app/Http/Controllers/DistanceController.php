<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Support\CityPairs;
use App\Support\ExchangeRates;
use App\Support\Holidays;
use App\Support\LocalTime;
use App\Support\Weather;
use Illuminate\Http\Request;

/**
 * Şehir karşılaştırma: /distance (iki şehir seç + popüler çiftler) ve /distance/{a}/{b} (mesafe, yaklaşık uçuş süresi,
 * canlı saatler ve saat farkı, aramak için uygun saatler, iki şehrin turları ve gezi yazıları). Hesaplama: App\Support\CityPairs.
 * Bütün çiftler açılır; Google'a yalnızca seçilmiş çiftler (noindex değil) — ters yön (b/a) kanonik olarak alfabetik yöne bağlanır.
 */
class DistanceController extends Controller
{
    public function index(Request $request)
    {
        $cities = CityPairs::cities();

        // Formdan gelen seçim: /distance?from=…&to=… → çift sayfası
        $from = $cities->firstWhere('slug', (string) $request->query('from'));
        $to = $cities->firstWhere('slug', (string) $request->query('to'));
        if ($from && $to && $from->id !== $to->id) {
            return redirect()->route('distance.show', ['from' => $from->slug, 'to' => $to->slug]);
        }

        $hubs = $cities->whereIn('slug', CityPairs::HUBS)->values();
        $popular = collect();
        foreach ($hubs as $i => $a) {
            foreach ($hubs->slice($i + 1) as $b) {
                $popular->push([$a, $b]);
            }
        }

        return view('distance.index', [
            'cities' => $cities,
            'from' => $from,
            'popular' => $popular->shuffle(crc32(now()->toDateString()))->take(24)->values(),
        ]);
    }

    public function show(string $from, string $to)
    {
        $cities = CityPairs::cities();
        $a = $cities->firstWhere('slug', $from) ?? abort(404);
        $b = $cities->firstWhere('slug', $to) ?? abort(404);
        abort_if($a->id === $b->id, 404);

        $km = CityPairs::km($a, $b);
        $tzA = Weather::timezone($a);
        $tzB = Weather::timezone($b);
        $diff = CityPairs::offsetDiff($tzA, $tzB);

        // Önerilen turlar: iki şehirden sırayla (biri, öteki…), en fazla 12
        $tours = Activity::visible()->whereIn('city_id', [$a->id, $b->id])->with(['cover', 'city'])
            ->orderByDesc('is_popular')->orderBy('sort_order')->orderByDesc('id')->limit(40)->get()->groupBy('city_id');
        $activities = collect();
        for ($i = 0; $activities->count() < 12 && ($tours->get($a->id)?->get($i) || $tours->get($b->id)?->get($i)); $i++) {
            foreach ([$a->id, $b->id] as $id) {
                if (($item = $tours->get($id)?->get($i)) && $activities->count() < 12) {
                    $activities->push($item);
                }
            }
        }
        $blogs = Blog::published()->whereNotNull('slug')
            ->where(fn ($q) => $q->whereIn('city_id', [$a->id, $b->id])->orWhereHas('cities', fn ($q) => $q->whereIn('cities.id', [$a->id, $b->id])))
            ->latest('published_at')->limit(10)->get();

        // Karşılaştırma tablosu: iki şehrin bilgileri yan yana (hepsi sitede zaten olan kaynaklardan)
        $rates = ExchangeRates::table()['rates'] ?? [];
        $info = function (City $city, string $tz) {
            $weather = Weather::forecast($city);
            $sun = Weather::sun($city);
            $dayLength = null;
            if ($sun['sunrise'] && $sun['sunset']) {
                $m = ((int) substr($sun['sunset'], 0, 2) * 60 + (int) substr($sun['sunset'], 3, 2)) - ((int) substr($sun['sunrise'], 0, 2) * 60 + (int) substr($sun['sunrise'], 3, 2));
                $dayLength = $m > 0 ? $m : null;
            }
            $holidayCountry = Holidays::forCode($city->country?->code);
            $nextHoliday = null;
            if ($holidayCountry) {
                $today = now($tz)->startOfDay();
                foreach ($holidayCountry->years as $year) {
                    $nextHoliday = Holidays::holidays($holidayCountry->code, $year)->first(fn ($h) => $h->global && $h->day->gte($today));
                    if ($nextHoliday) {
                        $nextHoliday->url = route('holidays.show', ['country' => $holidayCountry->slug, 'year' => $year]);
                        break;
                    }
                }
            }

            return [
                'facts' => LocalTime::facts($city),
                'weather' => $weather['now'] ?? null,
                'sun' => $sun,
                'day' => $dayLength,
                'currency' => ExchangeRates::currencyOf($city->country?->code),
                'holiday' => $nextHoliday,
                'tours' => Activity::visible()->where('city_id', $city->id)->count(),
                'guides' => Blog::published()->where(fn ($q) => $q->where('city_id', $city->id)->orWhereHas('cities', fn ($q) => $q->where('cities.id', $city->id)))->count(),
            ];
        };
        $infoA = $info($a, $tzA);
        $infoB = $info($b, $tzB);
        $rate = null; // 1 A parası = ? B parası
        if ($infoA['currency'] && $infoB['currency'] && $infoA['currency'] !== $infoB['currency'] && !empty($rates[$infoA['currency']]) && !empty($rates[$infoB['currency']])) {
            $rate = $rates[$infoB['currency']] / $rates[$infoA['currency']];
        }

        $partners = fn ($city) => CityPairs::partners($city, $cities)->where('id', '!=', $a->id === $city->id ? $b->id : $a->id)->take(8);

        return view('distance.show', [
            'a' => $a,
            'b' => $b,
            'km' => $km,
            'miles' => $km * 0.621371,
            'flight' => CityPairs::flightMinutes($km),
            'tzA' => $tzA,
            'tzB' => $tzB,
            'diff' => $diff,
            'call' => CityPairs::callWindow($diff),
            'indexed' => CityPairs::isIndexed($a->slug, $b->slug),
            'canonicalReversed' => strcmp($a->slug, $b->slug) > 0,
            'activities' => $activities,
            // "tümünü gör": varış şehrinin ürün listesi; ürünü yoksa öbür şehrinki (boş şehir adresi yönlenir)
            'tourCity' => $tours->has($b->id) ? $b : ($tours->has($a->id) ? $a : null),
            'blogs' => $blogs,
            'moreA' => $partners($a),
            'moreB' => $partners($b),
            'cities' => $cities,
            'infoA' => $infoA,
            'infoB' => $infoB,
            'rate' => $rate,
            'imageA' => \App\Models\PageBanner::urls('cities', $a->id)['desktop'] ?? null,
            'imageB' => \App\Models\PageBanner::urls('cities', $b->id)['desktop'] ?? null,
        ]);
    }
}
