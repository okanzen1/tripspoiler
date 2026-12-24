<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Support\InternalLinks;
use App\Support\RelatedPosts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * İç bağlantı ağı (2026-12-25): yazıda geçen yerler, aynı yerden bahseden yazılar, tarihçe komşu yazılar, şehrin ana
 * sayfa bağlantıları, kısa bağlantı kutuları ve seo:link-graph. Gizli / yayında olmayan içeriğe ve sayfanın kendisine
 * bağlantı verilmez. Veritabanı: bellekte SQLite, yalnızca gereken sütunlarla kurulan küçük tablolar.
 */
class InternalLinksTest extends TestCase
{
    /** @var array<string, int> */
    private array $id = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-25 12:00:00');
        $this->schema();
        $this->seedData();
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
        Schema::create('activity_attraction', function (Blueprint $t) {
            $t->foreignId('activity_id');
            $t->foreignId('attraction_id');
        });
        Schema::create('blogs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('city_id')->nullable();
            $t->string('kind')->default('guide');
            $t->text('title');
            $t->string('slug');
            $t->text('slugs')->nullable();
            $t->text('excerpt')->nullable();
            $t->text('content')->nullable();
            $t->text('tags')->nullable();
            $t->string('cover_path')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        Schema::create('blog_city', function (Blueprint $t) {
            $t->foreignId('blog_id');
            $t->foreignId('city_id');
        });
        Schema::create('activity_blog', function (Blueprint $t) {
            $t->foreignId('activity_id');
            $t->foreignId('blog_id');
            $t->unsignedInteger('sort_order')->default(0);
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
            $t->string('icon')->default('book');
            $t->unsignedInteger('sort_order')->default(0);
            $t->boolean('active')->default(true);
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
    }

    private function seedData(): void
    {
        $it = DB::table('countries')->insertGetId(['code' => 'IT', 'name' => 'Italy', 'slug' => 'italy', 'active' => true]);
        $xx = DB::table('countries')->insertGetId(['code' => 'XX', 'name' => 'Hidden', 'slug' => 'hidden', 'active' => false]);
        $this->id['rome'] = DB::table('cities')->insertGetId(['country_id' => $it, 'name' => 'Rome', 'slug' => 'rome', 'population' => 3000, 'active' => true]);
        $this->id['milan'] = DB::table('cities')->insertGetId(['country_id' => $it, 'name' => 'Milan', 'slug' => 'milan', 'population' => 2000, 'active' => true]);
        $this->id['ghost'] = DB::table('cities')->insertGetId(['country_id' => $xx, 'name' => 'Ghost', 'slug' => 'ghost', 'population' => 9000, 'active' => true]);

        // rehber: Roma'da yazılmış bir alan (şehir seçicide ve ana sayfa şeridinde görünür)
        $topic = DB::table('city_guide_topics')->insertGetId(['key' => 'overview', 'name' => json_encode(['en' => 'Overview'])]);
        DB::table('city_guide_sections')->insert(['city_id' => $this->id['rome'], 'topic_id' => $topic, 'title' => json_encode(['en' => 'Rome overview']), 'content' => json_encode(['en' => '<p>Rome is old.</p>'])]);

        $place = fn (string $city, string $name, ?string $image = 'p.webp', bool $active = true) => DB::table('attractions')->insertGetId([
            'city_id' => $this->id[$city], 'slug' => \Illuminate\Support\Str::slug($name), 'name' => json_encode(['en' => $name]),
            'image_path' => $image, 'active' => $active, 'updated_at' => now(),
        ]);
        $this->id['colosseum'] = $place('rome', 'Colosseum');
        $this->id['forum'] = $place('rome', 'Roman Forum');
        $this->id['pantheon'] = $place('rome', 'Pantheon', null);           // resimsiz: sitede yok
        $this->id['trevi'] = $place('rome', 'Trevi Fountain', 'p.webp', false); // pasif
        $this->id['duomo'] = $place('milan', 'Duomo di Milano');
        $this->id['ghostplace'] = $place('ghost', 'Ghost Castle');           // ülkesi kapalı

        $activity = function (string $city, string $slug, string $type = 'product', bool $image = true, array $places = []) {
            $id = DB::table('activities')->insertGetId(['city_id' => $this->id[$city], 'name' => json_encode(['en' => ucwords(str_replace('-', ' ', $slug))]), 'slug' => $slug, 'type' => $type, 'active' => true]);
            if ($image) {
                DB::table('activity_images')->insert(['activity_id' => $id, 'path' => 'a.webp']);
            }
            foreach ($places as $p) {
                DB::table('activity_attraction')->insert(['activity_id' => $id, 'attraction_id' => $this->id[$p]]);
            }

            return $id;
        };
        $this->id['ticket'] = $activity('rome', 'colosseum-ticket', 'product', true, ['colosseum']);
        $this->id['pass'] = $activity('rome', 'rome-pass', 'pass', true, ['colosseum', 'forum']);
        $this->id['hiddenact'] = $activity('rome', 'hidden-tour', 'product', false);
        $this->id['milanact'] = $activity('milan', 'milan-tour');

        $post = function (string $key, ?string $city, string $title, string $body, array $extra = []) {
            $id = DB::table('blogs')->insertGetId(array_merge([
                'city_id' => $city ? $this->id[$city] : null, 'kind' => 'guide', 'title' => json_encode(['en' => $title]), 'slug' => \Illuminate\Support\Str::slug($title),
                'content' => json_encode(['en' => $body]), 'cover_path' => 'c.webp', 'active' => true, 'published_at' => now()->subDays(count($this->id)), 'updated_at' => now(),
            ], $extra));
            if ($city) {
                DB::table('blog_city')->insert(['blog_id' => $id, 'city_id' => $this->id[$city]]);
            }
            $this->id[$key] = $id;
        };
        $post('p1', 'rome', 'Colosseum guide', '<p>The Colosseum and the Roman Forum share one ticket.</p>');
        $post('p2', 'rome', 'Colosseum at night', '<p>See the Colosseum lit up.</p>');
        $post('p3', 'rome', 'Forum tips', '<h2>Tips</h2><p>The Roman Forum is huge.</p>');
        $post('p4', 'rome', 'Rome food', '<p>Pasta and pizza.</p>');
        $post('draft', 'rome', 'Colosseum draft', '<p>Colosseum</p>', ['active' => false]);
        $post('future', 'rome', 'Colosseum future', '<p>Colosseum</p>', ['published_at' => now()->addDays(3)]);
        $post('nocover', 'rome', 'Colosseum no cover', '<p>Colosseum</p>', ['cover_path' => null]);
        $post('p8', 'rome', 'Pantheon dome', '<p>The Pantheon has a dome.</p>');
        $post('m1', 'milan', 'Duomo di Milano roof', '<p>Climb the Duomo di Milano.</p>');
        $post('n1', 'rome', 'Colosseum news', '<p>New Colosseum hours.</p>', ['kind' => 'news']);
        DB::table('activity_blog')->insert(['activity_id' => $this->id['ticket'], 'blog_id' => $this->id['p4']]);
    }

    private function blog(string $key): Blog
    {
        return Blog::findOrFail($this->id[$key]);
    }

    // --- Yazıda geçen yerler -------------------------------------------------------------------------------

    public function test_mention_index_finds_visible_places_in_text_order_and_skips_hidden_content(): void
    {
        $index = RelatedPosts::mentionIndex($this->id['rome']);

        $this->assertSame([$this->id['colosseum'], $this->id['forum']], $index[$this->id['p1']]);
        $this->assertSame([$this->id['colosseum']], $index[$this->id['p2']]);
        $this->assertSame([$this->id['forum']], $index[$this->id['p3']]);
        $this->assertArrayNotHasKey($this->id['p4'], $index);   // yer adı yok
        $this->assertArrayNotHasKey($this->id['p8'], $index);   // Pantheon resimsiz: sitede yok
        foreach (['draft', 'future', 'nocover'] as $hidden) {
            $this->assertArrayNotHasKey($this->id[$hidden], $index, $hidden);
        }
    }

    public function test_places_in_post_and_posts_sharing_places(): void
    {
        $p1 = $this->blog('p1');
        $places = RelatedPosts::placesIn($p1);
        $this->assertSame([$this->id['colosseum'], $this->id['forum']], $places->pluck('id')->all());

        // ana yerden (Colosseum) bahseden önce; kendisi, taslak, ileri tarihli, kapaksız ve haber yok
        $shared = RelatedPosts::sharingPlaces($p1, $places);
        $this->assertSame([$this->id['p2'], $this->id['p3']], $shared->pluck('id')->all());
    }

    public function test_about_place_lists_published_posts_only_and_never_hidden_places(): void
    {
        $about = RelatedPosts::aboutPlace(Attraction::findOrFail($this->id['colosseum']))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$this->id['p1'], $this->id['p2'], $this->id['n1']], $about);

        $this->assertSame([], RelatedPosts::aboutPlace(Attraction::findOrFail($this->id['pantheon']))->all());
    }

