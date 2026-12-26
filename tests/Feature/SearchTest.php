<?php

namespace Tests\Feature;

use App\Http\Middleware\PageCache;
use App\Support\HomeSections;
use App\Support\SearchIndex;
use App\Support\SiteSections;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Tests\TestCase;

/** Site araması (SearchIndex, TravelSearch), ana sayfadaki "şehir şehir oteller" ve yan düğmelerdeki Oteller */
class SearchTest extends TestCase
{
    private const LOCALES = ['en', 'tr', 'de', 'es', 'fr', 'it', 'pt', 'ru', 'ar', 'ja', 'ko', 'zh'];

    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=en');
        parent::setUp();
        Cache::flush();
        PageCache::$background = null;
        (new \ReflectionProperty(SiteSections::class, 'disabled'))->setValue(null, null);

        $table = function (string $name, array $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $column) {
                    str_ends_with($column, '_id') ? $t->integer($column)->nullable() : $t->text($column)->nullable();
                }
                $t->boolean('active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->timestamps();
            });
        };
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        $table('countries', ['name', 'code']);
        $table('cities', ['country_id', 'name', 'slug', 'population']);
        $table('attractions', ['city_id', 'slug', 'name', 'summary', 'content', 'image_path']);
        $table('activities', ['city_id', 'slug', 'slugs', 'name', 'type', 'is_popular', 'audio_guide', 'description', 'meta_description']);
        $table('activity_images', ['activity_id', 'path']);
        $table('activity_attraction', ['activity_id', 'attraction_id']);
        $table('blogs', ['city_id', 'slug', 'slugs', 'title', 'excerpt', 'content', 'tags', 'cover_path', 'published_at', 'kind']);
        $table('blog_city', ['blog_id', 'city_id']);
        $table('city_guide_topics', ['key', 'name', 'icon']);
        $table('city_guide_sections', ['city_id', 'topic_id', 'title', 'content', 'image_path']);
        $table('page_banners', ['page_key', 'city_id', 'image', 'image_mobile', 'focus']);
        $table('partners', ['slug', 'name', 'types', 'hotel_url']);
        $table('campaigns', ['name', 'partner_id', 'starts_at', 'ends_at']);

        DB::table('countries')->insert([['id' => 1, 'name' => 'Italy', 'code' => 'IT'], ['id' => 2, 'name' => 'France', 'code' => 'FR'], ['id' => 3, 'name' => 'Russia', 'code' => 'RU']]);
        foreach ([[1, 'Rome', 'rome', 1], [2, 'Paris', 'paris', 2], [3, 'La Spezia', 'la-spezia', 1], [4, 'Moscow', 'moscow', 3]] as $i => [$id, $name, $slug, $country]) {
            DB::table('cities')->insert(['id' => $id, 'name' => $name, 'slug' => $slug, 'country_id' => $country, 'population' => 9 - $i]);
        }
        DB::table('cities')->insert(['id' => 9, 'name' => 'Hiddenville', 'slug' => 'hiddenville', 'country_id' => 1, 'population' => 99, 'active' => false]);
        DB::table('city_guide_topics')->insert(['id' => 1, 'key' => 'stay', 'name' => '{"en":"Where to stay"}']);
        foreach ([1, 2] as $city) {
            DB::table('city_guide_sections')->insert(['city_id' => $city, 'topic_id' => 1, 'title' => '{"en":"Areas"}', 'content' => '{"en":"<p>Long enough text about the areas.</p>"}']);
        }
        DB::table('page_banners')->insert([['page_key' => 'cities', 'city_id' => 1, 'image' => 'hero/rome.webp'], ['page_key' => 'activities', 'city_id' => 1, 'image' => 'hero/other.webp'],
            ['page_key' => 'activities', 'city_id' => 2, 'image' => 'hero/paris.webp'], ['page_key' => 'cities', 'city_id' => 9, 'image' => 'hero/hidden.webp']]);
        DB::table('activities')->insert(['id' => 1, 'city_id' => 1, 'slug' => 'colosseum', 'name' => '{"en":"Colosseum Ticket"}', 'type' => 'product', 'meta_description' => '{"en":"See it"}']);
        DB::table('activity_images')->insert(['activity_id' => 1, 'path' => 'activities/a.webp']);
        $this->set('page_cache_version', uniqid('a')); // rehberli şehir listesi sürümle hatırlanır (CityController::guideCityIds)
        $this->addPost(1, 'Where to Stay in Paris: Best Areas', 2);
        $this->addPost(2, 'Hotel des Invalides Guide', 2);
    }

    protected function tearDown(): void
    {
        putenv('ROUTING_LOCALE');
        PageCache::$background = null;
        (new \ReflectionProperty(SiteSections::class, 'disabled'))->setValue(null, null);
        parent::tearDown();
    }

    private function addPost(int $id, string $title, int $city): void
    {
        DB::table('blogs')->insert(['id' => $id, 'city_id' => $city, 'slug' => 'post-' . $id, 'title' => json_encode(['en' => $title]), 'excerpt' => '{"en":"x"}', 'cover_path' => 'blogs/b.webp',
            'published_at' => '2026-01-01 00:00:00', 'kind' => 'guide', 'updated_at' => '2026-01-01 00:00:0' . $id]);
    }

    private function set(string $key, ?string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value]);
        Once::flush();
    }

    private function openHotels(string $active = '1'): void
    {
        DB::table('partners')->updateOrInsert(['id' => 1], ['slug' => 'stay22', 'name' => 'Stay22', 'types' => '["hotel"]', 'hotel_url' => 'https://www.stay22.com/go?address={city}']);
        $this->set('travel_hotel_active', $active);
    }

    /** Yeni istek gibi: istek boyunca saklananlar unutulur, dizin önbellekten okunur */
    private function ask(string $query): array
    {
        Once::flush();
        foreach (self::LOCALES as $locale) {
            $this->app->forgetInstance('search-index.' . $locale);
        }

        return $this->getJson('/en/search?q=' . urlencode($query))->assertOk()->json();
    }

    private function hotels(string $query): array
    {
        return array_values(array_map(fn ($item) => parse_url($item['url'], PHP_URL_PATH), array_filter($this->ask($query)['search'], fn ($item) => $item['type'] === 'hotel')));
    }

    public function test_hotel_searches_find_the_city_hotel_page_in_every_language(): void
    {
        $this->openHotels();
        $rome = ['/en/hotels/city/rome'];
        $paris = ['/en/hotels/city/paris'];
        foreach (['roma otel', 'otel roma', 'hotels rome', 'best hotels in Rome city center 2026', 'Roma\'da nerede kalınır', 'romada otel', 'Hotels in Rom', 'wo übernachten in Rom', 'hoteles en Roma',
            'dónde dormir en Roma', 'hôtel Rome', 'où dormir à Rome', 'alberghi a Roma', 'dove dormire a Roma', 'hotéis em Roma', 'onde ficar em Roma', 'отели в риме', 'где остановиться в Риме',
            'فنادق في روما', 'ローマ ホテル', 'ローマのホテル', '罗马酒店', '로마 호텔', 'hotels in romme'] as $query) {
            $this->assertSame($rome, $this->hotels($query), $query);
        }
        foreach (['where to stay in Paris', 'pariste otel', 'accommodation paris', 'отели в париже', '巴黎住宿'] as $query) {
            $this->assertSame($paris, $this->hotels($query), $query);
        }
        $this->assertSame(['/en/hotels/city/moscow'], $this->hotels('moscow otel')); // rehberi olmayan şehir de
        $this->assertSame(['/en/hotels/city/rome', '/en/hotels/city/la-spezia'], $this->hotels('hotels in italy'));
        foreach (['hotel', 'otel', 'Oteller', 'ホテル', '酒店', 'where to stay'] as $query) {
            $this->assertSame(['/en/hotels'], $this->hotels($query), $query);
        }

        $first = $this->ask('where to stay in Paris');
        $this->assertSame(['hotel', 'Hotels in Paris', 'France'], [$first['search'][0]['type'], $first['search'][0]['name'], $first['search'][0]['subtitle']]);
        $this->assertStringContainsString('hero/paris-sm.webp', $first['search'][0]['image']);
        $this->assertContains('blog', array_column($first['search'], 'type')); // yazı yine listede
        $this->assertFalse($first['partial']);

        // tam sonuç sayfası: otel sekmesi, en başta otel sayfası
        $page = app(\App\Http\Controllers\SearchController::class)->results(\Illuminate\Http\Request::create('/en/search/results', 'GET', ['q' => 'hotels rome']))->getData();
        $this->assertSame(1, $page['counts']['hotel']);
        $this->assertStringEndsWith('/en/hotels/city/rome', $page['items'][0]['url']);
    }

    public function test_result_icons_are_not_pink(): void
    {
        foreach (['js/search-modal.js', 'views/search/results.blade.php', 'views/components/search-modal.blade.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('~bg-\[#C62E2E\]/|F3D6D1|bg-(red|pink|rose)-~', file_get_contents(resource_path($file)), $file);
        }
    }

    public function test_other_searches_do_not_change(): void
    {
        $queries = ['colosseum', 'invalides', 'hotel des invalides', 'hotel hiddenville', 'hotel xqzw', 'italy'];
        $before = array_map(fn ($query) => $this->ask($query), $queries);
        $this->assertSame([], $this->hotels('roma otel')); // otel kapalı
        $this->openHotels();
        $this->assertSame($before, array_map(fn ($query) => $this->ask($query), $queries));
    }

    /** Yalnızca şehir adı: önce şehir rehberi, hemen altında o şehrin otelleri */
    public function test_city_name_alone_also_gives_its_hotel_page(): void
    {
        $before = $this->ask('rome');
        $this->assertSame(['city', 'activity'], array_column($before['search'], 'type'));
        $this->assertStringContainsString('hero/rome-sm.webp', $before['search'][0]['image']); // şehrin kendi resmi
        $this->openHotels();
        $after = $this->ask('rome');
        $this->assertSame(['city', 'hotel', 'activity'], array_column($after['search'], 'type'));
        $this->assertSame('Hotels in Rome', $after['search'][1]['name']);
        $this->assertSame($before['total'] + 1, $after['total']);
        $this->assertSame(['/en/hotels/city/paris'], $this->hotels('paris'));
        $this->assertSame([], $this->hotels('italy')); // ülke adı: birden çok şehir
    }

    /** Arama penceresi boşken: şehirlerin altında Oteller; panelden kapalıysa yok */
    public function test_empty_search_window_suggests_hotels(): void
    {
        $render = function () {
            Once::flush();
            (new \ReflectionProperty(\App\View\Components\SearchModal::class, 'suggestions'))->setValue(null, null);

            return Blade::render('<x-search-modal hero />');
        };
        $this->assertStringNotContainsString('/hotels/city/', $render());
        $this->openHotels();
        $this->assertStringContainsString('/en/hotels/city/rome', $render());
        $this->assertStringContainsString('sug.hotels', file_get_contents(resource_path('js/search-modal.js')));
        foreach (self::LOCALES as $locale) {
            $texts = require lang_path("{$locale}/search-modal.php");
            foreach (['placeholder_bar', 'placeholder_input'] as $key) {
                $this->assertMatchesRegularExpression('~otel|hotel|hôtel|hoté|отел|فندق|ホテル|호텔|酒店~iu', mb_substr($texts[$key], 0, 32), "$locale $key");
            }
        }
    }

    public function test_search_needs_no_session_and_can_be_kept_by_the_browser(): void
    {
        $response = $this->getJson('/en/search?q=rome')->assertOk();
        $this->assertSame([], $response->headers->getCookies());
        $this->assertStringContainsString('max-age=300', $response->headers->get('Cache-Control'));
        $this->getJson('/en/search?q[]=rome')->assertOk()->assertJson(['total' => 0]);
    }

    public function test_index_is_refreshed_after_the_answer_and_only_when_content_changed(): void
    {
        $this->assertSame(1, $this->ask('colosseum')['total']);
        PageCache::$background = true; // canlıdaki gibi: cevap erken kapatılabiliyor
        $this->travel(10)->minutes();

        // aramayı ilgilendirmeyen değişiklik: yeniden hazırlanmaz
        $this->set('page_cache_version', uniqid('b'));
        $this->assertTrue(SearchIndex::isStale('en'));
        $this->assertFalse(SearchIndex::refresh('en'));
        $this->assertFalse(SearchIndex::isStale('en'));

        // yeni yazı: o anki arama beklemeden eski dizinle, sonraki yenisiyle cevaplanır
        $this->addPost(3, 'Zanzibar Diaries', 1);
        $this->set('page_cache_version', uniqid('c'));
        $this->travel(10)->minutes();
        $this->assertSame(0, $this->ask('zanzibar')['total']);
        $this->assertSame(1, $this->ask('zanzibar')['total']);

        $this->artisan('search:index', ['--pause' => 0])->assertSuccessful();
        foreach (self::LOCALES as $locale) {
            $this->assertFalse(SearchIndex::isStale($locale), $locale);
        }
    }

    public function test_home_section_order_and_switch(): void
    {
        $this->assertSame('hotels', HomeSections::order()[array_search('popular', HomeSections::order()) + 1]);
        // sıra oteller eklenmeden önce kaydedilmiş: popülerin hemen arkasında, ötekilerin yeri aynı
        $this->set('site_settings_order', 'steps,intro-texts,popular,blog,faq,features,city-entry-texts,social-texts,reviews-texts');
        $this->assertSame(['steps', 'intro', 'popular', 'hotels', 'blog', 'faq', 'features', 'city_entry', 'social', 'reviews'], HomeSections::order());
        $this->set('site_settings_order', 'hotels,steps,popular,blog');
        $this->assertSame(['hotels', 'steps', 'popular', 'blog'], array_slice(HomeSections::order(), 0, 4));
        $this->set('sections_disabled', 'home_hotels');
        (new \ReflectionProperty(SiteSections::class, 'disabled'))->setValue(null, null); // istek boyunca saklanır
        $this->assertNotContains('hotels', HomeSections::order());
    }

    public function test_home_section_and_side_buttons_only_when_hotels_are_open(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests(); // ortağa istek yok
        $render = function () {
            Once::flush();

            return [Blade::render('<x-travel-cities />'), view('partials.side-dock')->render(), Blade::render('<x-section-nav page="home" :keys="[\'popular\', \'hotels\']" />')];
        };
        $this->openHotels('0');
        foreach ($render() as $html) {
            $this->assertStringNotContainsString('/hotels', $html);
        }

        $this->openHotels();
        [$home, $dock, $menu] = $render();
        $this->assertStringContainsString('/en/hotels/city/rome"', $home);
        $this->assertStringContainsString('/en/hotels/city/paris"', $home);
        $this->assertStringNotContainsString('la-spezia', $home); // resmi yok
        $this->assertStringNotContainsString('hiddenville', $home);
        $this->assertStringNotContainsString('stay22', $home);
        $this->assertStringContainsString("tsNavIcons['dock:hotels.*']", $dock);
        $this->assertStringContainsString('page:hotels.*', $menu);
        $icons = file_get_contents(resource_path('js/section-nav-icons.js'));
        foreach (['"hotels"', '"dock:hotels.*"', '"page:hotels.*"'] as $icon) {
            $this->assertStringContainsString($icon . ':', $icons);
        }
    }

    public function test_texts_exist_in_every_language(): void
    {
        $keys = array_keys((require lang_path('en/travel.php'))['hotel']);
        foreach (self::LOCALES as $locale) {
            $texts = (require lang_path("{$locale}/travel.php"))['hotel'];
            $this->assertSame($keys, array_keys($texts), $locale);
            $this->assertNotContains('', $texts, $locale);
        }
    }
}
