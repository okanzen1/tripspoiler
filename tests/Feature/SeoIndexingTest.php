<?php

namespace Tests\Feature;

use App\Http\Middleware\CanonicalHost;
use App\Models\City;
use App\Support\CityPairs;
use App\Support\Holidays;
use App\Support\LegacyRedirects;
use App\Support\PageSeo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Google'a verilen sayfaların kuralları (2026-12-25): karşılaştırma çiftleri, tatil sayfaları, parametreli adreslerin
 * robots değeri, site haritası dizinindeki <lastmod>, büyük harf / index.php / eski WordPress akış adresleri.
 * Veritabanı: bellekte SQLite, yalnızca gereken sütunlarla kurulan küçük tablolar.
 */
class SeoIndexingTest extends TestCase
{
    /** slug => [enlem, boylam, ülke kodu] */
    private const CITIES = [
        'istanbul' => [41.01, 28.98, 'TR'],
        'london' => [51.51, -0.13, 'GB'],
        'paris' => [48.86, 2.35, 'FR'],
        'rome' => [41.90, 12.50, 'IT'],
        'florence' => [43.77, 11.26, 'IT'],
        'milan' => [45.46, 9.19, 'IT'],
        'venice' => [45.44, 12.33, 'IT'],
        'naples' => [40.85, 14.27, 'IT'],
        'athens' => [37.98, 23.73, 'GR'],
        'tokyo' => [35.68, 139.69, 'JP'],
        'sydney' => [-33.87, 151.21, 'AU'],
        'melbourne' => [-37.81, 144.96, 'AU'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');

        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('slug')->nullable();
            $t->string('name')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id');
            $t->string('slug')->nullable();
            $t->text('name')->nullable();
            $t->boolean('active')->default(true);
            $t->decimal('latitude', 10, 6)->nullable();
            $t->decimal('longitude', 10, 6)->nullable();
            $t->integer('population')->default(0);
            $t->timestamps();
        });
        Schema::create('public_holidays', function (Blueprint $t) {
            $t->id();
            $t->string('country_code');
            $t->integer('year');
            $t->date('date');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->nullable();
            $t->string('slug')->nullable();
            $t->boolean('active')->default(true);
            $t->string('cover_path')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id');
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('attractions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug');
            $t->boolean('active')->default(true);
            $t->string('image_path')->nullable();
            $t->timestamps();
        });