    public function test_post_explore_heading_place_only_when_every_post_mentions_it(): void
    {
        // p1: Colosseum + Forum; p3 yalnızca Forum'dan bahsediyor → genel başlık
        $this->assertNull(InternalLinks::postExplore($this->blog('p1'))['aboutPlace']);

        $explore = InternalLinks::postExplore($this->blog('p2'));
        $this->assertSame($this->id['colosseum'], $explore['aboutPlace']?->id);
        $this->assertSame([$this->id['p1']], $explore['about']->pluck('id')->all());
    }

    public function test_post_explore_never_links_the_post_itself_or_hidden_posts(): void
    {
        foreach (['p1', 'p2', 'p3', 'p4', 'p8', 'm1', 'n1'] as $key) {
            $explore = InternalLinks::postExplore($this->blog($key));
            $ids = [...$explore['about']->pluck('id'), ...$explore['related']->pluck('id')];
            $this->assertNotContains($this->id[$key], $ids, $key);
            foreach (['draft', 'future', 'nocover'] as $hidden) {
                $this->assertNotContains($this->id[$hidden], $ids, "{$key} → {$hidden}");
            }
            $this->assertSame(count($ids), count(array_unique($ids)), $key); // kartlar ile liste aynı yazıyı tekrar etmez
        }
    }

