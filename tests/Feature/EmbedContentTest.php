<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Blog;
use App\Support\Embed;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * İçerik kutuları (/embed/guide, /embed/city-guides, /embed/things-to-do, /embed/activity): 200 / 404, noindex, çerez yok,
 * iframe izni, önbellekten verilen sayfada veritabanı yok; bağlantılar yalnızca Google'a açık sayfalarımıza (yarım çevrilmiş
 * yazıda İngilizce adres), fiyat ve partner bağlantısı yok. Ön yüzün tabloları panelde oluşur: testte gereken kadarı kurulur.
 */
class EmbedContentTest extends TestCase
{
    private const LONG_EN = '<p>The Colosseum is the largest amphitheatre ever built and the most visited monument in Rome today.</p>'
        . '<p>Book a timed ticket in advance, arrive fifteen minutes early and bring a passport for the security check.</p>';

    private const LONG_TR = '<p>Kolezyum şimdiye kadar inşa edilmiş en büyük amfitiyatrodur ve bugün Roma\'nın en çok ziyaret edilen anıtıdır.</p>'
        . '<p>Saatli bileti önceden alın, on beş dakika erken gelin ve güvenlik kontrolü için pasaportunuzu yanınızda getirin.</p>';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::store('file')->flush();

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
            $t->string('slug')->nullable();
            $t->unsignedBigInteger('population')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->nullable();
            $t->string('kind')->default('guide');
            $t->string('slug')->nullable();
            $t->json('slugs')->nullable();
            foreach (['title', 'excerpt', 'content', 'tags', 'meta_title', 'meta_description'] as $field) {
                $t->json($field)->nullable();
            }
            $t->boolean('active')->default(true);
            $t->string('cover_path')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('blog_city', function (Blueprint $t) {
            $t->foreignId('blog_id');
            $t->foreignId('city_id');
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id');
            $t->foreignId('partner_id')->nullable();
            $t->string('slug')->nullable();
            $t->json('slugs')->nullable();
            $t->string('type')->nullable();
            $t->string('affiliate_url')->nullable();
            $t->string('duration')->nullable();
            foreach (['name', 'description', 'meta_title', 'meta_description', 'highlights', 'included', 'excluded', 'meeting_point', 'important_info', 'cancellation'] as $field) {
                $t->json($field)->nullable();
            }
            $t->boolean('is_popular')->default(false);
            $t->boolean('active')->default(true);
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id');
            $t->string('path')->nullable();
            $t->integer('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->nullable();
            $t->unsignedTinyInteger('rating');
            $t->boolean('approved')->default(true);
            $t->timestamps();
        });

        DB::table('countries')->insert(['id' => 1, 'code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        DB::table('cities')->insert([
            ['id' => 1, 'country_id' => 1, 'name' => 'Rome', 'slug' => 'rome', 'active' => true],
            ['id' => 2, 'country_id' => 1, 'name' => 'Florence', 'slug' => 'florence', 'active' => true],
        ]);

        // Roma: Türkçeye tam çevrilmiş bir rehber + yalnızca İngilizce bir rehber; Floransa'nın kendi rehberi ve ürünü yok
        $this->blog(1, 'colosseum-tickets', ['tr' => ['title' => 'Kolezyum biletleri: Roma\'da sırada beklemeden girmek',
            'excerpt' => 'Roma\'da Kolezyum\'u ziyaret etmeden önce bilmeniz gereken her şey.', 'content' => self::LONG_TR,
            'meta_title' => 'Kolezyum Biletleri 2026: Sıra Beklemeden', 'meta_description' => 'Kolezyum bileti nasıl alınır, hangi giriş kullanılır ve Roma\'da sıra nasıl atlanır.']]);
        $this->blog(2, 'vatican-museums-guide');
        // genel (şehirsiz) yazı ve kapaksız yazı: şehir listesine girmez
        $this->blog(3, 'packing-list', [], null);
        $this->blog(4, 'draft-without-cover', [], 1, cover: '');

        DB::table('activities')->insert([
            ['id' => 1, 'city_id' => 1, 'slug' => 'colosseum-tour', 'type' => 'tour', 'affiliate_url' => 'https://partner.example/book?id=1',
                'name' => json_encode(['en' => 'Colosseum guided tour']), 'description' => json_encode(['en' => self::LONG_EN]),
                'duration' => '3 hours', 'is_popular' => true, 'active' => true, 'sort_order' => 1],
            ['id' => 2, 'city_id' => 1, 'slug' => 'vatican-tickets', 'type' => 'ticket', 'affiliate_url' => 'https://partner.example/book?id=2',
                'name' => json_encode(['en' => 'Vatican Museums tickets']), 'description' => json_encode(['en' => self::LONG_EN]),
                'duration' => null, 'is_popular' => false, 'active' => true, 'sort_order' => 2],
            // resmi yok: sitede görünmez
            ['id' => 3, 'city_id' => 1, 'slug' => 'no-image', 'type' => 'tour', 'affiliate_url' => null,
                'name' => json_encode(['en' => 'Hidden product']), 'description' => json_encode(['en' => 'x']),
                'duration' => null, 'is_popular' => false, 'active' => true, 'sort_order' => 3],
        ]);
        DB::table('activity_images')->insert([
            ['activity_id' => 1, 'path' => 'activities/colosseum.webp', 'sort_order' => 0],
            ['activity_id' => 2, 'path' => 'activities/vatican.webp', 'sort_order' => 0],
        ]);
        DB::table('reviews')->insert([
            ['activity_id' => 1, 'rating' => 5, 'approved' => true],
            ['activity_id' => 1, 'rating' => 4, 'approved' => true],
            ['activity_id' => 1, 'rating' => 1, 'approved' => false],
        ]);
    }

