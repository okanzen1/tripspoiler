<?php

namespace Tests\Feature;

use App\Support\BotTraffic;
use App\Support\BotVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Robot ziyaretleri (App\Support\BotTraffic): istek sırasında yalnızca tampon dosyaya satır, bots:aggregate ile günlük / saatlik
 * toplam (bot_hits, bot_hits_hourly) ve yapay zekâ okumaları (ai_crawler_hits). Tablolar panelde oluşur; testte aynısı kurulur.
 * İnsan ziyaretleri tampona hiç girmez, robotlar normal analitiğe hiç girmez.
 */
class BotTrafficTest extends TestCase
{
    private string $storage;

    private const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    private const GOOGLEBOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

    private const GPTBOT = 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir() . '/bot-traffic-test-' . uniqid();
        File::ensureDirectoryExists($this->storage . '/app');
        $this->app->useStoragePath($this->storage);

        Route::get('/bt/page/{slug}', fn () => response('<html>ok</html>', 200, ['Content-Type' => 'text/html; charset=UTF-8']));
        Route::get('/bt/cached', fn () => response('<html>ok</html>', 200, ['Content-Type' => 'text/html', 'X-Page-Cache' => 'hit']));
        Route::get('/bt/missing', fn () => response('<html>404</html>', 404, ['Content-Type' => 'text/html']));
        Route::get('/bt/broken', fn () => response('<html>500</html>', 500, ['Content-Type' => 'text/html']));
        Route::get('/bt/robots.txt', fn () => response("User-agent: *\n", 200, ['Content-Type' => 'text/plain']));
        Route::get('/bt/data.json', fn () => response()->json(['a' => 1]));
        Route::get('/bt/photo.jpg', fn () => response('jpg', 200, ['Content-Type' => 'image/jpeg']));
        Route::get('/embed/bt-widget', fn () => response('<html>w</html>', 200, ['Content-Type' => 'text/html']));
        Route::post('/bt/form', fn () => response('<html>ok</html>', 200, ['Content-Type' => 'text/html']));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storage);
        parent::tearDown();
    }

    private function createTables(): void
    {
        Schema::create('bot_hits', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('bot', 40);
            $t->string('family', 10);
            $t->string('path', 255);
            foreach (['hits', 's2xx', 's3xx', 's4xx', 's5xx', 'cache_hits', 'verified', 'fake'] as $c) {
                $t->unsignedInteger($c)->default(0);
            }
            $t->unsignedBigInteger('ms_sum')->default(0);
            $t->dateTime('last_at')->nullable();
            $t->unique(['date', 'bot', 'path']);
        });
        Schema::create('bot_hits_hourly', function (Blueprint $t) {
            $t->id();
            $t->dateTime('hour');
            $t->string('bot', 40);
            $t->string('family', 10);
            $t->unsignedInteger('hits')->default(0);
            $t->unique(['hour', 'bot']);
        });
        Schema::create('ai_crawler_hits', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('bot', 40);
            $t->string('path', 255);
            $t->unsignedInteger('hits')->default(1);
            $t->timestamp('last_at')->nullable();
            $t->unique(['date', 'bot', 'path']);
        });
    }

    private function visit(string $uri, string $ua, array $server = [])
    {
        return $this->withHeaders(['User-Agent' => $ua])->withServerVariables($server)->get($uri);
    }

    /** @return list<array> */
    private function buffer(): array
    {
        $path = BotTraffic::bufferPath();

        return is_file($path) ? array_map(fn ($l) => json_decode($l, true), file($path, FILE_IGNORE_NEW_LINES)) : [];
    }

    private function fakeDns(array $reverse, array $forward): void
    {
        $this->app->instance(BotVerifier::class, new class($reverse, $forward) extends BotVerifier {
            public int $calls = 0;

            public function __construct(private array $rev, private array $fwd) {}

            protected function reverse(string $ip): ?string
            {
                $this->calls++;

                return array_key_exists($ip, $this->rev) ? $this->rev[$ip] : $ip;
            }

            protected function forward(string $host): ?array
            {
                return $this->fwd[$host] ?? [];
            }
        });
    }

    public function test_bot_page_request_appends_one_line_without_query_or_user_agent(): void
    {
        $this->visit('/bt/page/rome?utm_source=x&id=5', self::GOOGLEBOT, ['REMOTE_ADDR' => '66.249.66.1'])->assertOk();

        $lines = $this->buffer();
        $this->assertCount(1, $lines);
        [$at, $bot, $family, $path, $status, $ms, $cache, $ai, $page, $ip] = $lines[0];
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $at);
        $this->assertSame(['Googlebot', 'search', '/bt/page/rome', 200, '-', null, 1, '66.249.66.1'], [$bot, $family, $path, $status, $cache, $ai, $page, $ip]);
        $this->assertIsInt($ms);

        $raw = file_get_contents(BotTraffic::bufferPath());
        $this->assertStringNotContainsString('utm_source', $raw);
        $this->assertStringNotContainsString('Mozilla', $raw);
    }

    public function test_ip_is_only_kept_for_bots_that_need_dns_verification(): void
    {
        $this->visit('/bt/page/a', self::GPTBOT, ['REMOTE_ADDR' => '20.1.2.3'])->assertOk();
        $this->visit('/bt/page/a', 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', ['REMOTE_ADDR' => '5.6.7.8'])->assertOk();

        $this->assertSame([null, null], array_column($this->buffer(), 9));
        $this->assertSame(['GPTBot', 'GPTBot'], [$this->buffer()[0][1], $this->buffer()[0][7]]);
        $this->assertStringNotContainsString('5.6.7.8', file_get_contents(BotTraffic::bufferPath()));
    }

    public function test_humans_assets_json_embeds_and_posts_are_not_recorded(): void
    {
        $this->visit('/bt/page/a', self::BROWSER)->assertOk();
        $this->visit('/bt/data.json', self::GOOGLEBOT)->assertOk();
        $this->visit('/bt/photo.jpg', self::GOOGLEBOT)->assertOk();
        $this->visit('/embed/bt-widget', self::GOOGLEBOT)->assertOk();
        $this->withHeaders(['User-Agent' => self::GOOGLEBOT])->post('/bt/form')->assertOk();

        $this->assertSame([], $this->buffer());
    }

    public function test_status_and_cache_state_are_kept(): void
    {
        $this->visit('/bt/cached', self::GOOGLEBOT);
        $this->visit('/bt/missing', self::GOOGLEBOT);
        $this->visit('/bt/broken', self::GOOGLEBOT);

        $this->assertSame([[200, 'hit'], [404, '-'], [500, '-']], array_map(fn ($l) => [$l[4], $l[6]], $this->buffer()));
    }

    public function test_ai_bot_reads_still_reach_ai_crawler_hits_and_only_pages_reach_bot_hits(): void
    {
        $this->createTables();
        $this->visit('/bt/robots.txt', self::GPTBOT)->assertOk();
        $this->visit('/bt/data.json', self::GPTBOT)->assertOk();
        $this->visit('/bt/page/x', self::GPTBOT)->assertOk();
        $this->visit('/bt/missing', self::GPTBOT);

        $this->artisan('bots:aggregate')->assertSuccessful();

        // Eskisi gibi: başarılı her okuma (robots.txt, JSON dahil), 4xx değil
        $this->assertEqualsCanonicalizing(['/bt/robots.txt', '/bt/data.json', '/bt/page/x'], DB::table('ai_crawler_hits')->pluck('path')->all());
        $this->assertSame(['GPTBot'], DB::table('ai_crawler_hits')->distinct()->pluck('bot')->all());
        // Robotlar sayfasına yalnızca sayfalar (robots.txt metin olduğu için dahil, JSON değil), 404 dahil
        $this->assertEqualsCanonicalizing(['/bt/robots.txt', '/bt/page/x', '/bt/missing'], DB::table('bot_hits')->pluck('path')->all());
        $this->assertSame(1, (int) DB::table('bot_hits')->where('path', '/bt/missing')->value('s4xx'));
    }

    public function test_buffer_has_a_hard_cap(): void
    {
        File::ensureDirectoryExists(BotTraffic::dir());
        file_put_contents(BotTraffic::bufferPath(), str_repeat('x', BotTraffic::HARD_CAP_BYTES + 1));
        $this->visit('/bt/page/a', self::GOOGLEBOT)->assertOk();

        $this->assertSame(BotTraffic::HARD_CAP_BYTES + 1, filesize(BotTraffic::bufferPath()));
    }

    public function test_request_path_never_touches_the_database(): void
    {
        $this->createTables();
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->visit('/bt/page/a', self::GOOGLEBOT)->assertOk();
        $this->visit('/bt/page/a', self::GPTBOT)->assertOk();

        $this->assertSame(0, $queries);
        $this->assertCount(2, $this->buffer());
    }

    public function test_aggregation_sums_and_is_idempotent(): void
    {
        $this->createTables();
        $this->fakeDns([], []);
        foreach (['/bt/page/a', '/bt/page/a', '/bt/cached', '/bt/missing'] as $uri) {
            $this->visit($uri, 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)');
        }
        $this->visit('/bt/page/a', 'Twitterbot/1.0');

        $this->artisan('bots:aggregate')->assertSuccessful();
        $this->artisan('bots:aggregate')->assertSuccessful();

        $a = DB::table('bot_hits')->where(['bot' => 'AhrefsBot', 'path' => '/bt/page/a'])->first();
        $this->assertSame([2, 'seo', 2, 0], [(int) $a->hits, $a->family, (int) $a->s2xx, (int) $a->s4xx]);
        $this->assertSame(1, (int) DB::table('bot_hits')->where('path', '/bt/cached')->value('cache_hits'));
        $this->assertSame(5, (int) DB::table('bot_hits')->sum('hits'));
        $this->assertSame(4, (int) DB::table('bot_hits_hourly')->where('bot', 'AhrefsBot')->sum('hits'));
        $this->assertSame('social', DB::table('bot_hits_hourly')->where('bot', 'Twitterbot')->value('family'));
        $this->assertFalse(is_file(BotTraffic::bufferPath()));
        $this->assertFalse(is_file(BotTraffic::dir() . '/processing.log'));

        // Yeni satır eklenince mevcut toplamın üstüne
        $this->visit('/bt/page/a', 'Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)');
        $this->artisan('bots:aggregate')->assertSuccessful();
        $this->assertSame(3, (int) DB::table('bot_hits')->where(['bot' => 'AhrefsBot', 'path' => '/bt/page/a'])->value('hits'));
    }

    public function test_partial_run_resumes_from_offset_without_double_counting(): void
    {
        $this->createTables();
        File::ensureDirectoryExists(BotTraffic::dir());
        $line = fn (string $path) => json_encode(['2026-12-20 10:00:00', 'DotBot', 'seo', $path, 200, 12, '-', null, 1, null]) . "\n";
        file_put_contents(BotTraffic::dir() . '/processing.log', $line('/a') . $line('/b') . "not json\n");
        file_put_contents(BotTraffic::dir() . '/processing.offset', (string) strlen($line('/a')));

        $this->artisan('bots:aggregate')->assertSuccessful();

        $this->assertSame(['/b'], DB::table('bot_hits')->pluck('path')->all());
        $this->assertSame(12, (int) DB::table('bot_hits')->value('ms_sum'));
    }

    public function test_googlebot_is_verified_by_reverse_and_forward_dns(): void
    {
        $this->createTables();
        $this->fakeDns(
            ['66.249.66.1' => 'crawl-66-249-66-1.googlebot.com', '1.2.3.4' => 'evil.example.net', '9.9.9.9' => 'crawl-9.googlebot.com', '40.77.167.1' => 'msnbot-40-77-167-1.search.msn.com'],
            ['crawl-66-249-66-1.googlebot.com' => ['66.249.66.1'], 'crawl-9.googlebot.com' => ['66.249.66.200'], 'msnbot-40-77-167-1.search.msn.com' => ['40.77.167.1']],
        );
        $this->visit('/bt/page/a', self::GOOGLEBOT, ['REMOTE_ADDR' => '66.249.66.1']);
        $this->visit('/bt/page/a', self::GOOGLEBOT, ['REMOTE_ADDR' => '66.249.66.1']);
        $this->visit('/bt/page/a', self::GOOGLEBOT, ['REMOTE_ADDR' => '1.2.3.4']);   // adı Google değil
        $this->visit('/bt/page/a', self::GOOGLEBOT, ['REMOTE_ADDR' => '9.9.9.9']);   // ad Google ama başka IP'ye çıkıyor
        $this->visit('/bt/page/a', self::GOOGLEBOT, ['REMOTE_ADDR' => '8.8.4.4']);   // adı yok
        $this->visit('/bt/page/a', 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', ['REMOTE_ADDR' => '40.77.167.1']);

        $this->artisan('bots:aggregate')->assertSuccessful();

        $g = DB::table('bot_hits')->where('bot', 'Googlebot')->first();
        $this->assertSame([5, 2, 3], [(int) $g->hits, (int) $g->verified, (int) $g->fake]);
        $this->assertSame(1, (int) DB::table('bot_hits')->where('bot', 'Bingbot')->value('verified'));
        // Aynı IP ikinci kez sorulmaz (önbellek)
        $this->assertSame(5, app(BotVerifier::class)->calls);
        // IP veritabanında yok
        $this->assertStringNotContainsString('66.249', json_encode(DB::table('bot_hits')->get()));
    }

    public function test_missing_tables_keep_buffer_and_trim_oldest(): void
    {
        $this->visit('/bt/page/a', self::GOOGLEBOT)->assertOk();
        $this->artisan('bots:aggregate')->assertSuccessful();
        $this->assertCount(1, $this->buffer());

        file_put_contents(BotTraffic::bufferPath(), str_repeat(json_encode(['2026-12-20 10:00:00', 'DotBot', 'seo', '/a', 200, 1, '-', null, 1, null]) . "\n", 2000));
        BotTraffic::trimBuffer(1000);
        $this->assertLessThanOrEqual(1000, filesize(BotTraffic::bufferPath()));
        $this->assertNotNull(json_decode(file($this->storage . '/app/bot-traffic/buffer.log')[0], true));
    }

    public function test_every_robot_shown_on_the_robots_page_is_rejected_by_visitor_analytics(): void
    {
        // Normal analitik (TrackViewController) Tracker::isBot olanı veritabanına yazmadan reddeder
        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        $human = \Illuminate\Http\Request::create('/t/view', 'POST', server: ['HTTP_USER_AGENT' => self::BROWSER, 'HTTP_ACCEPT_LANGUAGE' => 'en', 'REMOTE_ADDR' => '81.1.2.3']);
        $this->assertFalse(\App\Support\Tracker::isBot($human));
        foreach (\Tests\Unit\BotTrafficClassifyTest::agents() as [$agent, $name]) {
            $request = \Illuminate\Http\Request::create('/t/view', 'POST', server: ['HTTP_USER_AGENT' => $agent, 'HTTP_ACCEPT_LANGUAGE' => 'en', 'REMOTE_ADDR' => '81.1.2.3']);
            $this->assertTrue(\App\Support\Tracker::isBot($request), $name);
        }
    }
}
