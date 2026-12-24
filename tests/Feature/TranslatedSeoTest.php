<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Support\LocalUrl;
use App\Support\PageSeo;
use App\Support\Translated;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mcamara\LaravelLocalization\LaravelLocalization;
use Tests\TestCase;

/**
 * Çok dilli SEO (App\Support\Translated, 2026-12-25): bir dile tam çevrilmemiş kaydın sayfası noindex, follow + canonical
 * İngilizce; hreflang ve o dilin site haritası yalnızca tam çevrildiği dilleri listeler; İngilizce hiç etkilenmez.
 * Sayfa başı layouts/app.blade.php'nin kendisiyle çizilir (üst/alt menü gibi veritabanı isteyen parçalar boş taslakla
 * değiştirilir); site haritaları gerçek SitemapController'dan. Veritabanı: bellekte SQLite, gereken sütunlarla.
 */
class TranslatedSeoTest extends TestCase
{
    private const LONG_EN = '<p>The Colosseum is the largest amphitheatre ever built and the most visited monument in Rome today.</p>'
        . '<p>Book a timed ticket in advance, arrive fifteen minutes early and bring a passport for the security check.</p>';

    private const LONG_DE = '<p>Das Kolosseum ist das größte jemals gebaute Amphitheater und heute das meistbesuchte Denkmal Roms.</p>'
        . '<p>Buchen Sie vorab ein Zeitfensterticket, kommen Sie fünfzehn Minuten früher und bringen Sie Ihren Reisepass mit.</p>';

    private const LONG_TR = '<p>Kolezyum şimdiye kadar inşa edilmiş en büyük amfitiyatrodur ve bugün Roma\'nın en çok ziyaret edilen anıtıdır.</p>'
        . '<p>Saatli bileti önceden alın, on beş dakika erken gelin ve güvenlik kontrolü için pasaportunuzu yanınızda getirin.</p>';