        $countries = [];
        foreach (['TR' => 'turkiye', 'GB' => 'united-kingdom', 'FR' => 'france', 'IT' => 'italy', 'GR' => 'greece', 'JP' => 'japan', 'AU' => 'australia', 'DE' => 'germany'] as $code => $slug) {
            $countries[$code] = DB::table('countries')->insertGetId(['code' => $code, 'slug' => $slug, 'name' => ucfirst($slug), 'active' => true]);
        }
        foreach (self::CITIES as $slug => [$lat, $lng, $code]) {
            DB::table('cities')->insert([
                'country_id' => $countries[$code], 'slug' => $slug, 'name' => json_encode(['en' => ucfirst($slug)]), 'active' => true,
                'latitude' => $lat, 'longitude' => $lng, 'updated_at' => '2026-11-01 10:00:00', 'created_at' => '2026-01-01 10:00:00',
            ]);
        }
        // Tatil bilgisi: şehrimiz olan Türkiye + şehrimiz olmayan Almanya; Türkiye'nin geçmiş yılı (2025) da duruyor
        foreach ([['TR', 2025], ['TR', 2026], ['TR', 2027], ['DE', 2026], ['DE', 2027]] as [$code, $year]) {
            DB::table('public_holidays')->insert(['country_code' => $code, 'year' => $year, 'date' => "{$year}-01-01", 'name' => "New Year's Day"]);
        }
    }

    // --- Karşılaştırma çiftleri ---------------------------------------------------------------------------------

    private function cityModels()
    {
        return City::query()->orderBy('id')->get();
    }

    public function test_distance_rule_keeps_neighbours_nearest_hub_and_hub_pairs_only(): void
    {
        $pairs = CityPairs::pairsFor($this->cityModels());

        // en yakın komşular
        $this->assertArrayHasKey('florence|rome', $pairs);
        $this->assertArrayHasKey('melbourne|sydney', $pairs);
        $this->assertArrayHasKey('milan|venice', $pairs);
        // merkezler arası
        $this->assertArrayHasKey('london|paris', $pairs);
        $this->assertArrayHasKey('istanbul|tokyo', $pairs);
        // en yakın merkez (Sidney'e en yakın merkez Tokyo)
        $this->assertArrayHasKey('sydney|tokyo', $pairs);
        // uzak, merkez olmayan çiftler Google'a verilmez
        $this->assertArrayNotHasKey('florence|melbourne', $pairs);
        $this->assertArrayNotHasKey('athens|sydney', $pairs);
        // eskiden her şehir × her merkez veriliyordu: Melbourne–Londra artık yok
        $this->assertArrayNotHasKey('london|melbourne', $pairs);

        // üst sınır: şehir başına (komşu + merkez) + merkezler arası çiftler
        $cities = count(self::CITIES);
        $hubs = count(array_intersect(array_keys(self::CITIES), CityPairs::HUBS));
        $this->assertLessThanOrEqual($cities * (CityPairs::NEAREST + CityPairs::NEAREST_HUBS) + $hubs * ($hubs - 1) / 2, count($pairs));
        // anahtarlar alfabetik ve tek yönlü
        foreach (array_keys($pairs) as $key) {
            [$a, $b] = explode('|', $key);
            $this->assertLessThan(0, strcmp($a, $b), $key);
        }
    }

    public function test_distance_is_indexed_is_direction_independent(): void
    {
        $this->assertTrue(CityPairs::isIndexed('rome', 'florence'));
        $this->assertTrue(CityPairs::isIndexed('florence', 'rome'));
        $this->assertFalse(CityPairs::isIndexed('melbourne', 'florence'));
    }

    public function test_distance_sitemap_lists_only_indexed_pairs_in_alphabetical_direction(): void
    {
        $xml = $this->get('/sitemaps/en-distance.xml')->assertOk()->getContent();
        preg_match_all('#<url>\s*<loc>[^<]*/en/distance/([a-z-]+)/([a-z-]+)</loc>#', $xml, $m, PREG_SET_ORDER);

        $listed = array_map(fn ($row) => $row[1] . '|' . $row[2], $m);
        $this->assertSame(array_keys(CityPairs::indexed()), $listed);
        $this->assertStringContainsString('/en/distance/florence/rome<', $xml);
        $this->assertStringNotContainsString('/en/distance/rome/florence<', $xml);
        $this->assertStringNotContainsString('/en/distance/florence/melbourne<', $xml);
        $this->assertStringContainsString('/en/distance</loc>', $xml);
    }

    // --- Tatil sayfaları ---------------------------------------------------------------------------------------

    public function test_holiday_pages_are_indexed_only_for_our_countries_this_year_and_later(): void
    {
        $turkey = Holidays::find('turkiye');
        $germany = Holidays::find('germany');

        $this->assertTrue(Holidays::isIndexed($turkey, 2026));
        $this->assertTrue(Holidays::isIndexed($turkey, 2027));
        $this->assertFalse(Holidays::isIndexed($turkey, 2025)); // geçmiş yıl
        $this->assertFalse(Holidays::isIndexed($germany, 2027)); // sitede Almanya şehri yok
    }

    public function test_holiday_sitemap_lists_only_indexed_pages(): void
    {
        $xml = $this->get('/sitemaps/en-holidays.xml')->assertOk()->getContent();

        $this->assertStringContainsString('/en/holidays</loc>', $xml);
        $this->assertStringContainsString('/en/holidays/turkiye/2026</loc>', $xml);
        $this->assertStringContainsString('/en/holidays/turkiye/2027</loc>', $xml);
        $this->assertStringNotContainsString('/en/holidays/turkiye/2025</loc>', $xml);
        $this->assertStringNotContainsString('/en/holidays/germany/', $xml);
    }

    public function test_hidden_city_removes_its_country_from_holiday_index(): void
    {
        DB::table('cities')->where('slug', 'istanbul')->update(['active' => false]);

        $this->assertFalse(Holidays::isIndexed(Holidays::find('turkiye'), 2027));
    }

    // --- Parametreli adresler ----------------------------------------------------------------------------------

    private function robotsFor(string $uri, string $fromView = 'index, follow'): string
    {
        $this->app->instance('request', Request::create($uri));

        return PageSeo::robots($fromView);
    }

    public function test_parameter_pages_are_noindex_follow(): void
    {
        foreach (['/en/weather?city=rome', '/en/time?city=paris', '/en/activities?type=pass', '/en/activities?city=rome&type=pass',
            // eski şehir adresi (kalıcı adrese 301 ile yönlenir) ve süzülmüş şehir listesi
            '/en/activities?city=rome', '/en/activities/city/rome?type=pass',
            '/en/blog?tag=food', '/en/reviews?sort=newest', '/en/reviews?page=2&sort=oldest'] as $uri) {
            $this->assertSame('noindex, follow', $this->robotsFor($uri), $uri);
        }
    }

    public function test_clean_tracking_and_paginated_pages_keep_their_robots(): void
    {
        foreach (['/en/weather', '/en/activities', '/en/blog?utm_source=pinterest&utm_medium=social', '/en/weather?gclid=abc',
            '/en/reviews?page=2', '/en/reviews?page=1',
            // şehrin ürün listesinin kalıcı adresi ("Things to do in Rome") dizinde kalır
            '/en/activities/city/rome', '/en/activities/city/rome?page=2', '/en/activities/city/rome?utm_source=x'] as $uri) {
            $this->assertSame('index, follow', $this->robotsFor($uri), $uri);
        }
        // görünümün kendi noindex'i korunur
        $this->assertSame('noindex, follow', $this->robotsFor('/en/distance/rome/florence', 'noindex, follow'));
    }

    // --- Site haritası dizini ----------------------------------------------------------------------------------

    public function test_sitemap_index_lastmod_is_latest_real_change_not_generation_time(): void
    {
        DB::table('cities')->where('slug', 'rome')->update(['updated_at' => '2026-12-20 08:30:00']);
        DB::table('blogs')->insert([
            ['city_id' => 1, 'slug' => 'a', 'active' => true, 'cover_path' => 'x.webp', 'published_at' => '2026-12-10 09:00:00', 'updated_at' => '2026-12-11 09:00:00'],
            // yayında değil (kapaksız): sayılmaz
            ['city_id' => 1, 'slug' => 'b', 'active' => true, 'cover_path' => null, 'published_at' => '2026-12-24 09:00:00', 'updated_at' => '2026-12-24 09:00:00'],
        ]);
        $activity = DB::table('activities')->insertGetId(['city_id' => 1, 'slug' => 'tour', 'active' => true, 'updated_at' => '2026-12-05 07:00:00']);
        DB::table('activity_images')->insert(['activity_id' => $activity]);
        // resimsiz ürün görünmez: tarihi sayılmaz
        DB::table('activities')->insert(['city_id' => 1, 'slug' => 'no-image', 'active' => true, 'updated_at' => '2026-12-23 07:00:00']);

        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();

        $lastmod = function (string $name) use ($xml) {
            preg_match('#<loc>[^<]*/sitemaps/' . $name . '\.xml</loc>(?:<lastmod>([^<]+)</lastmod>)?</sitemap>#', $xml, $m);
            $this->assertNotEmpty($m, "{$name} dizinde yok");

            return isset($m[1]) ? \Illuminate\Support\Carbon::parse($m[1]) : null;
        };

        $this->assertTrue($lastmod('en-cities')->equalTo(\Illuminate\Support\Carbon::parse('2026-12-20 08:30:00')));
        $this->assertTrue($lastmod('tr-cities')->equalTo(\Illuminate\Support\Carbon::parse('2026-12-20 08:30:00')));
        $this->assertTrue($lastmod('en-blog')->equalTo(\Illuminate\Support\Carbon::parse('2026-12-11 09:00:00')));
        $this->assertTrue($lastmod('en-activities')->equalTo(\Illuminate\Support\Carbon::parse('2026-12-05 07:00:00')));
        // kendi tarihi olmayan haritalarda tarih yazılmaz (eskiden hepsine "şimdi" yazılıyordu)
        $this->assertNull($lastmod('en-pages'));
        $this->assertNull($lastmod('en-distance'));
        $this->assertNull($lastmod('en-holidays'));
        $this->assertStringNotContainsString(now()->toAtomString(), $xml);
    }

    // --- Kopya adresler ----------------------------------------------------------------------------------------

    private function canonicalHost(string $uri, string $method = 'GET')
    {
        return (new CanonicalHost())->handle(Request::create('http://localhost' . $uri, $method), fn () => response('ok'));
    }

    public function test_uppercase_urls_redirect_to_lowercase(): void
    {
        $response = $this->canonicalHost('/en/cities/ISTANBUL');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('http://localhost/en/cities/istanbul', $response->headers->get('Location'));

        $response = $this->canonicalHost('/EN/Blog/Some-Post?utm_source=X');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('http://localhost/en/blog/some-post?utm_source=X', $response->headers->get('Location'));
    }

    public function test_lowercase_encoded_and_file_urls_are_untouched(): void
    {
        foreach (['/en/cities/istanbul', '/ja/blog/%E6%9D%B1%E4%BA%AC', '/build/assets/app-AbC12.js', '/images/Logo.PNG'] as $uri) {
            $this->assertSame(200, $this->canonicalHost($uri)->getStatusCode(), $uri);
        }
        // form gönderimi yönlendirilmez
        $this->assertSame(200, $this->canonicalHost('/en/Contact', 'POST')->getStatusCode());
    }

    public function test_index_php_urls_redirect_to_clean_urls(): void
    {
        $response = $this->canonicalHost('/index.php');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('http://localhost/', $response->headers->get('Location'));

        $response = $this->canonicalHost('/index.php/en/cities?x=1');
        $this->assertSame(301, $response->getStatusCode());
        $this->assertSame('http://localhost/en/cities?x=1', $response->headers->get('Location'));
    }

    public function test_old_wordpress_feeds_redirect_or_are_gone(): void
    {
        foreach (['/feed' => '/en/blog/feed', '/feed/rss2' => '/en/blog/feed', '/comments/feed' => '/en/blog/feed', '/tr/feed' => '/tr/blog/feed', '/de/feed/atom' => '/de/blog/feed'] as $from => $to) {
            $response = LegacyRedirects::respond(Request::create($from));
            $this->assertSame(301, $response?->getStatusCode(), $from);
            $this->assertStringEndsWith($to, $response->headers->get('Location'), $from);
        }
        foreach (['/some-old-post/feed', '/category/travel/feed', '/en/blog/some-post/feed'] as $uri) {
            $this->assertSame(410, LegacyRedirects::respond(Request::create($uri))?->getStatusCode(), $uri);
        }
        // akış olmayan adres bu kurala takılmaz
        $this->assertNull(LegacyRedirects::respond(Request::create('/en/feedback')));
    }
}
