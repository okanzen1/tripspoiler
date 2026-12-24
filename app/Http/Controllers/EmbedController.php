<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PageCache;
use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Support\CityPairs;
use App\Support\Embed;
use App\Support\Holidays;
use App\Support\LocalTime;
use App\Support\Popularity;
use App\Support\Weather;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gömülebilir araçlar (/embed/holidays/{ülke}, /embed/time/{şehir}, /embed/distance/{a}/{b}), içerik kutuları
 * (/embed/guide/{yazı}, /embed/city-guides/{şehir}, /embed/things-to-do/{şehir}, /embed/activity/{ürün}) ve hepsini
 * tanıtan /widgets sayfası. İçerik kutularında fiyat ve partner (satın alma) bağlantısı YOK: yalnızca bizim sayfalarımız. Gömme sayfaları başka sitelerde iframe içinde açılır:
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

    /** Rehber yazısı kartı: kapak, başlık, kısa özet, okuma süresi, "Rehberin tamamını oku" */
    public function guide(Request $request, string $post): Response
    {
        return $this->serve($request, 'guide', [$post], function (string $lang) use ($post) {
            $blog = self::findBySlug(Blog::published()->with('city'), $post);
            if (!$blog) {
                return null;
            }
            // metinler bağlantının gittiği sayfanın dilinde (yarım çeviri gösterilmez)
            $shown = \App\Support\Translated::isComplete($blog, $lang) ? $lang : 'en';
            $link = Embed::postUrl($blog, $lang);

            return [
                'title' => Embed::postTitle($blog, $lang),
                'excerpt' => Embed::plain($blog->getTranslation('excerpt', $shown) ?: $blog->getTranslation('content', $shown), 220),
                'image' => $blog->coverUrl('sm'),
                'city' => $blog->city?->name,
                'kicker' => __('blog-page.min_read', ['count' => $blog->readingMinutes()]),
                'cta' => __('embed.read_guide'),
                'link' => $link,
            ];
        });
    }

    /** Şehrin en iyi rehberleri (3–5 yazı): küçük resim + başlık; altta şehrin bütün rehberleri */
    public function cityGuides(Request $request, string $city): Response
    {
        return $this->serve($request, 'city-guides', [$city], function (string $lang) use ($city) {
            $found = City::visible()->where('slug', $city)->first();
            if (!$found) {
                return null;
            }
            // yalnızca şehrin KENDİ rehberleri (genel yazılar değil): yoksa şehrin rehber sayfası zayıf (noindex) sayılır
            $posts = Blog::published()->guides()->whereHas('cities', fn ($q) => $q->whereKey($found->id))
                ->orderByRaw('sort_order = 0 desc')->orderBy('sort_order')->latest('published_at')->latest('id')
                ->limit(5)->get();
            if ($posts->isEmpty()) {
                return null;
            }

            return [
                'title' => __('embed.guides_heading', ['city' => $found->name]),
                'items' => $posts->map(fn (Blog $b) => [
                    'title' => Embed::postTitle($b, $lang),
                    'image' => $b->coverUrl('sm'),
                    'meta' => __('blog-page.min_read', ['count' => $b->readingMinutes()]),
                    'url' => Embed::postUrl($b, $lang),
                ])->all(),
                'more' => __('embed.all_guides', ['city' => $found->name]),
                'link' => Embed::site($lang, 'blog/city/' . $found->slug),
            ];
        });
    }

    /** Şehirde yapılacaklar (3–5 popüler aktivite): resim, ad, varsa puan. Fiyat ve partner bağlantısı yok */
    public function thingsToDo(Request $request, string $city): Response
    {
        return $this->serve($request, 'things-to-do', [$city], function (string $lang) use ($city) {
            $found = City::visible()->where('slug', $city)->first();
            if (!$found) {
                return null;
            }
            $activities = self::withRating(Popularity::cityOrder(Activity::visible()->where('city_id', $found->id)->with('cover')))
                ->limit(5)->get();
            if ($activities->isEmpty()) {
                return null;
            }

            return [
                'title' => __('embed.todo_heading', ['city' => $found->name]),
                'items' => $activities->map(fn (Activity $a) => [
                    'title' => Embed::activityTitle($a, $lang),
                    'image' => $a->cover?->url('sm'),
                    'meta' => self::ratingText($a, $lang),
                    'url' => Embed::activityUrl($a, $lang),
                ])->all(),
                'more' => __('embed.all_todo'),
                'link' => Embed::site($lang, 'activities/city/' . $found->slug),
            ];
        });
    }

    /** Tek aktivite kartı: resim, ad, şehir, varsa puan ve süre, kısa açıklama. Fiyat ve partner bağlantısı yok */
    public function activity(Request $request, string $activity): Response
    {
        return $this->serve($request, 'activity', [$activity], function (string $lang) use ($activity) {
            $found = self::findBySlug(self::withRating(Activity::visible()->with(['cover', 'city'])), $activity);
            if (!$found) {
                return null;
            }

            $shown = \App\Support\Translated::isComplete($found, $lang) ? $lang : 'en';

            return [
                'title' => Embed::activityTitle($found, $lang),
                'excerpt' => Embed::plain($found->getTranslation('description', $shown), 200),
                'image' => $found->cover?->url('sm'),
                'city' => $found->city?->name,
                'kicker' => implode(' · ', array_filter([self::ratingText($found, $lang), trim((string) $found->duration)])) ?: null,
                'cta' => __('embed.see_activity'),
                'link' => Embed::activityUrl($found, $lang),
            ];
        });
    }

    /** Yazı / ürün adresteki slug ile (İngilizce ya da herhangi bir dilin adresi); yoksa null (iframe içinde küçük 404) */
    private static function findBySlug($query, string $slug): Blog|Activity|null
    {
        try {
            return $query->getModel()::firstBySlugOrFail($query, $slug);
        } catch (HttpException) {
            return null;
        }
    }

    /** Onaylı yorumların ortalaması ve sayısı (sitedeki yorumlar; yorumu olmayan üründe puan gösterilmez) */
    private static function withRating($query)
    {
        return $query->withCount(['reviews as rating_count' => fn ($q) => $q->reorder()])
            ->withAvg(['reviews as rating_avg' => fn ($q) => $q->reorder()], 'rating');
    }

    private static function ratingText(Activity $a, string $lang): ?string
    {
        $count = (int) ($a->rating_count ?? 0);
        if ($count < 1) {
            return null;
        }
        $avg = class_exists(\NumberFormatter::class)
            ? (new \NumberFormatter($lang, \NumberFormatter::DECIMAL))->format(round((float) $a->rating_avg, 1))
            : number_format((float) $a->rating_avg, 1);

        return '★ ' . $avg . ' · ' . trans_choice('embed.reviews', $count, ['count' => Embed::number($count, $lang)]);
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

        // İçerik kutuları: seçim listeleri kısa tutulur (sayfa hafif kalsın); her yazı / ürün kendi sayfasından da gömülebilir
        $lang = app()->getLocale();
        $flag = fn (?City $c) => $c?->country ? Holidays::flag($c->country->code) : '';
        $guideCities = City::visible()->with('country')->whereHas('blogs', fn ($q) => $q->published()->guides())->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(fn (City $c) => [$c->slug, $c->name, $flag($c)])->values();
        $todoCities = City::visible()->with('country')->whereHas('activities', fn ($q) => $q->active())->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(fn (City $c) => [$c->slug, $c->name, $flag($c)])->values();
        $posts = Blog::published()->guides()->with('city.country')->latest('published_at')->latest('id')->limit(40)->get();
        $products = Popularity::rank(Activity::visible()->with('city.country'))->limit(40)->get();
        // seçim listesinde görünen ad = kod altındaki bağlantının metni (bağlantının gittiği dildeki başlık)
        $postList = $posts->map(fn (Blog $b) => [$b->slug, Embed::postTitle($b, $lang), $flag($b->city)])->values();
        $productList = $products->map(fn (Activity $a) => [$a->slug, Embed::activityTitle($a, $lang), $flag($a->city)])->values();
        $cityPick = fn ($list) => $list->isNotEmpty() ? $pick($list, ['istanbul', 'london', 'paris', 'rome']) : null;
        $guideCity = $cityPick($guideCities);
        $todoCity = $cityPick($todoCities);

        return view('other.widgets', [
            'countries' => $countries,
            'cities' => $cities,
            'guideCities' => $guideCities,
            'todoCities' => $todoCities,
            'postList' => $postList,
            'productList' => $productList,
            'guide' => $posts->isNotEmpty() ? Embed::box('guide', ['post' => [$posts[0]->slug, Embed::postTitle($posts[0], $lang)]], null,
                ['post' => $posts->mapWithKeys(fn (Blog $b) => [$b->slug => Embed::postUrl($b, $lang)])->all()]) : null,
            'cityGuides' => $guideCity ? Embed::box('city-guides', ['city' => [$guideCity[0], $guideCity[1]]]) : null,
            'thingsToDo' => $todoCity ? Embed::box('things-to-do', ['city' => [$todoCity[0], $todoCity[1]]]) : null,
            'activity' => $products->isNotEmpty() ? Embed::box('activity', ['activity' => [$products[0]->slug, Embed::activityTitle($products[0], $lang)]], null,
                ['activity' => $products->mapWithKeys(fn (Activity $a) => [$a->slug => Embed::activityUrl($a, $lang)])->all()]) : null,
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
