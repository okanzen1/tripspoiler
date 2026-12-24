<?php

namespace Tests\Feature;

use App\Http\Middleware\RecordEmbedUse;
use App\Support\EmbedUsage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Gömülü araçların kullanıldığı sayfalar (App\Support\EmbedUsage): tampon dosyaya satır, embeds:aggregate ile günlük toplam.
 * Tablolar panelde oluşur (embed_usage_daily, embed_sites); testte aynısı kurulur.
 */
class EmbedUsageTest extends TestCase
{
    private string $storage;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir() . '/embed-usage-test-' . uniqid();
        File::ensureDirectoryExists($this->storage . '/app');
        $this->app->useStoragePath($this->storage);

        // Yeni araç türleri de sayılsın: route adı embed.* olan her sayfa (gerçek araçların veritabanı kurulumu EmbedTest'te)
        Route::middleware(RecordEmbedUse::class)->prefix('embed')->name('embed.')->group(function () {
            Route::get('/fake/{slug}/{year?}', fn () => 'ok')->name('fake');
            Route::get('/gone/{slug}', fn () => response('missing', 404))->name('gone');
        });
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function createTables(): void
    {
        Schema::create('embed_usage_daily', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->char('hash', 40);
            $t->string('host', 190);
            $t->string('path', 255);
            $t->string('widget', 40);
            $t->string('widget_key', 120)->default('');
            $t->string('lang', 10);
            $t->string('theme', 10);
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('bot_views')->default(0);
            $t->dateTime('first_seen_at');
            $t->dateTime('last_seen_at');
            $t->unique(['date', 'hash']);
        });
        Schema::create('embed_sites', function (Blueprint $t) {
            $t->id();
            $t->string('host', 190)->unique();
            $t->dateTime('first_seen_at');
            $t->dateTime('last_seen_at');
            $t->string('link_status', 20)->nullable();
            $t->string('link_checked_url', 500)->nullable();
            $t->string('link_note', 255)->nullable();
            $t->dateTime('link_checked_at')->nullable();
        });
    }

    private function embed(string $uri, ?string $referer, string $ua = self::BROWSER)
    {
        $headers = ['User-Agent' => $ua];
        if ($referer !== null) {
            $headers['Referer'] = $referer;
        }

        return $this->withHeaders($headers)->get($uri);
    }

    /** @return list<array> */
    private function buffer(): array
    {
        $path = EmbedUsage::bufferPath();

        return is_file($path) ? array_map(fn ($l) => json_decode($l, true), file($path, FILE_IGNORE_NEW_LINES)) : [];
    }

    public function test_real_embed_routes_use_the_middleware(): void
    {
        foreach (['embed.holidays', 'embed.time', 'embed.distance'] as $name) {
            $this->assertContains(RecordEmbedUse::class, Route::getRoutes()->getByName($name)->gatherMiddleware(), $name);
        }
    }

    public function test_request_appends_one_line_without_query_ip_or_user_agent(): void
    {
        $this->embed('/embed/fake/spain/2027?lang=tr&theme=dark', 'https://WWW.Example-Blog.com:8443/travel/spain-holidays?utm_source=x&id=5#top')
            ->assertOk();

        $lines = $this->buffer();
        $this->assertCount(1, $lines);
        [$at, $widget, $key, $lang, $theme, $host, $path, $bot] = $lines[0];
        $this->assertSame(['fake', 'spain/2027', 'tr', 'dark', 'example-blog.com', '/travel/spain-holidays', 0], [$widget, $key, $lang, $theme, $host, $path, $bot]);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at);

        $raw = file_get_contents(EmbedUsage::bufferPath());
        $this->assertStringNotContainsString('127.0.0.1', $raw);
        $this->assertStringNotContainsString('Mozilla', $raw);
        $this->assertStringNotContainsString('utm_source', $raw);
        $this->assertStringNotContainsString('#top', $raw);
    }

    public function test_own_domains_empty_referer_errors_and_bad_values_are_ignored(): void
    {
        foreach ([null, '', 'https://tripspoiler.com/en/widgets', 'https://admin.tripspoiler.com/x', 'http://localhost:8002/en/holidays/spain',
            'http://127.0.0.1/a', 'android-app://com.google.android.gm', 'not a url'] as $referer) {
            $this->embed('/embed/fake/spain', $referer)->assertOk();
        }
        $this->embed('/embed/gone/spain', 'https://example.com/a')->assertNotFound();
        $this->assertSame([], $this->buffer());

        // Bilinmeyen dil / tema varsayılana döner; origin-only referer (yalnızca alan adı) "/" olarak saklanır
        $this->embed('/embed/fake/spain?lang=<script>&theme=neon', 'https://other.org')->assertOk();
        $this->assertSame(['en', 'light', 'other.org', '/'], array_slice($this->buffer()[0], 3, 4));
    }

    public function test_bots_are_flagged(): void
    {
        foreach (['Googlebot/2.1', 'facebookexternalhit/1.1', 'Mozilla/5.0 (compatible; SomeCrawler)', 'Slack Link Preview', ''] as $ua) {
            $this->embed('/embed/fake/spain', 'https://example.com/a', $ua);
        }
        $this->assertSame([1, 1, 1, 1, 1], array_column($this->buffer(), 7));
    }

    public function test_missing_tables_keep_buffer_and_trim_oldest(): void
    {
        $this->embed('/embed/fake/spain', 'https://example.com/a');
        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertCount(1, $this->buffer(), 'tablo yokken tampon silinmez');

        // 5 MB sınırı: en eski satırlar atılır, son satırlar ve satır bütünlüğü korunur
        $line = str_repeat('x', 99) . "\n";
        file_put_contents(EmbedUsage::bufferPath(), str_repeat($line, 300) . "LAST\n");
        EmbedUsage::trimBuffer(1000);
        $kept = file_get_contents(EmbedUsage::bufferPath());
        $this->assertLessThanOrEqual(1000, strlen($kept));
        $this->assertStringEndsWith("LAST\n", $kept);
        $this->assertStringStartsWith(str_repeat('x', 99), $kept);
    }

    public function test_aggregation_counts_views_and_bots_and_is_idempotent(): void
    {
        $this->createTables();
        $this->embed('/embed/fake/spain?lang=de', 'https://blog.example.com/post-1?a=1');
        $this->embed('/embed/fake/spain?lang=de', 'https://blog.example.com/post-1?a=2');
        $this->embed('/embed/fake/spain?lang=de', 'https://blog.example.com/post-1', 'Googlebot');
        $this->embed('/embed/fake/italy', 'https://another.net/');

        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->artisan('embeds:aggregate')->assertSuccessful(); // ikinci çalışma aynı satırları tekrar saymaz

        $row = DB::table('embed_usage_daily')->where('host', 'blog.example.com')->first();
        $this->assertSame(['/post-1', 'fake', 'spain', 'de', 2, 1], [$row->path, $row->widget, $row->widget_key, $row->lang, (int) $row->views, (int) $row->bot_views]);
        $this->assertSame(2, DB::table('embed_usage_daily')->count());
        $this->assertEqualsCanonicalizing(['blog.example.com', 'another.net'], DB::table('embed_sites')->pluck('host')->all());
        $this->assertFalse(is_file(EmbedUsage::bufferPath()));
        $this->assertFalse(is_file(EmbedUsage::dir() . '/processing.log'));

        // Yeni istekler mevcut günlük satıra eklenir; site ilk görülme tarihi değişmez
        $first = DB::table('embed_sites')->where('host', 'another.net')->value('first_seen_at');
        $this->embed('/embed/fake/italy', 'https://another.net/');
        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertSame(2, (int) DB::table('embed_usage_daily')->where('host', 'another.net')->value('views'));
        $this->assertSame($first, DB::table('embed_sites')->where('host', 'another.net')->value('first_seen_at'));

        // Hiçbir sütunda IP ya da tarayıcı bilgisi yok
        $this->assertSame([], array_intersect(Schema::getColumnListing('embed_usage_daily'), ['ip', 'ip_hash', 'user_agent', 'ua']));
    }

    public function test_bot_only_hosts_are_not_new_sites(): void
    {
        $this->createTables();
        $this->embed('/embed/fake/spain', 'https://scraper.example/', 'SomeSpider');
        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertSame(0, DB::table('embed_sites')->count());
        $this->assertSame(1, (int) DB::table('embed_usage_daily')->value('bot_views'));
        $this->assertSame(0, (int) DB::table('embed_usage_daily')->value('views'));
    }

    public function test_large_buffer_is_processed_in_bounded_batches_with_resume(): void
    {
        $this->createTables();
        $line = json_encode(['2026-12-20 10:00:00', 'time', 'istanbul', 'en', 'light', 'big.example', '/p', 0]) . "\n";
        File::ensureDirectoryExists(EmbedUsage::dir());
        file_put_contents(EmbedUsage::bufferPath(), str_repeat($line, \App\Console\Commands\EmbedUsageAggregate::MAX_LINES + 5) . "garbage\n");

        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertSame(\App\Console\Commands\EmbedUsageAggregate::MAX_LINES, (int) DB::table('embed_usage_daily')->value('views'));
        $this->assertFileExists(EmbedUsage::dir() . '/processing.log');

        // Bu arada gelen yeni istek yeni tampona yazılır, sonraki çalışmada işlenir
        $this->embed('/embed/fake/x', 'https://big.example/p');
        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertSame(\App\Console\Commands\EmbedUsageAggregate::MAX_LINES + 5, (int) DB::table('embed_usage_daily')->where('widget', 'time')->value('views'));
        $this->assertFileDoesNotExist(EmbedUsage::dir() . '/processing.log');
        $this->artisan('embeds:aggregate')->assertSuccessful();
        $this->assertSame(1, (int) DB::table('embed_usage_daily')->where('widget', 'fake')->value('views'));
    }
}
