<?php

namespace Tests\Feature;

use App\Http\Controllers\SitemapController;
use App\Models\Attraction;
use App\Models\City;
use App\Models\PageBanner;
use App\Support\CityDirectory;
use App\Support\SeoTitle;
use App\Support\SeoYear;
use App\Support\SitemapFiles;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/**
 * Tarama raporu (2026-12-25) düzeltmeleri: şehirler sayfası (/cities artık yönlenmiyor), 60 karaktere sığan başlıklar,
 * hazır dosyadan site haritaları, sayfaya özel paylaşım resmi, hafif hava durumu sayfası.
 * Veritabanı: bellekte SQLite, yalnızca gereken tablolar; layout'un veritabanı isteyen üst/alt parçaları boş taslak.
 */
class CrawlFixTest extends TestCase
{
    /** @var array<string, int> */
    private array $id = [];

    private string $stubs;

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=en');
        parent::setUp();
        Cache::store('file')->flush();
        $this->travelTo('2026-12-25 11:00:00');
        Http::fake(['*' => Http::response('', 500)]);
        SitemapFiles::$dir = sys_get_temp_dir() . '/crawlfix-sitemaps-' . getmypid();
        $this->schema();
        $this->seedData();

        $this->stubs = sys_get_temp_dir() . '/crawlfix-stubs-' . getmypid();
        File::ensureDirectoryExists($this->stubs . '/partials');
        foreach (['announcement-bar', 'rates-bar', 'header', 'side-dock', 'xmas', 'partners-strip', 'footer', 'cookie-consent'] as $partial) {
            File::put("{$this->stubs}/partials/{$partial}.blade.php", '');
        }
        File::ensureDirectoryExists($this->stubs . '/components');
        File::put("{$this->stubs}/components/page-sections.blade.php", '');
        File::put("{$this->stubs}/components/activity-strip.blade.php", '');
        View::getFinder()->prependLocation($this->stubs);
        foreach (['partials.announcement-bar', 'partials.rates-bar'] as $partial) {
            $this->app['events']->forget("composing: {$partial}");
        }
        $this->app->forgetInstance(\Mcamara\LaravelLocalization\LaravelLocalization::class);
        \Mcamara\LaravelLocalization\Facades\LaravelLocalization::clearResolvedInstance('laravellocalization');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stubs);
        File::deleteDirectory(SitemapFiles::dir());
        SitemapFiles::$enabled = null;
        SitemapFiles::$dir = null;
        putenv('ROUTING_LOCALE');
        parent::tearDown();
    }

    private function schema(): void
    {
        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id');
            $t->string('name');
            $t->string('slug');
            $t->unsignedBigInteger('population')->default(0);
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('attractions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug');
            $t->text('name');
            $t->text('summary')->nullable();
            $t->text('content')->nullable();
            $t->text('meta_title')->nullable();
            $t->string('image_path')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('partner_id')->nullable();
            $t->text('name');
            $t->string('slug');
            $t->text('slugs')->nullable();
            $t->string('type')->default('product');
            $t->string('setting')->nullable();
            $t->text('description')->nullable();
            $t->boolean('audio_guide')->default(false);
            $t->boolean('is_popular')->default(false);
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id');
            $t->string('path');
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->nullable();
            $t->string('kind')->default('guide');
            $t->text('title');
            $t->string('slug');
            $t->text('slugs')->nullable();
            $t->text('content')->nullable();
            $t->string('cover_path')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('activity_attraction', function (Blueprint $t) {
            $t->foreignId('activity_id');
            $t->foreignId('attraction_id');
        });
        Schema::create('activity_blog', function (Blueprint $t) {
            $t->foreignId('activity_id');
            $t->foreignId('blog_id');
            $t->unsignedInteger('sort_order')->default(0);
        });
        Schema::create('city_guides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->text('intro')->nullable();
            $t->timestamps();
        });
        Schema::create('blog_city', function (Blueprint $t) {
            $t->foreignId('blog_id');
            $t->foreignId('city_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('city_guide_topics', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('name');
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('city_guide_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('topic_id');
            $t->text('title')->nullable();
            $t->text('content')->nullable();
            $t->string('image_path')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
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
        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->json('meta_title')->nullable();
            $t->json('meta_description')->nullable();
            $t->timestamps();
        });
        Schema::create('section_texts', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            foreach (['eyebrow', 'title', 'title_highlight', 'description', 'button'] as $field) {
                $t->json($field)->nullable();
            }
            $t->timestamps();
        });
    }

    private function seedData(): void
    {
        $it = DB::table('countries')->insertGetId(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy']);
        $jp = DB::table('countries')->insertGetId(['code' => 'JP', 'name' => 'Japan', 'slug' => 'japan']);
        $th = DB::table('countries')->insertGetId(['code' => 'TH', 'name' => 'Thailand', 'slug' => 'thailand']);
        $xx = DB::table('countries')->insertGetId(['code' => 'XX', 'name' => 'Hidden', 'slug' => 'hidden', 'active' => false]);
        $city = fn (string $slug, string $name, int $country, int $population, ?array $geo = null) => $this->id[$slug] = DB::table('cities')->insertGetId([
            'country_id' => $country, 'name' => $name, 'slug' => $slug, 'population' => $population,
            'latitude' => $geo[0] ?? null, 'longitude' => $geo[1] ?? null, 'updated_at' => '2026-12-01 10:00:00',
        ]);
        $city('rome', 'Rome', $it, 3000, [41.89193, 12.51133]);
        $city('milan', 'Milan', $it, 2000);
        $city('kyoto', 'Kyoto', $jp, 1500);
        $city('bangkok', 'Bangkok', $th, 9000);
        $city('empty', 'Empty Town', $it, 10);   // içi boş: listede yok
        $city('ghost', 'Ghost', $xx, 99999);     // ülkesi kapalı

        // CityController::guideCityIds işlem içinde sürüme göre saklar: başka testin listesi karışmasın
        DB::table('settings')->insert(['key' => 'page_cache_version', 'value' => 'crawlfix-' . uniqid()]);
        $topic = DB::table('city_guide_topics')->insertGetId(['key' => 'overview', 'name' => json_encode(['en' => 'Overview'])]);
        DB::table('city_guide_sections')->insert(['city_id' => $this->id['kyoto'], 'topic_id' => $topic, 'title' => json_encode(['en' => 'Kyoto']), 'content' => json_encode(['en' => '<p>Temples.</p>'])]);
        DB::table('city_guide_sections')->insert(['city_id' => $this->id['ghost'], 'topic_id' => $topic, 'title' => json_encode(['en' => 'Ghost']), 'content' => json_encode(['en' => '<p>Boo.</p>'])]);

        foreach (['Colosseum', 'Roman Forum'] as $name) {
            DB::table('attractions')->insert(['city_id' => $this->id['rome'], 'slug' => \Illuminate\Support\Str::slug($name), 'name' => json_encode(['en' => $name]), 'image_path' => 'p.webp']);
        }
        DB::table('attractions')->insert(['city_id' => $this->id['bangkok'], 'slug' => 'grand-palace', 'name' => json_encode(['en' => 'Grand Palace']), 'image_path' => 'p.webp']);
        foreach ([['rome', 'colosseum-ticket'], ['rome', 'rome-pass'], ['rome', 'vatican-tour'], ['milan', 'duomo-tour']] as [$c, $slug]) {
            $a = DB::table('activities')->insertGetId(['city_id' => $this->id[$c], 'name' => json_encode(['en' => $slug]), 'slug' => $slug]);
            DB::table('activity_images')->insert(['activity_id' => $a, 'path' => 'a.webp']);
        }
        $b = DB::table('blogs')->insertGetId(['city_id' => $this->id['rome'], 'title' => json_encode(['en' => 'Rome food']), 'slug' => 'rome-food', 'cover_path' => 'c.webp', 'published_at' => now()->subDay()]);
        DB::table('blog_city')->insert(['blog_id' => $b, 'city_id' => $this->id['rome']]);
    }

    // --- 1. Şehirler sayfası ------------------------------------------------------------------------------------

    public function test_cities_index_is_a_real_page_listing_every_city_with_content(): void
    {
        $response = $this->get('/en/cities');
        $response->assertOk();
        $html = $response->getContent();

        foreach (['rome', 'milan', 'kyoto', 'bangkok'] as $slug) {
            $this->assertStringContainsString('href="' . route('cities.show', ['slug' => $slug]) . '"', $html, $slug);
        }
        $this->assertStringNotContainsString('/cities/ghost', $html);   // ülkesi kapalı
        $this->assertStringNotContainsString('/cities/empty', $html);   // içi boş şehir
        // şehrin yapılacaklar ve yazı listesi: yalnızca varsa
        $this->assertStringContainsString('href="' . route('activities.city', ['city' => 'rome']) . '"', $html);
        $this->assertStringContainsString('href="' . route('blog.city', ['city' => 'rome']) . '"', $html);
        $this->assertStringNotContainsString(route('activities.city', ['city' => 'kyoto']), $html);
        $this->assertStringNotContainsString(route('blog.city', ['city' => 'milan']), $html);
        // sayılar
        $this->assertStringContainsString('2 places · 3 things to do · 1 guide', $html);
        // kıta başlıkları (Tayland: Asya)
        $this->assertMatchesRegularExpression('~<h2[^>]*>Europe</h2>~', $html);
        $this->assertMatchesRegularExpression('~<h2[^>]*>Asia</h2>~', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        // başlık, açıklama, yapısal veri
        preg_match('~<title>(.*?)</title>~', $html, $m);
        $this->assertSame('City Travel Guides: All 4 Cities | TripSpoiler', html_entity_decode($m[1]));
        $this->assertStringContainsString('"@type":"CollectionPage"', $html);
        $this->assertStringContainsString('"@type":"ItemList","numberOfItems":4', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
    }

    public function test_cities_index_renders_in_every_tested_locale(): void
    {
        foreach (['tr', 'ar', 'ja', 'de'] as $locale) {
            app()->setLocale($locale);
            $html = view('cities.index', CityDirectory::build())->render();
            $this->assertStringContainsString(__('cities-index.title'), $html, $locale);
            $this->assertStringNotContainsString('cities-index.', $html, $locale); // çevirisi eksik anahtar yok
            $this->assertStringContainsString('/cities/rome', $html, $locale);
        }
    }

    public function test_cities_index_is_in_sitemap_page_cache_and_link_graph(): void
    {
        $this->assertStringContainsString('<loc>' . url('/en/cities') . '</loc>', $this->get('/sitemaps/en-pages.xml')->assertOk()->getContent());
        $routes = (new \ReflectionClassConstant(\App\Http\Middleware\PageCache::class, 'ROUTES'))->getValue();
        $this->assertContains('cities.index', $routes);

        $this->assertSame(0, Artisan::call('seo:link-graph', ['--show' => 0, '--csv' => 'link-graph-crawlfix.csv']));
        $file = storage_path('app/link-graph-crawlfix.csv');
        $rows = array_map('str_getcsv', array_slice(file($file, FILE_IGNORE_NEW_LINES), 1));
        @unlink($file);
        $byPath = [];
        foreach ($rows as [$type, $id, $url, $sitemap, $in, $depth]) {
            $byPath[parse_url($url, PHP_URL_PATH)] = compact('sitemap', 'in', 'depth');
        }
        $this->assertSame('1', (string) $byPath['/en/cities']['depth']);
        foreach (['/en/cities/rome', '/en/cities/milan', '/en/cities/kyoto', '/en/cities/bangkok'] as $path) {
            $this->assertLessThanOrEqual(2, (int) $byPath[$path]['depth'], $path);
        }
    }

    // --- 2. Başlıklar -------------------------------------------------------------------------------------------

    public function test_titles_fit_60_chars_without_cutting_words(): void
    {
        // kısa: marka eki kalır; uzun: önce marka eki gider
        $this->assertSame('Rome guide | TripSpoiler', SeoTitle::finalize('Rome guide | TripSpoiler'));
        $long = 'Ho Chi Minh City travel guide: top sights, food and local tips | TripSpoiler';
        $this->assertSame('Ho Chi Minh City travel guide: top sights, food and local tips', SeoTitle::finalize($long));
        // pick: sığan ilk aday
        $this->assertSame('Ho Chi Minh City travel guide: top sights & tips | TripSpoiler',
            SeoTitle::pick($long, 'Ho Chi Minh City travel guide: top sights & tips | TripSpoiler', 'Ho Chi Minh City travel guide'));
        // hiçbiri sığmazsa kelime sınırında, sonda bağlaç kalmadan
        $cut = SeoTitle::pick('Llanfairpwllgwyngyll and Gogerychwyrndrobwll Church of Saint Mary Visitor Guide 2026');
        $this->assertLessThanOrEqual(60, mb_strlen($cut));
        $this->assertDoesNotMatchRegularExpression('/\s(and|of|the)$/', $cut);
        $this->assertTrue(str_starts_with('Llanfairpwllgwyngyll and Gogerychwyrndrobwll Church of Saint Mary Visitor Guide 2026', $cut));
        // insan yazdığı başlık: alt başlık atılır (kalan yeterince uzunsa), yoksa olduğu gibi
        $this->assertSame('Meteora Monasteries Day Trip from Athens with Local Guide',
            SeoTitle::shorten('Meteora Monasteries Day Trip from Athens with Local Guide, Hermit Caves & Kalambaka', min: 40, words: false));
        $blog = '2 Günde İstanbul: İlk Defa Gidecekler İçin Gerçekçi Bir Seyahat Programı';
        $this->assertSame($blog, SeoTitle::shorten($blog, min: 40, words: false));
    }

    public function test_year_is_added_only_when_the_title_still_fits(): void
    {
        $this->assertSame('Colosseum Tickets 2026 | TripSpoiler', SeoYear::add('Colosseum Tickets | TripSpoiler'));
        // panel başlığı 56 karakter: yılla 61 olurdu → yıl eklenmez, başlığa dokunulmaz
        $panel = "Salzburg Cathedral: Mozart's Baptism, Organs, Hours and Tips";
        $this->assertSame($panel, SeoYear::add($panel));
        $this->assertSame('Krakow City Pass Explorer | Schindler, Wieliczka & Zakopane', SeoYear::add('Krakow City Pass Explorer | Schindler, Wieliczka & Zakopane'));
    }

    public function test_attraction_template_title_falls_back_to_short_form_and_keeps_panel_title(): void
    {
        app()->setLocale('en');
        $place = Attraction::forceCreate(['city_id' => $this->id['rome'], 'slug' => 'x', 'name' => ['en' => 'Grand Palace and Emerald Buddha Temple'], 'image_path' => 'p.webp']);
        $this->assertSame('Grand Palace and Emerald Buddha Temple Visitor Guide 2026', SeoTitle::finalize($place->seoTitle()));

        $place->meta_title = ['en' => 'Grand Palace Bangkok and Emerald Buddha: Tickets, Dress Code and Tips'];
        $this->assertSame('Grand Palace Bangkok and Emerald Buddha: Tickets, Dress Code and Tips', $place->seoTitle()); // panel metni aynen

        $short = Attraction::forceCreate(['city_id' => $this->id['rome'], 'slug' => 'y', 'name' => ['en' => 'Pantheon'], 'image_path' => 'p.webp']);
        $this->assertSame('Pantheon Visitor Guide & Things to Do 2026 | TripSpoiler', $short->seoTitle());
    }

    public function test_city_and_template_titles_fit_in_every_locale(): void
    {
        foreach (array_keys(\Mcamara\LaravelLocalization\Facades\LaravelLocalization::getSupportedLocales()) as $locale) {
            app()->setLocale($locale);
            foreach (['Ho Chi Minh City', 'Washington, D.C.', 'San Francisco'] as $name) {
                $t = SeoTitle::pick(__('cities-page.meta_title', ['city' => $name]), __('cities-page.meta_title_short', ['city' => $name]), __('cities-page.default_title', ['city' => $name]));
                $this->assertLessThanOrEqual(60, SeoTitle::length(SeoTitle::finalize($t)), "{$locale}: {$t}");
            }
            foreach (['Central African Republic', 'Svalbard & Jan Mayen'] as $country) {
                $t = SeoTitle::pick(__('holidays.meta_title', ['country' => $country, 'year' => 2026]) . ' | TripSpoiler', __('holidays.meta_title_short', ['country' => $country, 'year' => 2026]) . ' | TripSpoiler');
                $this->assertLessThanOrEqual(60, SeoTitle::length(SeoTitle::finalize($t)), "{$locale}: {$t}");
            }
            $p = ['from' => 'Funchal', 'to' => 'Rio de Janeiro'];
            $t = SeoTitle::pick(__('distance.meta_title', $p) . ' | TripSpoiler', __('distance.meta_title_short', $p) . ' | TripSpoiler', 'Funchal – Rio de Janeiro');
            $this->assertLessThanOrEqual(60, SeoTitle::length(SeoTitle::finalize($t)), "{$locale}: {$t}");
            foreach (['distance.index_meta_title' => [], 'holidays.index_meta_title' => ['year' => 2026], 'cities-index.meta_title' => ['count' => 139]] as $key => $params) {
                $this->assertLessThanOrEqual(60, SeoTitle::length(SeoTitle::finalize(__($key, $params) . (str_contains(__($key, $params), 'TripSpoiler') ? '' : ' | TripSpoiler'))), "{$locale}: {$key}");
            }
        }
    }

    // --- 3. Site haritaları -------------------------------------------------------------------------------------

    public function test_sitemaps_are_served_from_files_with_identical_content(): void
    {
        File::deleteDirectory(SitemapFiles::dir());
        $direct = app(SitemapController::class)->render('en', 'cities');
        $index = app(SitemapController::class)->renderIndex();

        SitemapFiles::$enabled = true;
        $first = $this->get('/sitemaps/en-cities.xml')->assertOk()->getContent();
        $this->assertSame($direct, $first);
        $this->assertFileExists(SitemapFiles::path('en-cities'));

        // dosyadan: veritabanı değişse de (yenilenene kadar) aynı dosya, hazırlanmaz
        DB::table('cities')->where('slug', 'rome')->update(['active' => false]);
        $this->assertSame($first, $this->get('/sitemaps/en-cities.xml')->assertOk()->getContent());
        $this->assertSame($index, $this->get('/sitemap.xml')->assertOk()->getContent());
        File::deleteDirectory(SitemapFiles::dir());
    }

    public function test_sitemap_build_command_writes_every_index_locale_file(): void
    {
        File::deleteDirectory(SitemapFiles::dir());
        $this->assertSame(0, Artisan::call('sitemap:build', ['--pause' => 0]));
        foreach (['index', 'en-pages', 'en-cities', 'tr-blog', 'tr-activities', 'en-distance'] as $name) {
            $this->assertFileExists(SitemapFiles::path($name), $name);
        }
        $this->assertFileDoesNotExist(SitemapFiles::path('de-blog')); // dizinde olmayan dil: istenince
        $this->assertSame(app(SitemapController::class)->render('en', 'cities'), file_get_contents(SitemapFiles::path('en-cities')));

        // --missing yalnızca eksikleri yazar
        File::delete(SitemapFiles::path('tr-blog'));
        touch(SitemapFiles::path('en-cities'), time() - 7200);
        Artisan::call('sitemap:build', ['--missing' => true, '--pause' => 0]);
        $this->assertFileExists(SitemapFiles::path('tr-blog'));
        $this->assertLessThan(time() - 3600, filemtime(SitemapFiles::path('en-cities')));
        File::deleteDirectory(SitemapFiles::dir());
    }

    public function test_stale_sitemap_file_is_served_and_refreshed_after_the_response(): void
    {
        File::deleteDirectory(SitemapFiles::dir());
        SitemapFiles::$enabled = true;
        SitemapFiles::write('en-cities', '<old/>');
        touch(SitemapFiles::path('en-cities'), time() - 2 * SitemapFiles::FRESH);
        $refresh = new \ReflectionProperty(\App\Http\Middleware\PageCache::class, 'background');
        $refresh->setValue(null, true);
        try {
            $this->assertSame('<old/>', $this->get('/sitemaps/en-cities.xml')->assertOk()->getContent());
            $this->app->terminate(); // cevap gittikten sonra
            $this->assertSame(app(SitemapController::class)->render('en', 'cities'), file_get_contents(SitemapFiles::path('en-cities')));
        } finally {
            $refresh->setValue(null, null);
            File::deleteDirectory(SitemapFiles::dir());
        }
    }

    // --- 4. Paylaşım resmi --------------------------------------------------------------------------------------

    public function test_city_share_image_uses_only_the_citys_own_banner(): void
    {
        DB::table('page_banners')->insert(['page_key' => 'cities', 'city_id' => null, 'image' => 'hero/general.webp']);
        $this->assertNull(PageBanner::cityImage([$this->id['rome'], $this->id['milan']])); // genel resim sayılmaz

        DB::table('page_banners')->insert(['page_key' => 'cities', 'city_id' => $this->id['milan'], 'image' => 'hero/milan.webp']);
        DB::table('page_banners')->insert(['page_key' => 'activities', 'city_id' => $this->id['rome'], 'image' => 'hero/rome-act.webp']);
        $this->assertStringEndsWith('hero/milan-md.webp', PageBanner::cityImage([$this->id['rome'], $this->id['milan']]));

        DB::table('page_banners')->insert(['page_key' => 'cities', 'city_id' => $this->id['rome'], 'image' => 'hero/rome.webp']);
        $this->assertStringEndsWith('hero/rome-md.webp', PageBanner::cityImage([$this->id['rome'], $this->id['milan']]));
        $this->assertNull(PageBanner::cityImage([]));
    }

    public function test_weather_page_share_image_is_the_city_banner(): void
    {
        $this->fakeRomeForecast();
        DB::table('page_banners')->insert(['page_key' => 'cities', 'city_id' => $this->id['rome'], 'image' => 'hero/rome.webp']);
        $html = $this->get('/en/weather?city=rome')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('~<meta property="og:image" content="[^"]*hero/rome-md\.webp"~', $html);
    }

    // --- 5. Hava durumu sayfası ---------------------------------------------------------------------------------

    private function fakeRomeForecast(): void
    {
        $forecast = json_decode(file_get_contents(base_path('tests/fixtures/weather-rome.json')), true);
        Cache::forever('weather5:' . $this->id['rome'], [...$forecast, 'fetched' => time()]);
    }

    public function test_weather_page_renders_today_in_html_and_other_days_from_compact_data(): void
    {
        $this->fakeRomeForecast();
        $html = $this->get('/en/weather?city=rome')->assertOk()->getContent();

        // SEO metinleri sunucuda: başlık, H1, bölüm başlıkları
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Rome', $html);
        $this->assertStringContainsString(e(__('weather.today_title')), $html);
        $this->assertStringContainsString(e(__('weather.best_title')), $html);

        // bugün HTML; diğer günler gizli HTML olarak YOK, kısa listeden çizilir
        $this->assertStringContainsString('x-show="sel === 0"', $html);
        $this->assertStringNotContainsString('x-show="sel === 1"', $html);
        preg_match('~<script type="application/json" id="weather-days">(.*?)</script>~s', $html, $m);
        $data = json_decode($m[1], true);
        $this->assertCount(6, $data['days']);
        $this->assertNotEmpty($data['days'][0]['h']);
        $this->assertCount(5, $data['days'][0]['h'][0]);
        $this->assertArrayHasKey('tip_mild', $data['look']['tips']);

        // ikonlar sprite'tan: çizim bir kez
        $this->assertSame(1, substr_count($html, 'id="wi-partly"'));
        $this->assertGreaterThan(10, substr_count($html, '<use href="#wi-'));
    }

    public function test_weather_icon_sprite_and_inline_draw_the_same_paths(): void
    {
        $inline = \Illuminate\Support\Facades\Blade::render('<x-weather-icon condition="partly" :night="true" class="size-9" />');
        $sprite = \Illuminate\Support\Facades\Blade::render('<x-weather-icon sprite condition="partly" :night="true" class="size-9" />');
        $defs = \Illuminate\Support\Facades\Blade::render('<x-weather-icon-sprite />');

        $this->assertStringContainsString(\App\Support\Weather::iconPaths('partly', true), $inline);
        $this->assertStringContainsString('<use href="#wi-partly-n"/>', $sprite);
        $this->assertStringContainsString('<symbol id="wi-partly-n" viewBox="0 0 24 24">' . \App\Support\Weather::iconPaths('partly', true) . '</symbol>', $defs);
        $this->assertSame('wi-rain', \App\Support\Weather::iconId('rain', true));   // yağmurun gecesi aynı
        $this->assertSame('wi-partly', \App\Support\Weather::iconId('unknown'));
    }
}
