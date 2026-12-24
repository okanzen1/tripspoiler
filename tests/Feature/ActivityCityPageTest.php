<?php

namespace Tests\Feature;

use App\Support\PageSeo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Şehrin ürün listesinin kalıcı adresi (/activities/city/{şehir}, "Things to do in …"): 200 + kendi canonical'ı + dizinde,
 * eski ?city= adresleri tek adımda 301, süzülmüş sürüm noindex, olmayan şehir 404, ürünü olmayan şehir yönlenir,
 * ürün adreslerini yutmaz, site haritasında yalnızca ürünü olan şehirler.
 * Veritabanı: bellekte SQLite, yalnızca gereken tablolar. Sayfa görünümü yerine küçük bir test görünümü çizilir
 * (gerçek sayfa onlarca panel tablosuna dayanıyor; o kısım yerelde gerçek veriyle denenir).
 */
class ActivityCityPageTest extends TestCase
{
    private string $views;

    private string $base;

    protected function setUp(): void
    {
        // Dil önekli adresler uygulama açılırken bir kez kurulur (LaravelLocalization::setLocale): testte /en/… olsun
        putenv('ROUTING_LOCALE=en');
        parent::setUp();
        Cache::store('file')->flush();
        $this->base = rtrim(url('/'), '/');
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
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('partner_id')->nullable();
            $t->string('slug')->nullable();
            $t->text('slugs')->nullable();
            $t->text('name')->nullable();
            $t->string('type')->default('product');
            $t->boolean('is_popular')->default(false);
            $t->boolean('audio_guide')->default(false);
            $t->integer('sort_order')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id');
            $t->string('path')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('page_banners', function (Blueprint $t) {
            $t->id();
            $t->string('page_key');
            $t->foreignId('city_id')->nullable();
            $t->string('image')->nullable();
            $t->string('image_mobile')->nullable();
            $t->integer('focus')->nullable();
            $t->timestamps();
        });
        Schema::create('city_guide_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('topic_id')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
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

        $tr = DB::table('countries')->insertGetId(['code' => 'TR', 'slug' => 'turkiye', 'name' => 'Turkiye']);
        $it = DB::table('countries')->insertGetId(['code' => 'IT', 'slug' => 'italy', 'name' => 'Italy']);
        foreach ([['istanbul', $tr, 15000000], ['rome', $it, 2800000], ['florence', $it, 380000]] as [$slug, $country, $population]) {
            DB::table('cities')->insert(['country_id' => $country, 'slug' => $slug, 'name' => json_encode(['en' => ucfirst($slug)]), 'population' => $population, 'updated_at' => '2026-11-01 10:00:00']);
        }
        // gizli şehir: sitede yok
        DB::table('cities')->insert(['country_id' => $it, 'slug' => 'hidden', 'name' => json_encode(['en' => 'Hidden']), 'active' => false]);

        $this->activity(1, 'blue-mosque-tour', '2026-12-01 09:00:00');
        $this->activity(1, 'bosphorus-cruise', '2026-12-10 09:00:00');
        $this->activity(2, 'colosseum-tickets', '2026-12-05 09:00:00');
        // resimsiz ürün görünmez: tarihi sayılmaz
        $this->activity(2, 'no-image', '2026-12-24 09:00:00', false);
        // Floransa'nın yalnızca resimsiz ürünü var: görünür ürünü yok
        $this->activity(3, 'uffizi-draft', '2026-12-20 09:00:00', false);
        // adresi tam "city" olan bir ürün olsa bile /activities/city yine ürün sayfasına gider
        $this->activity(2, 'city', '2026-11-01 09:00:00');

        // Sayfanın kendisi yerine küçük görünüm: canonical, robots, hreflang ve seçili şehir
        $this->views = sys_get_temp_dir() . '/ts-activity-city-views-' . getmypid();
        @mkdir($this->views . '/activities', 0777, true);
        file_put_contents($this->views . '/activities/index.blade.php',
            "CITY={{ \$city?->slug }}|COUNT={{ \$activities->count() }}|CANONICAL={{ \\App\\Support\\Schema::canonical() }}|ROBOTS={{ \\App\\Support\\PageSeo::robots('index, follow') }}\n"
            . "@foreach (array_keys(LaravelLocalization::getSupportedLocales()) as \$l)HREFLANG[{{ \$l }}]={{ \\App\\Support\\Schema::canonical(\$l) }}\n@endforeach");
        app('view')->getFinder()->prependLocation($this->views);
    }

    protected function tearDown(): void
    {
        @unlink($this->views . '/activities/index.blade.php');
        @rmdir($this->views . '/activities');
        @rmdir($this->views);
        putenv('ROUTING_LOCALE');
        parent::tearDown();
    }

    private function activity(int $cityId, string $slug, string $updated, bool $image = true): void
    {
        $id = DB::table('activities')->insertGetId(['city_id' => $cityId, 'slug' => $slug, 'name' => json_encode(['en' => $slug]), 'updated_at' => $updated]);
        if ($image) {
            DB::table('activity_images')->insert(['activity_id' => $id, 'path' => "{$slug}.webp"]);
        }
    }

    public function test_clean_city_url_renders_with_self_canonical_and_is_indexable(): void
    {
        // LaravelLocalization adresi açılıştaki istekten okur: test isteğiyle yeniden kurulsun (gerçek istekte zaten öyle)
        $this->app->forgetInstance(\Mcamara\LaravelLocalization\LaravelLocalization::class);
        \Mcamara\LaravelLocalization\Facades\LaravelLocalization::clearResolvedInstance('laravellocalization');
        $body = $this->get('/en/activities/city/istanbul')->assertOk()->getContent();

        $this->assertStringContainsString('CITY=istanbul|COUNT=2|', $body);
        $this->assertStringContainsString('CANONICAL=' . $this->base . '/en/activities/city/istanbul|', $body);
        $this->assertStringContainsString('ROBOTS=index, follow', $body);
        // her dilin karşılığı aynı yol, kendi dil önekiyle
        foreach (['en', 'tr', 'ar', 'ja', 'de', 'zh'] as $locale) {
            $this->assertStringContainsString("HREFLANG[{$locale}]={$this->base}/{$locale}/activities/city/istanbul\n", $body, $locale);
        }
    }

    public function test_old_query_url_redirects_once_and_keeps_page_and_filters(): void
    {
        $this->get('/en/activities?city=rome')->assertStatus(301)->assertRedirect($this->base . '/en/activities/city/rome');
        $this->get('/en/activities?city=rome&page=2')->assertStatus(301)->assertRedirect($this->base . '/en/activities/city/rome?page=2');
        $this->get('/en/activities?type=pass&city=rome')->assertStatus(301)->assertRedirect($this->base . '/en/activities/city/rome?type=pass');
        // tek adım: hedef doğrudan 200
        $this->get('/en/activities/city/rome?page=2')->assertOk();
    }

    public function test_old_query_url_of_empty_or_unknown_city_goes_to_activities(): void
    {
        // ürünü olmayan şehir: geçici (ürün eklenince kalıcı adres açılır)
        $this->get('/en/activities?city=florence')->assertStatus(302)->assertRedirect($this->base . '/en/activities');
        // olmayan / gizli şehir: kalıcı
        $this->get('/en/activities?city=atlantis')->assertStatus(301)->assertRedirect($this->base . '/en/activities');
        $this->get('/en/activities?city=hidden&page=3')->assertStatus(301)->assertRedirect($this->base . '/en/activities?page=3');
        $this->get('/en/activities?city=')->assertStatus(301)->assertRedirect($this->base . '/en/activities');
    }

    public function test_filtered_clean_url_is_noindex_follow(): void
    {
        $body = $this->get('/en/activities/city/rome?type=pass')->assertOk()->getContent();
        $this->assertStringContainsString('ROBOTS=noindex, follow', $body);

        $robots = function (string $uri) {
            $this->app->instance('request', Request::create($uri));

            return PageSeo::robots('index, follow');
        };
        foreach (['/en/activities/city/rome', '/en/activities/city/rome?page=2', '/en/activities/city/rome?utm_source=pinterest', '/en/activities'] as $uri) {
            $this->assertSame('index, follow', $robots($uri), $uri);
        }
        foreach (['/en/activities/city/rome?type=pass', '/en/activities?type=pass', '/en/activities?city=rome', '/en/activities/city/rome?q=boat&page=2'] as $uri) {
            $this->assertSame('noindex, follow', $robots($uri), $uri);
        }
    }

    public function test_unknown_hidden_and_empty_cities(): void
    {
        // gerçek 404 (hata sayfasının kendisi burada çizilmez: onlarca panel tablosuna dayanıyor)
        $this->withoutExceptionHandling();
        foreach (['atlantis', 'hidden'] as $slug) {
            try {
                $this->get("/en/activities/city/{$slug}");
                $this->fail("{$slug}: 404 bekleniyordu");
            } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->withExceptionHandling();
        // görünür ama ürünü yok: aktiviteler sayfasına (blog şehir listesindeki gibi; geçici, ürün eklenince açılır)
        $this->get('/en/activities/city/florence')->assertStatus(302)->assertRedirect($this->base . '/en/activities');
    }

    public function test_route_does_not_swallow_activity_slugs(): void
    {
        $this->assertSame('activities.show', app('router')->getRoutes()->match(Request::create('/en/activities/city'))->getName());
        $this->assertSame('activities.show', app('router')->getRoutes()->match(Request::create('/en/activities/colosseum-tickets'))->getName());
        $this->assertSame('activities.city', app('router')->getRoutes()->match(Request::create('/en/activities/city/rome'))->getName());
        // büyük harf / alt çizgi kalıba uymaz: ürün sayfası arar (yok: 404)
        $this->assertSame('activities.show', app('router')->getRoutes()->match(Request::create('/en/activities/city/Rome_x'))->getName());
    }

    public function test_internal_city_url_helper_avoids_redirects(): void
    {
        $city = fn (string $slug) => \App\Models\City::where('slug', $slug)->first();
        $this->assertSame($this->base . '/en/activities/city/rome', \App\Http\Controllers\ActivityController::cityUrl($city('rome')));
        $this->assertSame($this->base . '/en/activities', \App\Http\Controllers\ActivityController::cityUrl($city('florence')));
        $this->assertSame($this->base . '/en/activities', \App\Http\Controllers\ActivityController::cityUrl(null));
    }

    public function test_sitemap_lists_only_cities_with_visible_activities(): void
    {
        DB::table('page_banners')->insert(['page_key' => 'activities', 'city_id' => 2, 'image' => 'banners/rome.webp']);

        $xml = $this->get('/sitemaps/en-activities.xml')->assertOk()->getContent();
        $entry = function (string $slug) use ($xml) {
            preg_match('#<url>\s*<loc>' . preg_quote($this->base, '#') . '/en/activities/city/' . $slug . '</loc>.*?</url>#s', $xml, $m);

            return $m[0] ?? null;
        };

        $this->assertStringContainsString('<lastmod>2026-12-10T09:00:00', (string) $entry('istanbul'));
        // resimsiz ürünün (2026-12-24) tarihi sayılmaz
        $this->assertStringContainsString('<lastmod>2026-12-05T09:00:00', (string) $entry('rome'));
        $this->assertStringContainsString('banners/rome', (string) $entry('rome'));
        $this->assertStringNotContainsString('<image:', (string) $entry('istanbul'));
        $this->assertStringContainsString('hreflang="tr" href="' . $this->base . '/tr/activities/city/rome"', (string) $entry('rome'));
        $this->assertNull($entry('florence'));
        $this->assertNull($entry('hidden'));
        $this->assertSame(2, preg_match_all('#<loc>[^<]*/activities/city/[a-z0-9-]+</loc>#', $xml));

        // dizindeki tarih ürünlerin en sonu: şehir listelerinin tarihleri de bunu aşmaz
        $this->assertTrue(\App\Http\Controllers\SitemapController::lastModified('activities')->equalTo(\Illuminate\Support\Carbon::parse('2026-12-10 09:00:00')));
    }
}