    private function blog(int $id, string $slug, array $translations = [], ?int $city = 1, string $cover = 'blogs/cover.webp'): void
    {
        $fields = [
            'title' => ['en' => ucfirst(str_replace('-', ' ', $slug)) . ': the complete guide'],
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
        DB::table('blogs')->insert([
            'id' => $id, 'city_id' => $city, 'slug' => $slug, 'slugs' => $slugs ? json_encode($slugs) : null, 'active' => true,
            'cover_path' => $cover, 'published_at' => '2026-12-20 10:00:00',
            ...array_map(fn ($v) => json_encode($v), $fields),
        ]);
        if ($city) {
            DB::table('blog_city')->insert(['blog_id' => $id, 'city_id' => $city]);
        }
    }

    public static function embedUrls(): array
    {
        return [
            'guide' => ['/embed/guide/colosseum-tickets'],
            'guide by translated slug' => ['/embed/guide/colosseum-tickets-tr?lang=tr&theme=dark'],
            'city guides' => ['/embed/city-guides/rome?lang=ja'],
            'things to do' => ['/embed/things-to-do/rome?lang=ar&theme=auto'],
            'activity' => ['/embed/activity/colosseum-tour?lang=tr'],
        ];
    }

    #[DataProvider('embedUrls')]
    public function test_content_embeds_render_cacheable_noindex_and_frameable(string $url): void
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
        $this->assertMatchesRegularExpression('/(?<!s-)max-age=86400/', $cache);
        // resimler tembel ve boyutlu; partner (satın alma) bağlantısı ve fiyat yok
        $response->assertSee('loading="lazy"', false);
        $this->assertMatchesRegularExpression('/<img [^>]*width="\d+" height="\d+"/', $response->getContent());
        $response->assertDontSee('partner.example', false);
        $this->assertDoesNotMatchRegularExpression('/[€$£]\s?\d/u', strip_tags($response->getContent()));
        // sayfa küçük
        $this->assertLessThan(8000, strlen($response->getContent()));
    }

    #[DataProvider('embedUrls')]
    public function test_second_request_comes_from_cache_without_database_queries(string $url): void
    {
        $this->get($url)->assertOk()->assertHeader('X-Embed-Cache', 'miss');

        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $this->get($url)->assertOk()->assertHeader('X-Embed-Cache', 'hit');
        $this->assertSame(0, $queries);
    }

    public static function missingUrls(): array
    {
        return [
            'unknown post' => ['/embed/guide/atlantis-guide'],
            'post without cover (not live)' => ['/embed/guide/draft-without-cover'],
            'unknown city guides' => ['/embed/city-guides/atlantis'],
            'city with only general posts' => ['/embed/city-guides/florence'],
            'unknown things to do' => ['/embed/things-to-do/atlantis'],
            'city without activities' => ['/embed/things-to-do/florence'],
            'unknown activity' => ['/embed/activity/atlantis-tour'],
            'activity without image (not live)' => ['/embed/activity/no-image'],
        ];
    }