    public function test_city_links_are_empty_for_a_hidden_city(): void
    {
        DB::table('cities')->where('id', $this->id['rome'])->update(['active' => false]);
        $this->assertSame([], InternalLinks::cityLinks(City::findOrFail($this->id['rome'])));
    }

    public function test_neighbours_are_closest_posts_of_the_city_without_self_or_already_linked(): void
    {
        $p2 = $this->blog('p2');
        $ids = RelatedPosts::neighbours($p2, 3)->pluck('id')->all();
        // yayın sırası (yeniden eskiye): p1, p2, p3, p4, p8 → p2'nin komşuları: bir sonraki (daha eski) p3, bir önceki p1, sonra p4
        $this->assertSame([$this->id['p3'], $this->id['p1'], $this->id['p4']], $ids);

        $ids = RelatedPosts::neighbours($p2, 3, [$this->id['p1']])->pluck('id')->all();
        $this->assertNotContains($this->id['p1'], $ids);
        $this->assertNotContains($this->id['p2'], $ids);
        $this->assertNotContains($this->id['n1'], $ids); // haber rehber listesine girmez
        foreach (['draft', 'future', 'nocover'] as $hidden) {
            $this->assertNotContains($this->id[$hidden], $ids);
        }
    }

    public function test_activity_posts_prefer_linked_then_posts_about_its_places(): void
    {
        $ticket = \App\Models\Activity::findOrFail($this->id['ticket']);
        $ids = RelatedPosts::forActivity($ticket)->pluck('id')->all();
        $this->assertSame($this->id['p4'], $ids[0]);                     // panelde bağlı yazı
        $this->assertEqualsCanonicalizing([$this->id['p1'], $this->id['p2']], array_slice($ids, 1)); // Colosseum yazıları
    }

    public function test_place_cards_and_more(): void
    {
        $posts = RelatedPosts::forPlace(Attraction::findOrFail($this->id['forum']), [$this->id['pass']]);
        $cards = $posts['cards']->pluck('id')->all();
        $this->assertCount(3, $cards);
        // Forum'dan bahsedenler (başlığında "Roman Forum" geçen yok: en yeni önce), sonra pass'e bağlı / şehrin yazısı
        $this->assertSame([$this->id['p1'], $this->id['p3']], array_slice($cards, 0, 2));
        $this->assertFalse($posts['aboutTitle']);
        $this->assertTrue($posts['more']->isEmpty());
    }

    // --- Şehrin ana sayfaları ve kutular -------------------------------------------------------------------

    public function test_city_links_skip_missing_pages(): void
    {
        $rome = City::findOrFail($this->id['rome']);
        $this->assertSame([
            route('cities.show', ['slug' => 'rome']),
            InternalLinks::activitiesUrl($rome),
            route('blog.city', ['city' => 'rome']),
        ], array_column(InternalLinks::cityLinks($rome), 0));

        // görünür aktivitesi ve kendi yazısı olmayan şehir: yalnızca şehir sayfası
        DB::table('activity_images')->where('activity_id', $this->id['milanact'])->delete();
        DB::table('blogs')->where('id', $this->id['m1'])->update(['active' => false]);
        \Illuminate\Support\Once::flush(); // yeni istek gibi
        $this->assertSame([route('cities.show', ['slug' => 'milan'])], array_column(InternalLinks::cityLinks(City::findOrFail($this->id['milan'])), 0));
    }

    public function test_hub_cities_are_cities_with_guide_places_or_activities(): void
    {
        $ids = InternalLinks::hubCityIds();
        $this->assertContains($this->id['rome'], $ids);
        $this->assertContains($this->id['milan'], $ids);
        $this->assertNotContains($this->id['ghost'], $ids); // ülkesi kapalı
    }

