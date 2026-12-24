<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gömülebilir araçlar (/embed/…): 200 / 404, noindex, çerez yok, iframe izni yalnızca bu adreslerde, önbellek başlıkları,
 * önbellekten verilen sayfada veritabanına gidilmez. Ön yüzün tabloları panelde oluşur: testte gereken kadarı kurulur.
 */
class EmbedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();

        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('code');
            $t->string('name');
            $t->string('slug')->nullable();
            $t->string('currency')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id');
            $t->unsignedBigInteger('geoname_id')->nullable();
            $t->string('name');
            $t->string('slug')->nullable();
            $t->unsignedBigInteger('population')->nullable();
            $t->decimal('latitude', 10, 7)->nullable();
            $t->decimal('longitude', 10, 7)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('public_holidays', function (Blueprint $t) {
            $t->id();
            $t->string('country_code');
            $t->unsignedSmallInteger('year');
            $t->date('date');
            $t->string('local_name')->nullable();
            $t->string('name');
            $t->boolean('tentative')->default(false);
            $t->boolean('global')->default(true);
            $t->text('counties')->nullable();
            $t->text('types')->nullable();
        });
        Schema::create('holiday_names', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->text('translations')->nullable();
        });

        DB::table('countries')->insert([
            ['id' => 1, 'code' => 'ES', 'name' => 'Spain', 'slug' => 'spain', 'active' => true],
            ['id' => 2, 'code' => 'GB', 'name' => 'United Kingdom', 'slug' => 'united-kingdom', 'active' => true],
            ['id' => 3, 'code' => 'FR', 'name' => 'France', 'slug' => 'france', 'active' => true],
        ]);
        DB::table('cities')->insert([
            ['country_id' => 2, 'name' => 'London', 'slug' => 'london', 'latitude' => 51.5074, 'longitude' => -0.1278, 'active' => true],
            ['country_id' => 3, 'name' => 'Paris', 'slug' => 'paris', 'latitude' => 48.8566, 'longitude' => 2.3522, 'active' => true],
        ]);
        $year = now()->year;
        foreach ([$year, $year + 1] as $y) {
            DB::table('public_holidays')->insert([
                ['country_code' => 'ES', 'year' => $y, 'date' => "{$y}-01-01", 'name' => "New Year's Day", 'global' => true, 'tentative' => false],
                ['country_code' => 'ES', 'year' => $y, 'date' => "{$y}-10-12", 'name' => 'National Day of Spain', 'global' => true, 'tentative' => false],
            ]);
        }
    }

    public static function embedUrls(): array
    {
        return [
            'holidays' => ['/embed/holidays/spain'],
            'holidays year + lang' => ['/embed/holidays/spain/' . (date('Y') + 1) . '?lang=tr&theme=dark'],
            'time' => ['/embed/time/london?lang=ar'],
            'distance' => ['/embed/distance/london/paris?lang=ja&theme=auto'],
        ];
    }

    #[DataProvider('embedUrls')]
    public function test_embed_pages_render_cacheable_noindex_and_frameable(string $url): void
    {
        $response = $this->get($url);

        $response->assertOk();
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $response->assertSee('target="_blank" rel="noopener"', false);
        $this->assertNull($response->headers->get('X-Frame-Options'));
        $this->assertSame('frame-ancestors *', $response->headers->get('Content-Security-Policy'));
        $this->assertSame([], $response->headers->getCookies(), 'gömme sayfası çerez yazmamalı');
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cache);
        $this->assertMatchesRegularExpression('/max-age=(\d+)/', $cache);
        preg_match('/(?<!s-)max-age=(\d+)/', $cache, $m);
        $this->assertGreaterThanOrEqual(86400, (int) $m[1]);
    }

    public function test_second_request_comes_from_cache_without_database_queries(): void
    {
        $this->get('/embed/holidays/spain?lang=de')->assertOk()->assertHeader('X-Embed-Cache', 'miss');

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->get('/embed/holidays/spain?lang=de')->assertOk()->assertHeader('X-Embed-Cache', 'hit');
        $this->assertSame(0, $queries);
    }

    public function test_unknown_language_and_theme_fall_back_to_defaults(): void
    {
        $this->get('/embed/time/london?lang=xx&theme=neon')->assertOk()
            ->assertSee('<html lang="en" dir="ltr" class="t-light">', false);
    }

    public function test_arabic_widget_is_rtl(): void
    {
        $this->get('/embed/time/paris?lang=ar')->assertOk()->assertSee('dir="rtl"', false);
    }

    public static function missingUrls(): array
    {
        return [
            'unknown country' => ['/embed/holidays/narnia'],
            'country without holidays' => ['/embed/holidays/france'],
            'unknown city' => ['/embed/time/atlantis'],
            'unknown pair city' => ['/embed/distance/london/atlantis'],
            'same city twice' => ['/embed/distance/london/london'],
        ];
    }

    #[DataProvider('missingUrls')]
    public function test_unknown_items_return_404(string $url): void
    {
        $response = $this->get($url);

        $response->assertNotFound();
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
    }

    public function test_normal_pages_stay_sameorigin(): void
    {
        $response = $this->get('/up');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertNull($response->headers->get('Content-Security-Policy'));
    }

    public function test_misses_are_rate_limited_but_cached_pages_still_served(): void
    {
        $this->get('/embed/time/london')->assertOk()->assertHeader('X-Embed-Cache', 'miss');
        for ($i = 0; $i < 29; $i++) {
            $this->get('/embed/time/atlantis-' . $i)->assertNotFound();
        }
        $this->get('/embed/time/atlantis-x')->assertStatus(429);
        // önbellekteki sayfa sınırdan etkilenmez
        $this->get('/embed/time/london')->assertOk()->assertHeader('X-Embed-Cache', 'hit');
    }
}
