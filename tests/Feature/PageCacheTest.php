<?php

namespace Tests\Feature;

use App\Http\Middleware\PageCache;
use App\Models\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sayfa önbelleği (App\Http\Middleware\PageCache): dil ayrımı, önbelleğe girmeyen istekler (POST, parametreli adres,
 * form hatası), form güvenlik kodu, eski sayfanın hemen verilip arkada yenilenmesi, sürüm / süre ile eskime, ısıtma isteği
 * ve page-cache:warm komutu. Önbellek dosyaları geçici bir klasörde; veritabanı bellekte SQLite.
 */
class PageCacheTest extends TestCase
{
    private string $dir;

    /** Test sayfalarının kaç kez hazırlandığı ve içeriği */
    public static int $renders = 0;

    public static string $body = 'v1';

    public static int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/page-cache-test-' . uniqid();
        config(['cache.stores.file.path' => $this->dir, 'cache.stores.file.lock_path' => $this->dir]);
        Cache::forgetDriver('file');

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Setting::query()->create(['key' => 'page_cache_version', 'value' => '1']);

        self::$renders = 0;
        self::$body = 'v1';
        self::$status = 200;
        PageCache::$background = true;

        // Önbelleğe giren bir route adıyla ('about') iki dilde test sayfası
        foreach (['en', 'tr'] as $locale) {
            Route::middleware('web')->get("/{$locale}/pc-test", function () use ($locale) {
                self::$renders++;
                if (self::$status !== 200) {
                    return response('<html>error</html>', self::$status);
                }

                return response('<html><head>' . (self::$body === 'missing-css' ? '<link rel="stylesheet" href="/build/assets/gone-123.css">' : '') . '</head>'
                    . '<body>' . $locale . ' ' . self::$body . ' <input name="_token" value="' . csrf_token() . '"></body></html>');
            })->name('about');
        }
        Route::middleware('web')->post('/en/pc-test', fn () => response('<html>posted ' . (++self::$renders) . '</html>'))->name('about');
    }

    protected function tearDown(): void
    {
        PageCache::$background = null;
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Panelde içerik değişti (ya da yeni kod geldi): bütün hazır sayfalar eskir */
    private function bumpVersion(): void
    {
        Setting::query()->whereKey('page_cache_version')->update(['value' => (string) random_int(2, PHP_INT_MAX)]);
        \Illuminate\Support\Once::flush(); // Setting::many istek başına bir kez okur
    }

    /** Testteki isteklerin tam adresi (önbellek anahtarı şema + alan adı + yol) */
    private function url(string $path): string
    {
        return rtrim((string) config('app.url'), '/') . $path;
    }

    public function test_miss_then_hit_without_rendering_again(): void
    {
        $this->get('/en/pc-test')->assertOk()->assertHeader('X-Page-Cache', 'miss')->assertSee('en v1');
        $this->get('/en/pc-test')->assertOk()->assertHeader('X-Page-Cache', 'hit')->assertSee('en v1');
        $this->assertSame(1, self::$renders);
    }

    public function test_each_locale_has_its_own_page(): void
    {
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'miss');
        $this->get('/tr/pc-test')->assertHeader('X-Page-Cache', 'miss')->assertSee('tr v1')->assertDontSee('en v1');
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'hit')->assertSee('en v1')->assertDontSee('tr v1');
        $this->get('/tr/pc-test')->assertHeader('X-Page-Cache', 'hit')->assertSee('tr v1');
        $this->assertSame(2, self::$renders);
    }

    public function test_post_query_and_form_error_requests_are_not_cached(): void
    {
        $this->get('/en/pc-test');

        // POST
        $this->post('/en/pc-test')->assertHeaderMissing('X-Page-Cache')->assertSee('posted');
        // sayfayı değiştiren parametre: her seferinde hazırlanır, saklanmaz
        $this->get('/en/pc-test?city=5')->assertHeaderMissing('X-Page-Cache');
        // reklam izi parametresi sayfayı değiştirmez: hazır sayfa
        $this->get('/en/pc-test?utm_source=x')->assertHeader('X-Page-Cache', 'hit');
        // form hatası / flaş mesajı olan ziyaretçi
        $this->withSession(['errors' => new \Illuminate\Support\ViewErrorBag()])->get('/en/pc-test')->assertHeaderMissing('X-Page-Cache');

        $this->assertSame(4, self::$renders); // ilk sayfa + POST + ?city + form hatası
    }

    public function test_each_visitor_gets_own_csrf_token(): void
    {
        $first = $this->get('/en/pc-test');
        $firstToken = session()->token();
        $first->assertSee('value="' . $firstToken . '"', false);

        $this->flushSession();
        $second = $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'hit');
        $this->assertNotSame($firstToken, session()->token());
        $second->assertSee('value="' . session()->token() . '"', false)->assertDontSee($firstToken);
        $this->assertStringNotContainsString('%%PAGE-CACHE-CSRF%%', $second->getContent());
    }

    public function test_stale_page_is_served_at_once_and_refreshed_after_the_response(): void
    {
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'miss');
        $driver = config('session.driver');

        $this->bumpVersion();
        self::$body = 'v2';

        // ziyaretçi beklemez: eski sayfa hemen; cevaptan sonra (terminate) yenisi hazırlanır
        $this->get('/en/pc-test')->assertOk()->assertHeader('X-Page-Cache', 'stale')->assertSee('en v1');
        $this->assertSame(2, self::$renders);
        $this->assertSame($driver, config('session.driver')); // yenileme ziyaretçinin oturum ayarını geri bırakır

        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'hit')->assertSee('en v2');
        // diğer dilin sayfasına dokunulmadı
        $this->assertSame('missing', PageCache::state($this->url('/tr/pc-test')));
        $this->assertSame(2, self::$renders);
    }

    public function test_page_older_than_ttl_is_stale(): void
    {
        $this->get('/en/pc-test');
        self::$body = 'v2';
        $this->travel(29)->minutes();
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'hit')->assertSee('en v1');
        $this->travel(2)->minutes();
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'stale')->assertSee('en v1');
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'hit')->assertSee('en v2');
    }

    public function test_without_background_refresh_the_visitor_gets_a_fresh_render(): void
    {
        PageCache::$background = false; // sunucu cevabı erken kapatamıyor: eski sayfa verilmez (eski davranış)
        $this->get('/en/pc-test');
        $this->bumpVersion();
        self::$body = 'v2';
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'miss')->assertSee('en v2');
    }

    public function test_stale_page_whose_css_was_deleted_is_not_served(): void
    {
        self::$body = 'missing-css';
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'miss');
        $this->bumpVersion();
        self::$body = 'v2';
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'miss')->assertSee('en v2');
    }

    public function test_removed_page_is_dropped_on_refresh_and_server_error_keeps_old_copy(): void
    {
        $this->get('/en/pc-test');
        $this->bumpVersion();

        // sunucu hatası: eski sağlam kopya kalır
        self::$status = 500;
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'stale')->assertSee('en v1');
        $this->assertSame('stale', PageCache::state($this->url('/en/pc-test')));

        // sayfa yayından kalktı: eski kopya silinir, sonraki ziyaretçi 404 görür
        self::$status = 404;
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'stale');
        $this->assertSame('missing', PageCache::state($this->url('/en/pc-test')));
        $this->get('/en/pc-test')->assertNotFound()->assertHeaderMissing('X-Page-Cache');
    }

    public function test_only_one_refresh_at_a_time_others_are_queued(): void
    {
        $this->get('/en/pc-test');
        $this->bumpVersion();
        self::$body = 'v2';

        $lock = Cache::store('file')->lock('page-cache:refresh', 60);
        $this->assertTrue($lock->get()); // başka bir yenileme sürüyor
        $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'stale')->assertSee('en v1');
        $this->assertSame(1, self::$renders);
        $this->assertArrayHasKey('/en/pc-test', Cache::store('file')->get(PageCache::QUEUE));
        $lock->release();
    }

    public function test_warm_request_renders_instead_of_serving_stale(): void
    {
        $this->get('/en/pc-test');
        $this->bumpVersion();
        self::$body = 'v2';

        // yanlış anahtar: sıradan ziyaretçi gibi
        $this->get('/en/pc-test', [PageCache::WARM_HEADER => 'wrong'])->assertHeader('X-Page-Cache', 'stale');
        $this->bumpVersion();
        self::$body = 'v3';
        $this->get('/en/pc-test', [PageCache::WARM_HEADER => PageCache::warmToken()])->assertHeader('X-Page-Cache', 'miss')->assertSee('en v3');
        $this->assertSame('fresh', PageCache::state($this->url('/en/pc-test')));
    }

    /** page-cache:warm'ın okuduğu tablolar (yalnızca gereken sütunlar) ve birer kayıt */
    private function warmTables(): void
    {
        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('code')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id');
            $t->string('slug');
            $t->string('name')->nullable();
            $t->boolean('active')->default(true);
            $t->integer('population')->default(0);
            $t->timestamps();
        });
        Schema::create('city_guide_topics', function (Blueprint $t) {
            $t->id();
            $t->text('name')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('city_guide_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('topic_id');
            $t->boolean('active')->default(true);
            $t->text('title')->nullable();
            $t->text('content')->nullable();
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id');
            $t->timestamps();
        });
        Schema::create('attractions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug');
            $t->string('image_path')->nullable();
            $t->boolean('active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->string('cover_path')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->string('path');
            $t->timestamp('created_at')->nullable();
        });

        \Illuminate\Support\Facades\DB::table('countries')->insert(['id' => 1, 'code' => 'FR', 'active' => true]);
        \Illuminate\Support\Facades\DB::table('cities')->insert(['id' => 1, 'country_id' => 1, 'slug' => 'paris', 'active' => true, 'population' => 2]);
        \Illuminate\Support\Facades\DB::table('city_guide_topics')->insert(['id' => 1, 'name' => '{"en":"Sights"}']);
        \Illuminate\Support\Facades\DB::table('city_guide_sections')->insert(['city_id' => 1, 'topic_id' => 1, 'active' => true, 'title' => '{"en":"Sights"}', 'content' => '{"en":"<p>Text</p>"}']);
        \Illuminate\Support\Facades\DB::table('attractions')->insert(['city_id' => 1, 'slug' => 'eiffel-tower', 'image_path' => 'a.webp', 'active' => true]);
        \Illuminate\Support\Facades\DB::table('blogs')->insert(['slug' => 'paris-in-winter', 'cover_path' => 'b.webp', 'active' => true, 'published_at' => now()->subDay()]);
        \Illuminate\Support\Facades\DB::table('visits')->insert([
            ['path' => '/de/activities/louvre-tickets', 'created_at' => now()],
            ['path' => '/de/activities/louvre-tickets', 'created_at' => now()],
            ['path' => '/en/search?q=x', 'created_at' => now()], // önbelleğe girmeyen adres: istenmez
        ]);
    }

    public function test_warm_command_requests_only_pages_that_are_not_fresh_one_by_one(): void
    {
        $this->warmTables();
        config(['app.url' => 'https://example.test']);
        Http::fake(fn () => Http::response('<html></html>', 200, ['X-Page-Cache' => 'miss']));

        // /en ve /en/cities/paris taze: istenmez; /tr ve /tr/cities/paris eski, diğerleri hiç yok
        $store = Cache::store('file');
        $entry = fn (string $version) => ['version' => $version, 'at' => now()->getTimestamp(), 'html' => gzencode('x')];
        $store->put(PageCache::keyFor('https://example.test/en'), $entry(PageCache::version()), 600);
        $store->put(PageCache::keyFor('https://example.test/en/cities/paris'), $entry(PageCache::version()), 600);
        $store->put(PageCache::keyFor('https://example.test/tr'), $entry('old'), 600);
        $store->put(PageCache::keyFor('https://example.test/tr/cities/paris'), $entry('old'), 600);
        PageCache::enqueue('/en/blog/some-post');

        $this->artisan('page-cache:warm', ['--pause' => 0])->assertSuccessful();

        $pages = collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_PATH))
            ->reject(fn ($path) => str_contains($path, 'sitemap'))->values()->all();
        $this->assertSame('/en/blog/some-post', $pages[0]); // önce sıradakiler
        $this->assertSame('/tr', $pages[1]); // sonra ana sayfalar, en/tr önce
        $this->assertNotContains('/en', $pages);
        $this->assertNotContains('/en/cities/paris', $pages);
        $this->assertContains('/ja', $pages);
        // önce hiç hazır olmayanlar, sonra eskimişler
        $rest = array_slice($pages, 12);
        $this->assertSame(['/en/attractions/eiffel-tower', '/en/blog/paris-in-winter', '/de/activities/louvre-tickets', '/tr/cities/paris'], $rest);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sitemap') || $request->header(PageCache::WARM_HEADER) === [PageCache::warmToken()]);
        $this->assertSame([], $store->get(PageCache::QUEUE, []));
    }

    public function test_warm_command_stops_when_the_server_keeps_failing(): void
    {
        $this->warmTables();
        config(['app.url' => 'https://example.test']);
        Http::fake(fn () => Http::response('error', 503));
        foreach (['/en/blog/a', '/en/blog/b', '/en/blog/c', '/en/blog/d'] as $path) {
            PageCache::enqueue($path);
        }

        $this->artisan('page-cache:warm', ['--pause' => 0])->assertSuccessful();

        $this->assertCount(3, Http::recorded()); // üç hatadan sonra durur, site haritalarına da geçmez
        // sırada denenmemiş kalan sayfa kaybolmaz: bir sonraki çalışmaya kalır
        $this->assertSame(['/en/blog/a'], array_keys(Cache::store('file')->get(PageCache::QUEUE, [])));
    }

    public function test_busy_server_serves_stale_page_and_queues_refresh_for_the_warmer(): void
    {
        $this->get('/en/pc-test');
        $this->bumpVersion();
        self::$body = 'v2';

        config(['app.load_limit' => 6]);
        \App\Support\ServerLoad::$fake = 9.0;
        try {
            $this->get('/en/pc-test')->assertHeader('X-Page-Cache', 'stale')->assertSee('en v1');
            $this->assertSame(1, self::$renders); // arkada yenilenmedi
            $this->assertArrayHasKey('/en/pc-test', Cache::store('file')->get(PageCache::QUEUE));
        } finally {
            \App\Support\ServerLoad::$fake = null;
        }
    }

    public function test_warm_command_stops_at_page_limit_and_keeps_the_rest_queued(): void
    {
        $this->warmTables();
        config(['app.url' => 'https://example.test']);
        Http::fake(fn () => Http::response('<html></html>', 200, ['X-Page-Cache' => 'miss']));
        foreach (['/en/blog/a', '/en/blog/b', '/en/blog/c'] as $path) {
            PageCache::enqueue($path);
        }

        $this->artisan('page-cache:warm', ['--pause' => 0, '--limit' => 2])->assertSuccessful();

        $pages = collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_PATH))
            ->reject(fn ($path) => str_contains($path, 'sitemap'))->values()->all();
        $this->assertCount(2, $pages);
        $this->assertSame(['/en/blog/a'], array_keys(Cache::store('file')->get(PageCache::QUEUE, [])));
    }

    public function test_scheduled_warming_is_lighter_and_skipped_when_server_is_busy(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'page-cache:warm'));
        $this->assertSame('5,35 * * * *', $event->expression);
        $this->assertStringContainsString('--max-time=60 --limit=40', (string) $event->command);

        config(['app.load_limit' => 6]);
        try {
            \App\Support\ServerLoad::$fake = 1.0;
            $this->assertTrue($event->filtersPass($this->app));
            \App\Support\ServerLoad::$fake = 9.0;
            $this->assertFalse($event->filtersPass($this->app));
            config(['app.load_limit' => 0]); // koruma kapalı
            $this->assertTrue($event->filtersPass($this->app));
        } finally {
            \App\Support\ServerLoad::$fake = null;
        }
    }

    public function test_default_load_limit_fits_shared_server(): void
    {
        // Paylaşımlı sunucunun genel yükü bizden bağımsız hep 17–35 civarı: varsayılan sınır bunun üstünde olmalı
        $old = [$_ENV['SERVER_LOAD_LIMIT'] ?? null, $_SERVER['SERVER_LOAD_LIMIT'] ?? null, getenv('SERVER_LOAD_LIMIT')];
        unset($_ENV['SERVER_LOAD_LIMIT'], $_SERVER['SERVER_LOAD_LIMIT']);
        putenv('SERVER_LOAD_LIMIT');
        try {
            $config = require config_path('app.php');
            $this->assertSame(45.0, $config['load_limit']);
        } finally {
            if ($old[0] !== null) { $_ENV['SERVER_LOAD_LIMIT'] = $old[0]; }
            if ($old[1] !== null) { $_SERVER['SERVER_LOAD_LIMIT'] = $old[1]; }
            if ($old[2] !== false) { putenv('SERVER_LOAD_LIMIT=' . $old[2]); }
        }
    }

    /** Tarayıcıyla gelen ziyaretçi (testin varsayılan kimliği robot sayılabilir) */
    private const BROWSER = ['User-Agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36'];

    public function test_page_that_could_not_be_refreshed_is_queued_and_bots_wait_in_their_own_queue(): void
    {
        $store = Cache::store('file');
        $this->get('/en/pc-test');
        $this->get('/tr/pc-test');
        $this->bumpVersion();

        $lock = $store->lock('page-cache:refresh', 60);
        $this->assertTrue($lock->get());
        $this->get('/en/pc-test', self::BROWSER)->assertHeader('X-Page-Cache', 'stale')->assertHeader('X-Page-Cache-Refresh', 'queued-lock');
        $this->get('/tr/pc-test', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'])
            ->assertHeader('X-Page-Cache-Refresh', 'queued-lock');
        $lock->release();

        $this->assertSame(['/en/pc-test'], array_keys($store->get(PageCache::QUEUE)));
        $this->assertSame(['/tr/pc-test'], array_keys($store->get(PageCache::BOT_QUEUE)));

        $this->get('/en/pc-test', self::BROWSER)->assertHeader('X-Page-Cache-Refresh', 'now');
        $this->get('/en/pc-test', self::BROWSER)->assertHeader('X-Page-Cache', 'hit')->assertHeaderMissing('X-Page-Cache-Refresh');
    }

    public function test_queue_run_renders_only_latest_visited_pages_and_keeps_order_of_the_rest(): void
    {
        config(['app.url' => 'https://example.test', 'app.load_limit' => 6]);
        Http::fake(fn () => Http::response('<html></html>', 200, ['X-Page-Cache' => 'miss']));
        $store = Cache::store('file');
        PageCache::requeue(['/en/blog/a' => 100, '/en/blog/d' => 400, '/en/blog/b' => 200, '/en/blog/c' => 300]);
        PageCache::enqueue('/en/blog/bot', bot: true);
        $requested = fn () => collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_PATH))->all();
        $run = fn () => $this->artisan('page-cache:warm', ['--queue' => true, '--pause' => 0, '--limit' => 2])->assertSuccessful();

        try {
            \App\Support\ServerLoad::$fake = 9.0; // yoğunken hiçbir şey hazırlanmaz, sıra kaybolmaz
            $run();
            $this->assertSame([], $requested());
            $this->assertCount(4, $store->get(PageCache::QUEUE));

            \App\Support\ServerLoad::$fake = 1.0;
            $run();
            $this->assertSame(['/en/blog/d', '/en/blog/c'], $requested()); // ana sayfalar, robotunki, site haritası yok
            $this->assertSame(['/en/blog/a' => 100, '/en/blog/b' => 200], $store->get(PageCache::QUEUE));

            PageCache::enqueue('/en/blog/new'); // sonradan açılan, bekleyenlerin önünde
            $run();
            $this->assertSame(['/en/blog/new', '/en/blog/b'], array_slice($requested(), 2));
            $run();
            $this->assertFalse(PageCache::hasQueue());
            $this->assertSame(['/en/blog/bot'], array_keys($store->get(PageCache::BOT_QUEUE)));
        } finally {
            \App\Support\ServerLoad::$fake = null;
        }
    }

    public function test_queue_run_is_scheduled_only_when_pages_wait_and_server_is_calm(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'page-cache:warm --queue'));
        $this->assertStringContainsString('--max-time=25 --limit=6', (string) $event->command);
        config(['app.load_limit' => 6]);
        try {
            \App\Support\ServerLoad::$fake = 1.0;
            $this->assertFalse($event->filtersPass($this->app)); // bekleyen yok
            PageCache::enqueue('/en/blog/a');
            $this->assertTrue($event->filtersPass($this->app));
            \App\Support\ServerLoad::$fake = 9.0;
            $this->assertFalse($event->filtersPass($this->app));
        } finally {
            \App\Support\ServerLoad::$fake = null;
        }
    }

    public function test_warm_command_includes_visited_hotel_pages(): void
    {
        $this->warmTables();
        config(['app.url' => 'https://example.test']);
        \Illuminate\Support\Facades\DB::table('visits')->insert(['path' => '/tr/hotels/city/paris', 'created_at' => now()]);
        Http::fake(fn () => Http::response('<html></html>', 200, ['X-Page-Cache' => 'miss']));

        $this->artisan('page-cache:warm', ['--pause' => 0])->assertSuccessful();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/tr/hotels/city/paris'));
    }
}