    private string $stubs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        Cache::flush();

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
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
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->nullable();
            $t->string('slug')->nullable();
            $t->json('slugs')->nullable();
            foreach (['title', 'excerpt', 'content', 'tags', 'meta_title', 'meta_description'] as $field) {
                $t->json($field)->nullable();
            }
            $t->boolean('active')->default(true);
            $t->string('cover_path')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug')->nullable();
            $t->json('slugs')->nullable();
            foreach (['name', 'description', 'meta_title', 'meta_description', 'highlights', 'included', 'excluded', 'meeting_point', 'important_info', 'cancellation'] as $field) {
                $t->json($field)->nullable();
            }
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
        Schema::create('attractions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->string('slug');
            foreach (['name', 'summary', 'content', 'opening_hours', 'closed_days', 'getting_there', 'dress_code', 'good_to_know', 'meta_title', 'meta_description'] as $field) {
                $t->json($field)->nullable();
            }
            $t->boolean('active')->default(true);
            $t->string('image_path')->nullable();
            $t->timestamps();
        });
        Schema::create('city_guides', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            foreach (['title', 'description', 'fact_best_time', 'fact_days', 'fact_budget', 'fact_airport', 'fact_transport', 'fact_currency', 'fact_language', 'fact_tipping', 'fact_power', 'fact_emergency'] as $field) {
                $t->json($field)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('city_guide_topics', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->timestamps();
        });
        Schema::create('city_guide_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('topic_id');
            $t->json('title')->nullable();
            $t->json('content')->nullable();
            $t->string('image_path')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('page_banners', function (Blueprint $t) {
            $t->id();
            $t->string('page_key');
            $t->foreignId('city_id')->nullable();
            $t->string('image')->nullable();
            $t->timestamps();
        });
        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->json('meta_title')->nullable();
            $t->json('meta_description')->nullable();
            $t->timestamps();
        });

        $country = DB::table('countries')->insertGetId(['code' => 'IT', 'slug' => 'italy', 'name' => 'Italy', 'active' => true]);
        DB::table('cities')->insert(['id' => 1, 'country_id' => $country, 'slug' => 'rome', 'name' => 'Rome', 'active' => true, 'updated_at' => '2026-12-01 10:00:00']);
        DB::table('cities')->insert(['id' => 2, 'country_id' => $country, 'slug' => 'florence', 'name' => 'Florence', 'active' => true, 'updated_at' => '2026-12-01 10:00:00']);

        // Sayfa başını çizmek için: veritabanı isteyen üst/alt parçalar boş, sayfa = layout + başlık
        $this->stubs = sys_get_temp_dir() . '/translated-seo-stubs-' . getmypid();
        File::ensureDirectoryExists($this->stubs . '/partials');
        foreach (['announcement-bar', 'rates-bar', 'header', 'side-dock', 'xmas', 'partners-strip', 'footer', 'cookie-consent'] as $partial) {
            File::put("{$this->stubs}/partials/{$partial}.blade.php", '');
        }
        File::put("{$this->stubs}/translated-probe.blade.php", "@extends('layouts.app')\n@section('title', 'Probe')\n@section('content')<p>probe</p>@endsection\n");
        View::getFinder()->prependLocation($this->stubs);
        // bu parçaların veri hazırlayıcıları (AppServiceProvider) da veritabanı ister: taslakta gerek yok
        foreach (['partials.announcement-bar', 'partials.rates-bar'] as $partial) {
            $this->app['events']->forget("composing: {$partial}");
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stubs);
        parent::tearDown();
    }

    // --- Kayıtlar ------------------------------------------------------------------------------------------------

    /** Blog: İngilizce + verilen dillerde tam çeviri */
    private function blog(string $slug, array $translations = []): Blog
    {
        $fields = [
            'title' => ['en' => 'Colosseum tickets: how to skip the line in Rome'],
            'excerpt' => ['en' => 'Everything you need to know before visiting the Colosseum in Rome.'],
            'content' => ['en' => self::LONG_EN],
            'meta_title' => ['en' => 'Colosseum Tickets 2026: Skip the Line Guide'],
            'meta_description' => ['en' => 'How to buy Colosseum tickets, which entrance to use and how to skip the line in Rome.'],
        ];
        $slugs = [];
        foreach ($translations as $locale => $values) {
            foreach ($values as $field => $value) {
                $fields[$field][$locale] = $value;
            }
            $slugs[$locale] = $slug . '-' . $locale;
        }

        return Blog::forceCreate([
            'city_id' => 1, 'slug' => $slug, 'slugs' => $slugs ?: null, 'active' => true, 'cover_path' => 'covers/x.webp',
            'published_at' => '2026-12-20 10:00:00', ...$fields,
        ]);
    }

    private static function deBlog(): array
    {
        return [
            'title' => 'Kolosseum-Tickets: So umgehen Sie die Warteschlange in Rom',
            'excerpt' => 'Alles, was Sie vor dem Besuch des Kolosseums in Rom wissen müssen.',
            'content' => self::LONG_DE,
            'meta_title' => 'Kolosseum Tickets 2026: Ohne Anstehen',
            'meta_description' => 'So kaufen Sie Kolosseum-Tickets, welchen Eingang Sie nutzen und wie Sie in Rom nicht anstehen.',
        ];
    }

    private static function trBlog(): array
    {
        return [
            'title' => 'Kolezyum biletleri: Roma\'da sırada beklemeden girmek',
            'excerpt' => 'Roma\'da Kolezyum\'u ziyaret etmeden önce bilmeniz gereken her şey.',
            'content' => self::LONG_TR,
            'meta_title' => 'Kolezyum Biletleri 2026: Sıra Beklemeden',
            'meta_description' => 'Kolezyum bileti nasıl alınır, hangi giriş kullanılır ve Roma\'da sıra nasıl atlanır.',
        ];
    }

    /** Sayfa başını gerçek layout ile çizer: $routeName sayfasında $model gösteriliyormuş gibi */
    private function pageHead(string $locale, string $routeName, string $path, ?\Illuminate\Database\Eloquent\Model $model = null, ?string $langFile = null, string $view = 'translated-probe', bool $full = false): string
    {
        $request = Request::create("http://localhost/{$locale}{$path}");
        $route = (new Route('GET', ltrim("{$locale}{$path}", '/'), fn () => null))->name($routeName);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);
        $this->app->forgetInstance(LaravelLocalization::class);
        Facade::clearResolvedInstance('laravellocalization');
        \LaravelLocalization::setLocale($locale);
        $this->app->setLocale($locale);

        // controller'lar gibi: yazı / aktivite / yer LocalUrl::current ile, şehir Translated::forPage ile bildirilir
        if ($model instanceof City) {
            Translated::forPage($model);
        } elseif ($model) {
            LocalUrl::current($routeName, $model);
        }
        if ($langFile) {
            Translated::forLangFile($langFile);
        }

        $html = view($view)->render();

        return $full ? $html : substr($html, 0, (int) strpos($html, '</head>'));
    }

    private function robots(string $html): string
    {
        preg_match('~<meta name="robots" content="([^"]+)"~', $html, $m);

        return $m[1] ?? '';
    }

    private function canonical(string $html): string
    {
        preg_match('~<link rel="canonical" href="([^"]+)"~', $html, $m);

        return $m[1] ?? '';
    }

    /** @return array<string, string> hreflang → adres */
    private function hreflang(string $html): array
    {
        preg_match_all('~<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"~', $html, $m);

        return array_combine($m[1], $m[2]);
    }

    // --- Kural ---------------------------------------------------------------------------------------------------

    public function test_complete_requires_every_english_field_and_real_translation(): void
    {
        $blog = $this->blog('colosseum', ['de' => self::deBlog(), 'tr' => self::trBlog()]);

        $this->assertTrue(Translated::isComplete($blog, 'en'));
        $this->assertTrue(Translated::isComplete($blog, 'de'));
        $this->assertTrue(Translated::isComplete($blog, 'tr'));
        $this->assertFalse(Translated::isComplete($blog, 'fr'));
        $this->assertSame('title: missing', Translated::reason($blog, 'fr'));
        $this->assertEqualsCanonicalizing(['en', 'tr', 'de'], Translated::locales($blog));
        $this->assertSame('en', Translated::locales($blog)[0]);

        // meta açıklaması eksik → eksik
        $blog->forgetTranslation('meta_description', 'de')->save();
        $this->assertSame('meta_description: missing', Translated::reason($blog->fresh(), 'de'));

        // İngilizcenin aynısı (yapıştırılmış) → eksik
        $copy = $this->blog('copy', ['de' => ['meta_description' => 'How to buy Colosseum tickets, which entrance to use and how to skip the line in Rome.'] + self::deBlog()]);
        $this->assertSame('meta_description: same as English', Translated::reason($copy, 'de'));

        // gövdenin yarısı İngilizce kalmış → yarım çeviri
        $half = $this->blog('half', ['de' => ['content' => '<p>Das Kolosseum ist das größte jemals gebaute Amphitheater und heute das meistbesuchte Denkmal Roms.</p>'
            . '<p>Book a timed ticket in advance, arrive fifteen minutes early and bring a passport for the security check.</p>'] + self::deBlog()]);
        $this->assertSame('content: half translated', Translated::reason($half, 'de'));
    }

    public function test_short_names_may_equal_english_but_non_latin_body_must_not_be_latin(): void
    {
        $en = ['name' => 'Colosseum Tickets', 'description' => self::LONG_EN];
        $activity = Activity::forceCreate([
            'city_id' => 1, 'slug' => 'colosseum-tickets', 'active' => true,
            'name' => ['en' => $en['name'], 'de' => 'Colosseum Tickets', 'ja' => 'Colosseum Tickets'],
            // ja: gövde "çevrilmiş" görünse de hemen hepsi Latin harfi → çevrilmemiş
            'description' => ['en' => $en['description'], 'de' => self::LONG_DE, 'ja' => str_replace('Rome', 'ローマ', self::LONG_EN) . str_repeat('<p>Extra English sentence about the arena and its long history in Rome.</p>', 3)],
        ]);

        $this->assertTrue(Translated::isComplete($activity, 'de'), 'kısa ürün adı İngilizceyle aynı olabilir');
        $this->assertFalse(Translated::isComplete($activity, 'ja'));
    }

    public function test_city_needs_guide_and_every_written_section_translated(): void
    {
        DB::table('city_guide_topics')->insert(['id' => 1, 'key' => 'colosseum']);
        DB::table('city_guides')->insert(['city_id' => 1,
            'title' => json_encode(['en' => 'Rome travel guide: Colosseum, Vatican and Trastevere', 'tr' => 'Roma gezi rehberi: Kolezyum, Vatikan ve Trastevere', 'de' => 'Rom Reiseführer: Kolosseum, Vatikan und Trastevere']),
            'description' => json_encode(['en' => 'Plan three perfect days in Rome with our local tips.', 'tr' => 'Yerel ipuçlarımızla Roma\'da üç mükemmel gün planlayın.', 'de' => 'Planen Sie drei perfekte Tage in Rom mit unseren Tipps.']),
        ]);
        DB::table('city_guide_sections')->insert(['city_id' => 1, 'topic_id' => 1, 'active' => true,
            'title' => json_encode(['en' => 'Colosseum', 'tr' => 'Kolezyum', 'de' => 'Kolosseum']),
            'content' => json_encode(['en' => self::LONG_EN, 'tr' => self::LONG_TR]), // de: bölüm çevrilmemiş
        ]);

        $rome = City::find(1);
        $this->assertTrue(Translated::isComplete($rome, 'tr'));
        $this->assertFalse(Translated::isComplete($rome, 'de'));
        $this->assertStringStartsWith('section #', Translated::reason($rome, 'de'));
        // Rehberi olmayan şehir: metni dil dosyasından, tam sayılır
        $this->assertTrue(Translated::isComplete(City::find(2), 'de'));
    }

    // --- Sayfa başı ----------------------------------------------------------------------------------------------

    public function test_complete_locale_page_is_indexed_self_canonical_and_lists_complete_hreflang(): void
    {
        $blog = $this->blog('colosseum', ['de' => self::deBlog(), 'tr' => self::trBlog()]);

        foreach (['tr', 'de'] as $locale) {
            $html = $this->pageHead($locale, 'blog.show', "/blog/colosseum-{$locale}", $blog);
            $this->assertStringStartsWith('index, follow', $this->robots($html), $locale);
            $this->assertSame("http://localhost/{$locale}/blog/colosseum-{$locale}", $this->canonical($html), $locale);
            $this->assertEqualsCanonicalizing([
                'en' => 'http://localhost/en/blog/colosseum',
                'tr' => 'http://localhost/tr/blog/colosseum-tr',
                'de' => 'http://localhost/de/blog/colosseum-de',
                'x-default' => 'http://localhost/en/blog/colosseum',
            ], $this->hreflang($html), $locale);
        }
    }

    public function test_incomplete_locale_page_is_noindex_with_english_canonical(): void
    {
        $blog = $this->blog('colosseum', ['tr' => self::trBlog()]); // de yok

        $html = $this->pageHead('de', 'blog.show', '/blog/colosseum', $blog);
        $this->assertSame('noindex, follow', $this->robots($html));
        $this->assertSame('http://localhost/en/blog/colosseum', $this->canonical($html));
        $this->assertSame([
            'en' => 'http://localhost/en/blog/colosseum',
            'tr' => 'http://localhost/tr/blog/colosseum-tr',
            'x-default' => 'http://localhost/en/blog/colosseum',
        ], $this->hreflang($html));
        $this->assertStringContainsString('<meta property="og:url" content="http://localhost/en/blog/colosseum"', $html);
    }

    public function test_english_page_is_never_affected(): void
    {
        $blog = $this->blog('colosseum'); // yalnızca İngilizce

        $html = $this->pageHead('en', 'blog.show', '/blog/colosseum', $blog);
        $this->assertStringStartsWith('index, follow', $this->robots($html));
        $this->assertSame('http://localhost/en/blog/colosseum', $this->canonical($html));
        $this->assertSame(['en' => 'http://localhost/en/blog/colosseum', 'x-default' => 'http://localhost/en/blog/colosseum'], $this->hreflang($html));
    }

    public function test_city_page_with_untranslated_guide_section_is_noindex(): void
    {
        DB::table('city_guide_topics')->insert(['id' => 1, 'key' => 'colosseum']);
        DB::table('city_guide_sections')->insert(['city_id' => 1, 'topic_id' => 1, 'active' => true,
            'title' => json_encode(['en' => 'Colosseum', 'tr' => 'Kolezyum']),
            'content' => json_encode(['en' => self::LONG_EN, 'tr' => self::LONG_TR]),
        ]);
        $rome = City::find(1);

        $de = $this->pageHead('de', 'cities.show', '/cities/rome', $rome);
        $this->assertSame('noindex, follow', $this->robots($de));
        $this->assertSame('http://localhost/en/cities/rome', $this->canonical($de));

        $tr = $this->pageHead('tr', 'cities.show', '/cities/rome', $rome);
        $this->assertStringStartsWith('index, follow', $this->robots($tr));
        $this->assertSame('http://localhost/tr/cities/rome', $this->canonical($tr));
        $this->assertSame(['en', 'tr', 'x-default'], array_keys($this->hreflang($tr)));
    }

    public function test_page_without_record_lists_every_locale(): void
    {
        $html = $this->pageHead('de', 'about', '/about');
        $this->assertStringStartsWith('index, follow', $this->robots($html));
        $this->assertSame('http://localhost/de/about', $this->canonical($html));
        $this->assertCount(count(Translated::supported()) + 1, $this->hreflang($html));
        $this->assertSame('http://localhost/en/about', $this->hreflang($html)['x-default']);
    }

    public function test_lang_file_page_without_that_locale_file_is_noindex(): void
    {
        // privacy-page: tr dosyası var, de yok (2026-12)
        $this->assertFileExists(lang_path('tr/privacy-page.php'));
        $this->assertFileDoesNotExist(lang_path('de/privacy-page.php'));

        $de = $this->pageHead('de', 'privacy', '/privacy', langFile: 'privacy-page');
        $this->assertSame('noindex, follow', $this->robots($de));
        $this->assertSame('http://localhost/en/privacy', $this->canonical($de));
        $this->assertSame(['en', 'tr', 'x-default'], array_keys($this->hreflang($de)));

        $tr = $this->pageHead('tr', 'privacy', '/privacy', langFile: 'privacy-page');
        $this->assertStringStartsWith('index, follow', $this->robots($tr));
        $this->assertSame('http://localhost/tr/privacy', $this->canonical($tr));
    }

    public function test_panel_seo_title_does_not_fall_back_to_english_text_on_other_locales(): void
    {
        DB::table('pages')->insert(['key' => 'about', 'meta_title' => json_encode(['en' => 'About TripSpoiler (panel)', 'tr' => 'TripSpoiler hakkında (panel)'])]);

        $this->app->setLocale('en');
        $this->assertSame('About TripSpoiler (panel)', PageSeo::title('about', 'default'));
        $this->app->setLocale('tr');
        $this->assertSame('TripSpoiler hakkında (panel)', PageSeo::title('about', 'default'));
        // de panelde yok: İngilizce panel metni değil, sayfanın (çevrili) varsayılanı
        $this->app->setLocale('de');
        $this->assertSame('Über uns', PageSeo::title('about', 'Über uns'));
    }

    // --- Site haritaları -----------------------------------------------------------------------------------------

    /** Harita (mutlak adreslerin sunucu kısmı APP_URL'e bağlı: karşılaştırma için http://localhost yapılır) */
    private function sitemap(string $path): string
    {
        return (string) preg_replace('~https?://[^/"<\s]+~', 'http://localhost', $this->get($path)->assertOk()->getContent());
    }

    public function test_locale_sitemap_lists_only_complete_records_with_matching_alternates(): void
    {
        $this->blog('colosseum', ['de' => self::deBlog(), 'tr' => self::trBlog()]);
        $this->blog('vatican', ['tr' => self::trBlog()]); // de yok

        $de = $this->sitemap('/sitemaps/de-blog.xml');
        $this->assertStringContainsString('<loc>http://localhost/de/blog/colosseum-de</loc>', $de);
        $this->assertStringNotContainsString('/de/blog/vatican', $de);

        $tr = $this->sitemap('/sitemaps/tr-blog.xml');
        $this->assertStringContainsString('<loc>http://localhost/tr/blog/vatican-tr</loc>', $tr);
        // vatican'ın karşılıkları: en, tr, x-default (de/fr… yok)
        preg_match('~<url>\s*<loc>http://localhost/tr/blog/vatican-tr</loc>.*?</url>~s', $tr, $m);
        preg_match_all('~hreflang="([^"]+)"~', $m[0], $langs);
        $this->assertSame(['en', 'tr', 'x-default'], $langs[1]);

        // İngilizce haritada ikisi de; colosseum'un karşılıklarında de var, vatican'ınkinde yok
        $en = $this->sitemap('/sitemaps/en-blog.xml');
        $this->assertStringContainsString('<loc>http://localhost/en/blog/colosseum</loc>', $en);
        $this->assertStringContainsString('<loc>http://localhost/en/blog/vatican</loc>', $en);
        $this->assertStringContainsString('hreflang="de" href="http://localhost/de/blog/colosseum-de"', $en);
        $this->assertStringNotContainsString('/de/blog/vatican', $en);
        $this->assertStringContainsString('hreflang="x-default" href="http://localhost/en/blog/vatican"', $en);
    }

    public function test_attraction_and_city_sitemaps_follow_the_same_rule(): void
    {
        Attraction::forceCreate(['city_id' => 1, 'slug' => 'colosseum', 'active' => true, 'image_path' => 'a.webp',
            'name' => ['en' => 'Colosseum', 'tr' => 'Kolezyum'],
            'content' => ['en' => self::LONG_EN, 'tr' => self::LONG_TR],
        ]);
        DB::table('city_guide_topics')->insert(['id' => 1, 'key' => 'colosseum']);
        DB::table('city_guide_sections')->insert(['city_id' => 1, 'topic_id' => 1, 'active' => true,
            'title' => json_encode(['en' => 'Colosseum', 'de' => 'Kolosseum']),
            'content' => json_encode(['en' => self::LONG_EN, 'de' => self::LONG_DE]),
        ]);

        $trPlaces = $this->sitemap('/sitemaps/tr-attractions.xml');
        $dePlaces = $this->sitemap('/sitemaps/de-attractions.xml');
        $this->assertStringContainsString('<loc>http://localhost/tr/attractions/colosseum</loc>', $trPlaces);
        $this->assertStringNotContainsString('/de/attractions/colosseum<', $dePlaces);

        Attraction::forceCreate(['city_id' => DB::table('cities')->where('slug', 'florence')->value('id'), 'slug' => 'uffizi', 'active' => true,
            'image_path' => 'u.webp', 'name' => ['en' => 'Uffizi'], 'content' => ['en' => self::LONG_EN]]);
        \Illuminate\Support\Facades\Cache::flush();

        $deCities = $this->sitemap('/sitemaps/de-cities.xml');
        $trCities = $this->sitemap('/sitemaps/tr-cities.xml');
        $this->assertStringContainsString('<loc>http://localhost/de/cities/rome</loc>', $deCities);
        $this->assertStringNotContainsString('<loc>http://localhost/tr/cities/rome</loc>', $trCities);
        // rehberi olmayan Floransa her dilde (içi boş şehir haritaya hiç girmediği için bir gezilecek yeri var)
        $this->assertStringContainsString('<loc>http://localhost/tr/cities/florence</loc>', $trCities);
        $this->assertStringContainsString('<loc>http://localhost/de/cities/florence</loc>', $deCities);
    }

    public function test_news_sitemap_skips_incomplete_turkish_post(): void
    {
        $this->blog('colosseum', ['tr' => self::trBlog()]);
        $this->blog('vatican', ['tr' => ['title' => 'Vatikan müzeleri rehberi'] ]); // yalnızca başlık çevrilmiş

        $news = $this->sitemap('/news-sitemap.xml');
        $this->assertStringContainsString('<loc>http://localhost/tr/blog/colosseum-tr</loc>', $news);
        $this->assertStringContainsString('<loc>http://localhost/en/blog/vatican</loc>', $news);
        $this->assertStringNotContainsString('/tr/blog/vatican', $news);
    }

    /** Gerçek gizlilik / koşullar görünümleri: dosya kontrolü görünümün başında, sayfa hatasız çizilir */
    public function test_real_privacy_and_terms_views_render_with_the_rule(): void
    {
        Schema::create('section_texts', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            foreach (['eyebrow', 'title', 'title_highlight', 'description', 'button'] as $field) {
                $t->json($field)->nullable();
            }
            $t->timestamps();
        });

        foreach (['privacy' => 'other.privacy', 'terms' => 'other.terms'] as $name => $view) {
            foreach (['en', 'tr', 'de'] as $locale) {
                $html = $this->pageHead($locale, $name, "/{$name}", view: $view, full: true);
                $file = $name === 'privacy' ? 'privacy-page' : 'terms-page';
                $translated = $locale === 'en' || is_file(lang_path("{$locale}/{$file}.php"));
                $this->assertStringContainsString('<h1', $html, "{$locale}/{$name}");
                $head = substr($html, 0, (int) strpos($html, '</head>'));
                if ($translated) {
                    $this->assertStringStartsWith('index, follow', $this->robots($head), "{$locale}/{$name}");
                    $this->assertSame("http://localhost/{$locale}/{$name}", $this->canonical($head));
                } else {
                    $this->assertSame('noindex, follow', $this->robots($head), "{$locale}/{$name}");
                    $this->assertSame("http://localhost/en/{$name}", $this->canonical($head));
                }
            }
        }
    }
}