    #[DataProvider('missingUrls')]
    public function test_unknown_items_return_small_404_inside_the_frame(string $url): void
    {
        $response = $this->get($url);

        $response->assertNotFound();
        $response->assertSee('<meta name="robots" content="noindex, follow">', false);
        $this->assertSame([], $response->headers->getCookies());
        $this->assertSame('frame-ancestors *', $response->headers->get('Content-Security-Policy'));
    }

    public function test_guide_links_to_translated_post_or_falls_back_to_english(): void
    {
        // Türkçesi tam: Türkçe adres ve Türkçe başlık
        $tr = $this->get('/embed/guide/colosseum-tickets?lang=tr')->assertOk();
        $tr->assertSee('href="' . url('/tr/blog/colosseum-tickets-tr') . '"', false);
        $tr->assertSee('Kolezyum biletleri');
        // Almancası yok (sayfası noindex): İngilizce yazıya, İngilizce başlıkla
        $de = $this->get('/embed/guide/colosseum-tickets?lang=de')->assertOk();
        $de->assertSee('href="' . url('/en/blog/colosseum-tickets') . '"', false);
        $de->assertDontSee('href="' . url('/de/blog/'), false);
        $de->assertSee('Colosseum tickets: the complete guide');

        $blog = Blog::find(1);
        $this->assertSame(url('/tr/blog/colosseum-tickets-tr'), Embed::postUrl($blog, 'tr'));
        $this->assertSame(url('/en/blog/colosseum-tickets'), Embed::postUrl($blog, 'ja'));
        $this->assertSame('Colosseum tickets: the complete guide', Embed::postTitle($blog, 'ja'));
    }

    public function test_city_guides_lists_only_the_citys_own_live_posts_and_links_to_city_list(): void
    {
        $response = $this->get('/embed/city-guides/rome?lang=tr')->assertOk();

        $response->assertSee('href="' . url('/tr/blog/colosseum-tickets-tr') . '"', false);
        $response->assertSee('href="' . url('/en/blog/vatican-museums-guide') . '"', false);
        $response->assertDontSee('packing-list');
        $response->assertDontSee('draft-without-cover');
        // altta ve "Powered by"da şehrin rehber listesi (Google'a açık sayfa)
        $response->assertSee('href="' . url('/tr/blog/city/rome') . '"', false);
    }

    public function test_things_to_do_shows_rating_but_never_prices_or_partner_links(): void
    {
        $response = $this->get('/embed/things-to-do/rome?lang=en')->assertOk();

        $response->assertSee('href="' . url('/en/activities/colosseum-tour') . '"', false);
        $response->assertSee('href="' . url('/en/activities/city/rome') . '"', false);
        $response->assertDontSee('Hidden product');
        $response->assertDontSee('partner.example', false);
        // yalnızca onaylı yorumlar: (5 + 4) / 2
        $response->assertSee('★ 4.5 · 2 reviews');
    }

    public function test_activity_card_links_to_our_page(): void
    {
        $response = $this->get('/embed/activity/colosseum-tour?lang=ja')->assertOk();

        // Japoncası yok: İngilizce sayfaya
        $response->assertSee('href="' . url('/en/activities/colosseum-tour') . '"', false);
        $response->assertSee('3 hours');
        $response->assertDontSee('partner.example', false);
        $this->assertSame(url('/en/activities/colosseum-tour'), Embed::activityUrl(Activity::find(1), 'ja'));
    }

    public function test_arabic_content_embed_is_rtl(): void
    {
        $this->get('/embed/things-to-do/rome?lang=ar')->assertOk()->assertSee('dir="rtl"', false);
    }

    public function test_box_config_for_content_types(): void
    {
        app()->setLocale('tr');
        $config = Embed::box('guide', ['post' => ['colosseum-tickets', 'Kolezyum biletleri']], null, ['post' => ['colosseum-tickets' => url('/tr/blog/colosseum-tickets-tr')]]);

        $this->assertSame('post', $config['part']);
        $this->assertSame(':post', $config['anchor']);
        $this->assertSame(250, $config['height']);
        $this->assertSame(url('/tr/blog/colosseum-tickets-tr'), $config['links']->post['colosseum-tickets']);

        $todo = Embed::box('things-to-do', ['city' => ['rome', 'Roma']]);
        $this->assertSame('city', $todo['part']);
        $this->assertSame(':city turları ve aktiviteleri', $todo['anchor']);
    }
}
