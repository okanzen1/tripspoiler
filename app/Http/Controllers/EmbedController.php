<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PageCache;
use App\Models\City;
use App\Support\CityPairs;
use App\Support\Embed;
use App\Support\Holidays;
use App\Support\LocalTime;
use App\Support\Weather;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gömülebilir araçlar (/embed/holidays/{ülke}, /embed/time/{şehir}, /embed/distance/{a}/{b}) ve hepsini tanıtan
 * /widgets sayfası. Gömme sayfaları başka sitelerde iframe içinde açılır:
 *  - "web" grubu dışında (routes/web.php): oturum, çerez, CSRF yok; dil ?lang= ile (App\Support\Embed)
 *  - Hazır HTML dosya önbelleğinde 1 gün: önbellekte varsa veritabanına hiç gidilmez (paylaşımlı sunucu yükü)
 *  - Tarayıcı / Cloudflare için Cache-Control public 1 gün; noindex (X-Robots-Tag + meta)
 *  - iframe izni yalnızca bu adreslerde (App\Http\Middleware\SecurityHeaders: frame-ancestors *)
 *  - Önbellekte olmayan istekler kişi başına dakikada 30, toplam dakikada 300 (bot binlerce şehir çifti açıp sunucuyu yormasın)
 * Saat ve "geçmiş / sıradaki tatil" tarayıcıda hesaplanır: hazır HTML gün boyu doğru kalır.
 */
class EmbedController extends Controller
{
    private const TTL = 86400;

    public function holidays(Request $request, string $country, ?string $year = null): Response
    {
        return $this->serve($request, 'holidays', [$country, $year ?? 'auto'], function (string $lang) use ($country, $year) {
            $found = Holidays::find($country);
            if (!$found) {
                return null;
            }
            // Yılı olmayan adres her zaman güncel yılı gösterir; silinmiş eski yıl (ör. 2026) da kırık kalmasın, güncel yıla döner
            $year = $year !== null && in_array((int) $year, $found->years, true) ? (int) $year : Holidays::focusYear($found);
            $all = Holidays::holidays($found->code, $year);
            if ($all->isEmpty()) {
                return null;
            }
            $national = $all->where('global', true)->values();
            $name = Holidays::name($found->code, $lang);

            return [
                'title' => __('holidays.title', ['country' => $name, 'year' => $year]),
                'flag' => Holidays::flag($found->code),
                'rows' => ($national->isNotEmpty() ? $national : $all)->map(fn ($h) => [
                    'iso' => $h->day->toDateString(),
                    'date' => Embed::date($h->day, $lang, 'dMMM'),
                    'weekday' => Embed::date($h->day, $lang, 'EEE'),
                    'label' => $h->label,
                    'tentative' => (bool) $h->tentative,
                    'regional' => !$h->global,
                ])->all(),
                'link' => Embed::site($lang, 'holidays/' . $found->slug),
            ];
        });
    }

    public function time(Request $request, string $city): Response
    {
        return $this->serve($request, 'time', [$city], function (string $lang) use ($city) {
            $found = City::visible()->with('country')->where('slug', $city)->first();
            if (!$found) {
                return null;
            }
            $facts = LocalTime::facts($found);

            return [
                'title' => __('time.title', ['city' => $found->name]),
                'city' => $found->name,
                'country' => $found->country ? Holidays::name($found->country->code, $lang) : '',
                'flag' => $found->country ? Holidays::flag($found->country->code) : '',
                'tz' => $facts['tz'],
                'offset' => $facts['offset'],
                'link' => Embed::site($lang, 'cities/' . $found->slug), // /time?city= noindex; şehir sayfası Google'a açık
            ];
        });
    }

    public function distance(Request $request, string $from, string $to): Response
    {
        return $this->serve($request, 'distance', [$from, $to], function (string $lang) use ($from, $to) {
            if ($from === $to) {
                return null;
            }
            $cities = CityPairs::cities();
            $a = $cities->firstWhere('slug', $from);
            $b = $cities->firstWhere('slug', $to);
            if (!$a || !$b) {
                return null;
            }
            $km = CityPairs::km($a, $b);
            $flight = CityPairs::flightMinutes($km);
            [$p, $q] = strcmp($a->slug, $b->slug) <= 0 ? [$a, $b] : [$b, $a];

            return [
                'title' => __('distance.title', ['from' => $a->name, 'to' => $b->name]),
                'a' => ['name' => $a->name, 'tz' => Weather::timezone($a), 'flag' => $a->country ? Holidays::flag($a->country->code) : ''],
                'b' => ['name' => $b->name, 'tz' => Weather::timezone($b), 'flag' => $b->country ? Holidays::flag($b->country->code) : ''],
                'km' => Embed::number($km, $lang),
                'mi' => Embed::number($km * 0.621371, $lang),
                'flight' => $flight,
                // Google'a verilmeyen çiftte bağlantı karşılaştırma giriş sayfasına
                'link' => Embed::site($lang, CityPairs::isIndexed($a->slug, $b->slug) ? "distance/{$p->slug}/{$q->slug}" : 'distance'),
            ];
        });
    }