    public function test_city_explore_lists_visible_activities_and_own_posts(): void
    {
        $explore = InternalLinks::cityExplore(City::findOrFail($this->id['rome']));
        $this->assertEqualsCanonicalizing([$this->id['ticket'], $this->id['pass']], $explore['activities']->pluck('id')->all());
        $this->assertSame(2, $explore['activitiesTotal']);
        $this->assertNotContains($this->id['n1'], $explore['posts']->pluck('id')->all());
        $this->assertNotContains($this->id['m1'], $explore['posts']->pluck('id')->all());
        foreach (['draft', 'future', 'nocover'] as $hidden) {
            $this->assertNotContains($this->id[$hidden], $explore['posts']->pluck('id')->all());
        }
        // Gezilecek yerler bölümü açık (varsayılan): yerler kutuda tekrar edilmez
        $this->assertTrue($explore['places']->isEmpty());
    }

    public function test_blog_directory_lists_cities_with_own_guides(): void
    {
        $this->assertSame(['milan', 'rome'], InternalLinks::blogCities()->pluck('slug')->all());
    }

    public function test_link_groups_partial_renders_links_and_hides_empty_groups(): void
    {
        $html = view('partials.link-groups', ['title' => 'Keep exploring', 'groups' => [
            ['links' => [['https://x.test/a', 'A & B']]],
            ['label' => 'Empty', 'links' => []],
            ['label' => 'Posts', 'list' => true, 'links' => [['https://x.test/p', 'Post']], 'more' => ['https://x.test/all', 'See all (5)']],
        ]])->render();

        $this->assertStringContainsString('href="https://x.test/a"', $html);
        $this->assertStringContainsString('A &amp; B', $html);
        $this->assertStringContainsString('href="https://x.test/all"', $html);
        $this->assertStringNotContainsString('Empty', $html);
        $this->assertSame('', trim(view('partials.link-groups', ['title' => 'X', 'groups' => [['links' => []]]])->render()));
    }

    public function test_related_posts_partial_links_city_blog_list_and_more(): void
    {
        $rome = City::findOrFail($this->id['rome']);
        $html = view('partials.related-posts', [
            'posts' => Blog::whereKey([$this->id['p1']])->get(),
            'city' => $rome,
            'title' => 'Guides about Colosseum',
            'more' => Blog::whereKey([$this->id['p2']])->get(),
        ])->render();

        $this->assertStringContainsString('Guides about Colosseum', $html);
        $this->assertStringContainsString('href="' . route('blog.city', ['city' => 'rome']) . '"', $html);
        $this->assertStringContainsString('href="' . route('blog.show', 'colosseum-guide') . '"', $html);
        $this->assertStringContainsString('href="' . route('blog.show', 'colosseum-at-night') . '"', $html);
    }

    // --- seo:link-graph ------------------------------------------------------------------------------------

    public function test_link_graph_reaches_every_visible_page_within_three_clicks(): void
    {
        $this->assertSame(0, Artisan::call('seo:link-graph', ['--show' => 0, '--csv' => 'link-graph-test.csv']));
        $file = storage_path('app/link-graph-test.csv');
        $rows = array_map('str_getcsv', array_slice(file($file, FILE_IGNORE_NEW_LINES), 1));
        @unlink($file);
        $byUrl = [];
        foreach ($rows as [$type, $id, $url, $sitemap, $in, $depth, $flags]) {
            $byUrl[parse_url($url, PHP_URL_PATH)] = compact('type', 'sitemap', 'in', 'depth', 'flags');
        }

        // gizli içerik haritada yok
        foreach (['/en/blog/colosseum-draft', '/en/blog/colosseum-future', '/en/attractions/pantheon', '/en/attractions/trevi-fountain', '/en/attractions/ghost-castle', '/en/activities/hidden-tour'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $byUrl, $hidden);
        }
        // görünür her içerik: bağlantı alıyor ve en fazla 3 tık
        foreach (['/en/blog/colosseum-guide', '/en/blog/rome-food', '/en/blog/pantheon-dome', '/en/blog/duomo-di-milano-roof', '/en/blog/colosseum-news',
            '/en/attractions/colosseum', '/en/attractions/roman-forum', '/en/attractions/duomo-di-milano',
            '/en/activities/colosseum-ticket', '/en/activities/rome-pass', '/en/activities/milan-tour', '/en/cities/rome', '/en/cities/milan', '/en/blog/city/rome'] as $page) {
            $this->assertArrayHasKey($page, $byUrl, $page);
            $this->assertGreaterThan(0, (int) $byUrl[$page]['in'], $page);
            $this->assertNotSame('', $byUrl[$page]['depth'], $page);
            $this->assertLessThanOrEqual(3, (int) $byUrl[$page]['depth'], $page);
            $this->assertSame('', $byUrl[$page]['flags'], $page);
        }
    }
}