    /** Hepsini tanıtan sayfa (/widgets): her araç için örnek, seçim kutuları ve kopyalanacak kod */
    public function widgets()
    {
        $countries = Holidays::countries()
            ->map(fn ($c) => (object) ['slug' => $c->slug, 'name' => Holidays::name($c->code), 'flag' => Holidays::flag($c->code)])
            ->sort(Holidays::byName())->map(fn ($c) => [$c->slug, $c->name, $c->flag])->values();
        $cities = CityPairs::cities()->map(fn (City $c) => [$c->slug, $c->name, $c->country ? Holidays::flag($c->country->code) : ''])->values();
        $pick = fn ($list, array $wanted, int $skip = 0) => collect($wanted)->map(fn ($slug) => $list->firstWhere(0, $slug))->filter()->skip($skip)->first()
            ?? $list->get($skip) ?? $list->first();

        $country = $countries->isNotEmpty() ? $pick($countries, ['spain', 'united-kingdom', 'united-states', 'germany']) : null;
        $city = $cities->isNotEmpty() ? $pick($cities, ['istanbul', 'london', 'paris', 'rome']) : null;
        $from = $cities->count() > 1 ? $pick($cities, ['london', 'paris', 'rome', 'istanbul']) : null;
        $to = $from ? $cities->where(0, '!=', $from[0])->values()->pipe(fn ($rest) => $pick($rest, ['paris', 'rome', 'london', 'istanbul'])) : null;

        return view('other.widgets', [
            'countries' => $countries,
            'cities' => $cities,
            'holidays' => $country ? Embed::box('holidays', ['country' => [$country[0], $country[1]]]) : null,
            'time' => $city ? Embed::box('time', ['city' => [$city[0], $city[1]]]) : null,
            'distance' => $from && $to ? Embed::box('distance', ['a' => [$from[0], $from[1]], 'b' => [$to[0], $to[1]]], array_keys(CityPairs::indexed())) : null,
        ]);
    }

    /**
     * Ortak akış: dosya önbelleğinde hazır HTML varsa doğrudan (veritabanı yok); yoksa $build ile bilgiyi hazırlar,
     * sayfayı çizer ve saklar. $build null dönerse (bilinmeyen ülke / şehir) küçük 404 (önbelleğe girmez).
     *
     * @param  list<string>  $params
     * @param  Closure(string): ?array  $build
     */
    private function serve(Request $request, string $type, array $params, Closure $build): Response
    {
        [$lang, $theme] = Embed::options($request);
        $headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            'X-Robots-Tag' => 'noindex, follow',
        ];

        // Kod sürümü anahtarda: yeni kod gelince (git pull) eski hazır sayfalar kullanılmaz
        $key = 'embed:' . sha1(implode('|', [$type, ...$params, $lang, $theme, PageCache::commit()]));
        $store = Cache::store('file');
        $html = rescue(fn () => $store->get($key), null, false);

        if (is_string($html) && $html !== '') {
            return response($html, 200, $headers + $this->cacheHeaders() + ['X-Embed-Cache' => 'hit']);
        }

        // Güvenlik ağı: önbellekte olmayan sayfa veritabanına gider, sayısı sınırlı
        $limiter = new RateLimiter($store);
        foreach (['embed-miss:' . sha1((string) $request->ip()) => 30, 'embed-miss:all' => 300] as $name => $max) {
            if ($limiter->tooManyAttempts($name, $max)) {
                return response('Too many requests', 429, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => '60', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
            }
            $limiter->hit($name, 60);
        }

        app()->setLocale($lang);
        $data = $build($lang);
        if ($data === null) {
            return response(view('embed.missing', ['lang' => $lang, 'dir' => Embed::dir($lang), 'theme' => $theme])->render(), 404, $headers + [
                'Cache-Control' => 'public, max-age=600',
            ]);
        }

        $html = view('embed.' . $type, [...$data, 'lang' => $lang, 'dir' => Embed::dir($lang), 'theme' => $theme])->render();
        rescue(fn () => $store->put($key, $html, self::TTL), null, false);

        return response($html, 200, $headers + $this->cacheHeaders() + ['X-Embed-Cache' => 'miss']);
    }

    /** @return array<string, string> tarayıcı ve ara önbellekler (Cloudflare) 1 gün tutar, sonra arka planda tazeler */
    private function cacheHeaders(): array
    {
        return ['Cache-Control' => 'public, max-age=' . self::TTL . ', s-maxage=' . self::TTL . ', stale-while-revalidate=604800'];
    }
}
