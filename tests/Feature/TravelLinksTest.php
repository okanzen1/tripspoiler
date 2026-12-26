<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Blog;
use App\Support\TravelLinks;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Otel ortaklığı (App\Support\TravelLinks): kapalıyken hiçbir yerde yok; açıkken şehir şehir bağlantı ve tıklama kaydı */
class TravelLinksTest extends TestCase
{
    private const LOCALES = ['en', 'tr', 'de', 'es', 'fr', 'it', 'pt', 'ru', 'ar', 'ja', 'ko', 'zh'];

    private ?string $stubs = null;

    protected function setUp(): void
    {
        // Dil önekli adresler uygulama açılırken bir kez kurulur: testte /en/hotels… olsun
        putenv('ROUTING_LOCALE=en');
        parent::setUp();
        Cache::flush();
        Cache::store('file')->flush();
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('countries', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code')->nullable();
            $t->boolean('active')->default(true);
        });
        Schema::create('cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id');
            $t->string('name');
            $t->string('slug');
            $t->decimal('latitude', 10, 6)->nullable();
            $t->decimal('longitude', 10, 6)->nullable();
            $t->integer('population')->default(0);
            $t->boolean('active')->default(true);
        });
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            foreach (['slug', 'name', 'website', 'types', 'hotel_url', 'hotel_key', 'car_url'] as $column) {
                $t->text($column)->nullable();
            }
            $t->boolean('active')->default(true);
            $t->integer('sort_order')->default(0);
        });
        foreach (['activities', 'partner_links'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                foreach (['slug', 'website', 'affiliate_url', 'url', 'partner_id', 'city_id'] as $column) {
                    $t->text($column)->nullable();
                }
            });
        }
        Schema::create('affiliate_clicks', function (Blueprint $t) {
            $t->id();
            foreach (['visitor_id', 'session_id', 'partner', 'path', 'page_type', 'target_url', 'ip', 'ip_hash', 'country', 'city', 'device', 'browser', 'os', 'locale', 'activity_id', 'city_id', 'created_at'] as $column) {
                $t->text($column)->nullable();
            }
        });
        DB::table('countries')->insert(['id' => 1, 'name' => 'Italy', 'code' => 'IT']);
        DB::table('cities')->insert([
            ['id' => 5, 'country_id' => 1, 'name' => 'Rome', 'slug' => 'rome', 'latitude' => 41.89, 'longitude' => 12.51],
            ['id' => 6, 'country_id' => 1, 'name' => 'La Spezia', 'slug' => 'la-spezia', 'latitude' => 44.1, 'longitude' => 9.82],
        ]);
    }

    protected function tearDown(): void
    {
        putenv('ROUTING_LOCALE');
        $this->stubs && \Illuminate\Support\Facades\File::deleteDirectory($this->stubs);
        parent::tearDown();
    }

    private function open(string $active = '1', string $url = 'https://www.stay22.com/go?aid=x&address={city},{country}&campaign={campaign}', ?string $key = null): void
    {
        DB::table('settings')->insert(['key' => 'travel_hotel_active', 'value' => $active]);
        DB::table('partners')->insert([
            ['id' => 90, 'slug' => 'kapali', 'name' => 'Kapalı', 'types' => '["hotel"]', 'hotel_url' => 'https://kapali.test/{city}', 'hotel_key' => null, 'active' => false],
            ['id' => 91, 'slug' => 'turcu', 'name' => 'Turcu', 'types' => '["activity"]', 'hotel_url' => 'https://turcu.test/{city}', 'hotel_key' => null, 'active' => true], // etiketi yok
            ['id' => 92, 'slug' => 'stay22', 'name' => 'Stay22', 'types' => '["hotel"]', 'hotel_url' => $url, 'hotel_key' => $key ? \Illuminate\Support\Facades\Crypt::encryptString($key) : null, 'active' => true],
        ]);
    }

    public function test_hidden_until_opened(): void
    {
        $this->open('0');
        $this->assertFalse(TravelLinks::available('hotel'));
        $this->assertSame('', trim(Blade::render('<x-hotel-box :city="$city" />', ['city' => City::find(5)])));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        app(\App\Http\Controllers\HotelController::class)->index();
    }


    public function test_address_must_be_https(): void
    {
        $this->open('1', 'javascript:alert(1)');
        $this->assertFalse(TravelLinks::available('hotel'));
    }

    public function test_city_link_is_encoded_and_uses_the_english_name(): void
    {
        $this->open();
        app()->setLocale('it');
        $this->assertSame('https://www.stay22.com/go?aid=x&address=Rome,Italy&campaign=rome_it', TravelLinks::url('hotel', City::find(5)));
        $this->assertSame('https://www.stay22.com/go?aid=x&address=La%20Spezia,Italy&campaign=la_spezia_it', TravelLinks::url('hotel', City::find(6)));

        $html = Blade::render('<x-hotel-box :city="$city" />', ['city' => City::find(5)]);
        // kutu ortağa değil bizim şehir otel sayfamıza gider: sıradan bağlantı (rel ve yeni sekme yok)
        $this->assertStringContainsString('href="' . route('hotels.city', ['city' => 'rome']) . '"', $html);
        $this->assertStringNotContainsString('stay22.com', $html);
        $this->assertStringNotContainsString('rel=', $html);
        $this->assertStringNotContainsString('target=', $html);
    }

    public function test_our_city_page_link_only_for_open_types_and_visible_cities(): void
    {
        $this->open();
        $this->assertSame(route('hotels.city', ['city' => 'la-spezia']), TravelLinks::page('hotel', City::find(6)));
        $this->assertNull(TravelLinks::page('car', City::find(6)));
        $this->assertNull(TravelLinks::page('hotel', null));
        $this->assertFalse(TravelLinks::available('car'));

        \Illuminate\Support\Once::flush();
        DB::table('cities')->where('id', 6)->update(['active' => false]);
        $this->assertNull(TravelLinks::page('hotel', City::find(6)));
        $this->assertSame('', trim(Blade::render('<x-hotel-box :city="$city" />', ['city' => City::find(6)])));

        \Illuminate\Support\Once::flush();
        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        $this->assertNull(TravelLinks::page('hotel', City::find(5)));
    }

    private function click(string $url, string $path): void
    {
        $this->withHeaders(['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'Accept-Language' => 'en-US,en;q=0.9', 'Origin' => config('app.url'), 'Sec-Fetch-Site' => 'same-origin'])
            ->post('/t/click', ['url' => $url, 'path' => $path])->assertNoContent();
    }

    public function test_click_type_is_saved_once_the_panel_column_exists(): void
    {
        $this->open();
        DB::table('partners')->insert(['id' => 1, 'slug' => 'gyg', 'website' => 'https://gyg.test']);
        DB::table('activities')->insert(['id' => 3, 'partner_id' => 1, 'city_id' => 5, 'affiliate_url' => 'https://gyg.test/colosseum']);
        $hotel = 'https://www.stay22.com/go?aid=x&address=Rome,Italy&campaign=rome_en';

        // sütun yokken tıklama yine sayılır
        $this->click($hotel, '/en/hotels/city/rome');
        $this->assertSame(1, DB::table('affiliate_clicks')->where('page_type', 'hotel')->count());

        Schema::table('affiliate_clicks', fn (Blueprint $t) => $t->string('type', 20)->nullable());
        Cache::forget('track:click-type-ready');
        \Illuminate\Support\Once::flush();
        $this->click($hotel, '/en/hotels/city/rome');
        $this->click('https://gyg.test/colosseum', '/en/activities/colosseum'); // ürünün linki
        $this->click('https://gyg.test/other', '/en/blog/x'); // yazıdaki partner linki
        $this->assertSame([null, 'hotel', 'activity', 'activity'], DB::table('affiliate_clicks')->orderBy('id')->pluck('type')->all());
        $this->assertSame(['hotel', 'hotel', 'activity', 'blog'], DB::table('affiliate_clicks')->orderBy('id')->pluck('page_type')->all());
    }

    public function test_one_firm_selling_hotels_and_cars_is_told_apart(): void
    {
        $this->open();
        DB::table('settings')->insert(['key' => 'travel_car_active', 'value' => '1']);
        DB::table('partners')->where('slug', 'stay22')->update(['types' => '["hotel","car"]', 'car_url' => 'https://www.stay22.com/cars?address={city}&campaign={campaign}']);
        $this->assertSame('https://www.stay22.com/cars?address=La%20Spezia&campaign=la_spezia_en_car', TravelLinks::url('car', City::find(6)));
        $hotel = ['type' => 'hotel', 'partner' => 'stay22', 'city_id' => 6];
        $car = ['type' => 'car', 'partner' => 'stay22', 'city_id' => 6];
        // şehrin adresi
        $this->assertSame($hotel, TravelLinks::match(TravelLinks::url('hotel', City::find(6))));
        $this->assertSame($car, TravelLinks::match(TravelLinks::url('car', City::find(6))));
        // tek ürünün adresi: etiketten
        $this->assertSame($hotel, TravelLinks::match('https://www.stay22.com/x/1?campaign=la_spezia_tr', 'tr'));
        $this->assertSame($car, TravelLinks::match('https://www.stay22.com/x/1?campaign=la_spezia_tr_car', 'tr'));
        // hiçbiri belli etmiyorsa tür uydurulmaz, tıklama yine firmanın
        $this->assertSame(['type' => null, 'partner' => 'stay22', 'city_id' => null], TravelLinks::match('https://www.stay22.com/about'));
        $this->assertNull(TravelLinks::match('https://other.test/x'));
        $this->assertSame('en', app()->getLocale());
    }

    public function test_partner_with_several_tags_works_for_each_and_activity_links_stay_activities(): void
    {
        $this->open();
        DB::table('partners')->insert(['id' => 1, 'slug' => 'gyg', 'name' => 'GYG', 'website' => 'https://gyg.test', 'types' => '["activity","hotel"]', 'hotel_url' => 'https://gyg.test/stay/{city}?campaign={campaign}', 'sort_order' => 5]);
        $this->assertSame(['stay22', 'gyg'], array_column(TravelLinks::firms('hotel'), 'code'));
        $this->assertSame([], TravelLinks::firms('car'));
        Schema::table('affiliate_clicks', fn (Blueprint $t) => $t->string('type', 20)->nullable());

        $this->click('https://gyg.test/stay/Rome?campaign=rome_en', '/en/hotels/city/rome');
        $this->click('https://gyg.test/colosseum-tour', '/en/blog/x'); // yazıdaki tur linki otel sayılmaz
        \Illuminate\Support\Once::flush();
        DB::table('settings')->update(['value' => '0']);
        $this->click('https://www.stay22.com/about', '/en/blog/x'); // oteller kapalı, partner yalnız otel satıyor
        $this->assertSame([['gyg', 'hotel'], ['gyg', 'activity'], ['stay22', 'hotel']], DB::table('affiliate_clicks')->orderBy('id')->get()->map(fn ($c) => [$c->partner, $c->type])->all());

        // yazıdaki otel partneri linki de reklam olarak işaretlenir (web sitesi boş olsa da)
        $this->assertStringContainsString('rel="nofollow sponsored noopener"', \App\Support\PartnerHosts::mark('<a href="https://www.stay22.com/x">x</a>'));
        $this->assertStringNotContainsString('hotel_key', \App\Models\Partner::find(92)->toJson());
    }

    public function test_no_hotels_but_no_error_before_the_panel_migration(): void
    {
        $this->open();
        Schema::table('partners', fn (Blueprint $t) => $t->dropColumn(['types', 'hotel_url', 'hotel_key', 'car_url']));
        DB::table('partners')->insert(['id' => 1, 'slug' => 'gyg', 'website' => 'https://gyg.test']);
        $this->assertSame([], TravelLinks::firms('hotel'));
        $this->assertFalse(TravelLinks::available('hotel'));
        $this->assertSame([], \App\Support\Stays::forCity(City::find(5)));
        $this->assertSame('gyg', \App\Support\PartnerHosts::partnerFor('gyg.test'));
        $this->assertSame('activity', TravelLinks::clickType('gyg'));
        // tablo hiç yoksa da
        \Illuminate\Support\Once::flush();
        Schema::drop('partners');
        $this->assertFalse(TravelLinks::available('hotel'));
    }

    public function test_click_is_counted_with_city_and_partner(): void
    {
        $this->open();
        $headers = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'Accept-Language' => 'en-US,en;q=0.9', 'Origin' => config('app.url'), 'Sec-Fetch-Site' => 'same-origin'];
        $this->withHeaders($headers)->post('/t/click', ['url' => 'https://www.stay22.com/go?aid=x&address=La%20Spezia,Italy&campaign=la_spezia_tr', 'path' => '/tr/hotels'])->assertNoContent();
        $this->withHeaders($headers)->post('/t/click', ['url' => 'https://other.test/x', 'path' => '/tr/hotels'])->assertNoContent();

        $this->assertSame(1, DB::table('affiliate_clicks')->count());
        // tek otelin bağlantısı: şehir etiketinden
        $this->assertSame(['type' => 'hotel', 'partner' => 'stay22', 'city_id' => 6], TravelLinks::match('https://www.stay22.com/x/1?aid=x&campaign=la_spezia_tr', 'tr'));
        $row = DB::table('affiliate_clicks')->first();
        $this->assertSame('stay22', $row->partner);
        $this->assertEquals(6, $row->city_id);
    }

    public function test_city_page_has_one_card_per_booking_site_and_their_clicks_are_counted(): void
    {
        $this->open(url: 'https://www.stay22.com/allez/roam?aid=x&address={city},%20{country}&campaign={campaign}');
        $cards = TravelLinks::hotelCards(City::find(6));

        $this->assertSame(['Booking.com', 'Expedia', 'Hotels.com', 'Agoda', 'Airbnb', 'Vrbo'], array_column($cards, 'name'));
        $this->assertSame([null], array_unique(array_column($cards, 'image'))); // tablo yok: resimsiz kart, hata yok
        Schema::create('hotel_choices', function (Blueprint $t) {
            $t->id();
            $t->integer('city_id')->nullable();
            $t->string('hotel_id');
            $t->string('image')->nullable();
        });
        DB::table('hotel_choices')->insert([['city_id' => 6, 'hotel_id' => 'kart-expedia', 'image' => 'hotels/x.webp'], ['city_id' => 5, 'hotel_id' => 'kart-booking', 'image' => 'hotels/roma.webp']]);
        // yalnızca genel resim (şehri boş satır) görünür, şehrin eski satırı değil
        $this->assertSame([null], array_unique(array_column(TravelLinks::hotelCards(City::find(6)), 'image')));
        DB::table('hotel_choices')->insert([['city_id' => null, 'hotel_id' => 'kart-expedia', 'image' => 'hotels/genel.webp'], ['city_id' => null, 'hotel_id' => 'kart-agoda', 'image' => 'hotels/genel.webp']]);
        $images = array_column(TravelLinks::hotelCards(City::find(6)), 'image');
        $this->assertStringEndsWith('hotels/genel-sm.webp', $images[1]);
        $this->assertStringEndsWith('hotels/genel-sm.webp', $images[3]);
        foreach (['booking', 'expedia', 'hotelscom', 'agoda', 'airbnb', 'vrbo'] as $i => $code) {
            $logo = $code === 'vrbo' ? 'vrbo-white' : "$code-light"; // Vrbo: çizgisiz, düz beyaz (küçük boyda okunur)
            $this->assertStringEndsWith("images/partners/$logo.svg", $cards[$i]['logo']);
            $this->assertFileExists(public_path("images/partners/$logo.svg"));
        }
        $this->assertSame('https://www.stay22.com/allez/booking?aid=x&address=La%20Spezia,%20Italy&campaign=la_spezia_en', $cards[0]['url']);
        foreach ($cards as $card) {
            $this->assertSame(['type' => 'hotel', 'partner' => 'stay22', 'city_id' => 6], TravelLinks::match($card['url'], 'en'));
        }
    }

    public function test_other_hotel_firms_keep_a_single_card(): void
    {
        $this->open(url: 'https://firma.test/{city}');

        $this->assertSame([['name' => 'Stay22', 'url' => 'https://firma.test/Rome', 'image' => null, 'logo' => null]], TravelLinks::hotelCards(City::find(5)));
    }

    public function test_only_stay_posts_get_the_box(): void
    {
        foreach (['Where to Stay in Rome' => true, 'Best Areas to Stay in Rome' => true, 'Rome Hotels Guide' => true, 'How to Visit the Vatican' => false, 'How Long to Stay at the Colosseum' => false,
            'How Long to Stay in Rome' => false, 'How Many Days Should You Stay in Paris?' => false, 'Rome Airport to Hotel: Trains and Taxis' => false, 'Where to Stay in Rome for 3 Days' => true,
            'Where Should You Stay in Rome?' => true, 'Best Neighbourhoods to Stay in Istanbul' => true, 'Staying in Trastevere: Is It Worth It?' => true, 'Cappadocia Cave Hotels' => true] as $title => $expected) {
            $this->assertSame($expected, TravelLinks::isStayPost((new Blog())->setTranslation('title', 'en', $title)), $title);
        }
    }

    public function test_texts_exist_in_every_language_without_prices(): void
    {
        $keys = array_keys(require lang_path('en/hotels.php'));
        foreach (self::LOCALES as $locale) {
            $this->assertSame($keys, array_keys(require lang_path("$locale/hotels.php")), $locale);
            foreach ($keys as $key) {
                $this->assertDoesNotMatchRegularExpression('/[0-9€$£¥%]/u', __("hotels.$key", [], $locale));
            }
            $this->assertStringContainsString(':city', __('hotels.box_title', [], $locale));
        }
        $this->assertNotNull(Route::getRoutes()->getByName('hotels.city'));
    }

    public function test_hotel_cards_come_from_the_partner_and_are_not_stored(): void
    {
        $this->open();
        $city = City::find(6);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $this->assertSame([], \App\Support\Stays::forCity($city)); // anahtar yok: istek de yok

        DB::table('settings')->delete();
        DB::table('partners')->delete();
        $this->open(key: 'gizli');
        \Illuminate\Support\Once::flush(); // ayarlar istek başına bir kez okunur
        $row = fn ($name, $image, $link = 'https://www.stay22.com/a') => ['name' => $name, 'suppliers' => ['vrbo' => ['link' => 'https://www.stay22.com/v', 'media' => ['thumbnail' => null]],
            'booking' => ['link' => $link, 'media' => ['thumbnail' => $image], 'rating' => ['value' => 8.4, 'count' => 112], 'price' => ['total' => 252]]]];
        \Illuminate\Support\Facades\Http::fake(['*type=hotel*' => \Illuminate\Support\Facades\Http::response(['results' => [$row('Hotel <b>X</b>', 'https://img.test/1.jpg'), $row('Resimsiz', null, 'https://www.stay22.com/b')]]),
            '*type=rental*' => \Illuminate\Support\Facades\Http::response([], 500)]);
        $stays = \App\Support\Stays::forCity($city);
        $this->assertCount(1, $stays);
        $this->assertSame(['hotel', 'https://www.stay22.com/a', 'Booking.com', 8.4], [$stays[0]['type'], $stays[0]['url'], $stays[0]['supplier'], $stays[0]['rating']]);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->hasHeader('X-API-KEY', 'gizli') && str_contains($request->url(), 'address=La%20Spezia') && !str_contains($request->url(), 'gizli'));

        $html = view('hotels.cards', compact('city', 'stays'))->render();
        $this->assertStringContainsString('Hotel &lt;b&gt;X', $html);
        $this->assertStringNotContainsString('252', $html);
        $this->assertStringContainsString('112 reviews', $html);
        $stays[0]['reviews'] = null; // ortak vermediyse yazılmaz
        $this->assertStringNotContainsString('reviews', view('hotels.cards', compact('city', 'stays'))->render());
        $this->assertStringContainsString('rel="nofollow sponsored noopener"', $html);
        $this->assertSame(1, DB::table('settings')->count());
    }

    /** Otel sayfasının kendisi için gereken tablolar; üst/alt menü gibi parçalar boş taslak (sayfa ve bölümler gerçek) */
    private function preparePage(array $settings = []): void
    {
        $this->open();
        DB::table('settings')->insert([['key' => 'page_cache_version', 'value' => uniqid()], ...collect($settings)->map(fn ($value, $key) => compact('key', 'value'))->values()]);
        (new \ReflectionProperty(\App\Support\PageSections::class, 'cache'))->setValue(null, []);

        $table = function (string $name, array $columns) {
            Schema::dropIfExists($name);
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
        $table('activities', ['city_id', 'partner_id', 'slug', 'slugs', 'name', 'type', 'is_popular', 'audio_guide', 'affiliate_url']);
        $table('activity_images', ['activity_id', 'path']);
        $table('blogs', ['city_id', 'slug', 'slugs', 'title', 'excerpt', 'content', 'cover_path', 'published_at', 'kind']);
        $table('blog_city', ['blog_id', 'city_id']);
        $table('city_guide_topics', ['key', 'name', 'icon']);
        $table('city_guide_sections', ['city_id', 'topic_id', 'title', 'content', 'image_path']);
        $table('page_banners', ['page_key', 'city_id', 'image', 'image_mobile', 'focus']);
        $table('section_texts', ['key', 'eyebrow', 'title', 'title_highlight', 'description']);
        $table('faqs', ['page_key', 'city_id', 'activity_id', 'blog_id', 'attraction_id', 'shop_product_id', 'question', 'answer']);
        $table('reviews', ['name', 'comment', 'rating', 'status', 'approved', 'activity_id', 'shop_product_id', 'source', 'city']);
        $table('campaigns', ['name', 'partner_id', 'starts_at', 'ends_at', 'discount_percent']);

        DB::table('city_guide_topics')->insert(['id' => 3, 'key' => 'stay', 'name' => json_encode(['en' => 'Where to stay']), 'icon' => 'bed']);
        $this->stubs = sys_get_temp_dir() . '/hotel-page-stubs-' . getmypid();
        \Illuminate\Support\Facades\File::ensureDirectoryExists($this->stubs . '/partials');
        foreach (['announcement-bar', 'rates-bar', 'header', 'side-dock', 'xmas', 'partners-strip', 'footer', 'cookie-consent'] as $partial) {
            file_put_contents("{$this->stubs}/partials/{$partial}.blade.php", '');
        }
        \Illuminate\Support\Facades\View::getFinder()->prependLocation($this->stubs);
        foreach (['partials.announcement-bar', 'partials.rates-bar'] as $partial) {
            $this->app['events']->forget("composing: {$partial}");
        }
        \Illuminate\Support\Once::flush();
    }

    /** Roma'nın "Nerede kalınır" yazısı: İngilizce ve Türkçe tam, Almanca yok */
    private function staySection(bool $active = true): void
    {
        DB::table('city_guide_sections')->insert(['city_id' => 5, 'topic_id' => 3, 'active' => $active, 'created_at' => '2026-12-01', 'updated_at' => '2026-12-01',
            'title' => json_encode(['en' => 'Where to sleep in Rome', 'tr' => 'Roma\'da nerede kalınır']),
            'content' => json_encode(['en' => '<p>Trastevere is lively at night, Prati is calm and close to the Vatican, Monti sits by the Colosseum.</p>',
                'tr' => '<p>Trastevere geceleri canlıdır, Prati sakindir ve Vatikan\'a yakındır, Monti ise Kolezyum\'un hemen yanındadır.</p>'])]);
    }

    private function page(string $path): string
    {
        \Illuminate\Support\Once::flush();
        Cache::flush();
        // dil paketi ilk isteği hatırlar: her sayfa kendi adresiyle hesaplansın (canonical, hreflang)
        $this->app->forgetInstance(\Mcamara\LaravelLocalization\LaravelLocalization::class);
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('laravellocalization');

        return $this->get($path)->assertOk()->getContent();
    }

    public function test_city_page_without_content_is_noindex_and_has_no_empty_sections(): void
    {
        $this->preparePage(); // "pages" tablosu yok: site önce yayına girerse de çalışır
        $html = $this->page('/en/hotels/city/rome');
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow"', $html);
        $this->assertStringContainsString('<title>Hotels in Rome: Where to Stay and Best Areas | TripSpoiler</title>', $html);
        $this->assertStringNotContainsString('Choose your city', $html);
        foreach (['id="stay"', 'Top things to do in Rome', __('hotels.guide_button'), 'FAQPage', __('most-popular-blog.city_title')] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        // kapalı yazı da dizine sokmaz
        $this->staySection(false);
        $this->assertStringContainsString('content="noindex, follow"', $this->page('/en/hotels/city/rome'));

        $this->assertStringContainsString('Choose your city', $this->page('/en/hotels'));
        $this->get('/en/hotels/city/nowhere')->assertNotFound();
    }

    public function test_city_page_carries_our_own_content_and_is_indexed(): void
    {
        $this->preparePage();
        $this->staySection();
        DB::table('activities')->insert(['id' => 1, 'city_id' => 5, 'slug' => 'colosseum', 'name' => json_encode(['en' => 'Colosseum Tour']), 'type' => 'product']);
        DB::table('activities')->insert(['id' => 2, 'city_id' => 6, 'slug' => 'boat', 'name' => json_encode(['en' => 'La Spezia Boat']), 'type' => 'product']);
        DB::table('activity_images')->insert([['activity_id' => 1, 'path' => 'a.webp'], ['activity_id' => 2, 'path' => 'b.webp']]);
        foreach ([['Rome in Two Days', 1], ['Rome Food Guide', 2], ['Rome by Night', 3], ['Where to Stay in Rome', 30]] as $i => [$title, $days]) {
            DB::table('blogs')->insert(['id' => $i + 1, 'city_id' => 5, 'slug' => \Illuminate\Support\Str::slug($title), 'title' => json_encode(['en' => $title]), 'excerpt' => json_encode(['en' => 'x']),
                'content' => json_encode(['en' => '<p>x</p>']), 'cover_path' => 'c.webp', 'kind' => 'guide', 'published_at' => now()->subDays($days)]);
            DB::table('blog_city')->insert(['blog_id' => $i + 1, 'city_id' => 5]);
        }
        DB::table('faqs')->insert([
            ['page_key' => 'hotels', 'city_id' => null, 'question' => json_encode(['en' => 'Do you sell rooms?']), 'answer' => json_encode(['en' => 'No.'])],
            ['page_key' => 'hotels', 'city_id' => 5, 'question' => json_encode(['en' => 'Is Trastevere loud?']), 'answer' => json_encode(['en' => 'Yes.'])],
            ['page_key' => 'hotels', 'city_id' => 6, 'question' => json_encode(['en' => 'Only for La Spezia?']), 'answer' => json_encode(['en' => 'Yes.'])],
        ]);

        $html = $this->page('/en/hotels/city/rome');
        $this->assertStringContainsString('content="index, follow, max-image-preview:large, max-snippet:-1"', $html);
        // sıra: otel listesi, nerede kalınır, rehber, turlar, yazılar, sorular
        $last = 0;
        foreach (['id="hotels-list"', 'Trastevere is lively', 'Open the city guide', 'Top things to do in Rome', 'Colosseum Tour', 'Where to Stay in Rome', 'Do you sell rooms?', 'Is Trastevere loud?'] as $text) {
            $at = strpos($html, $text, $last);
            $this->assertNotFalse($at, $text);
            $last = $at;
        }
        $this->assertStringNotContainsString('La Spezia Boat', $html);
        $this->assertStringNotContainsString('Only for La Spezia?', $html);
        $this->assertLessThan(strpos($html, 'Rome in Two Days'), strpos($html, 'Where to Stay in Rome'), 'konaklama yazısı en eski olsa da başta');

        $this->assertMatchesRegularExpression('~<link rel="canonical" href="[^"]+/en/hotels/city/rome"~', $html);
        preg_match_all('~<link rel="alternate" hreflang="([a-z-]+)"~', $html, $m);
        $this->assertEqualsCanonicalizing(['en', 'tr', 'x-default'], $m[1]);
        $this->assertStringContainsString('"BreadcrumbList"', $html);
        $this->assertDoesNotMatchRegularExpression('/"@type":\s*"(Hotel|LodgingBusiness)"/', $html);

        // /hotels: genel bölümler ve seçili şehrin yazısı; yazının çevrilmediği dilde yazı çıkmaz, sayfa yine dizinde
        $index = $this->page('/en/hotels');
        $this->assertStringContainsString('Do you sell rooms?', $index);
        $this->assertStringContainsString('Colosseum Tour', $index);
        $this->assertStringContainsString('Trastevere is lively', $index);
        $this->assertSame('index, follow, max-image-preview:large, max-snippet:-1', preg_match('~<meta name="robots" content="([^"]+)"~', $index, $r) ? $r[1] : '');
        foreach (['tr' => true, 'de' => false] as $locale => $shown) {
            app()->setLocale($locale);
            $this->assertSame($shown, app(\App\Http\Controllers\HotelController::class)->index()->getData()['staySection'] !== null, $locale);
        }
        app()->setLocale('en');
    }

    public function test_panel_settings_of_the_hotels_page_show_on_both_pages(): void
    {
        $this->preparePage(['banner_activities_focus' => '30', 'banner_activities_overlay' => 'strong']);
        DB::table('page_banners')->insert(['page_key' => 'activities', 'city_id' => null, 'image' => 'hero/act.webp', 'image_mobile' => 'hero/act-m.webp']);

        // Oteller'e resim yüklenmemiş: Aktiviteler'in resmi, kadrajı ve karartması
        foreach (['/en/hotels', '/en/hotels/city/rome'] as $path) {
            $html = $this->page($path);
            $this->assertStringContainsString('hero/act-md.webp', $html);
            $this->assertStringContainsString('hero/act-m.webp', $html);
            $this->assertStringContainsString('object-position: 30%', $html);
        }

        Schema::create('pages', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('meta_title')->nullable();
            $t->text('meta_description')->nullable();
        });
        DB::table('pages')->insert(['key' => 'hotels', 'meta_title' => json_encode(['en' => 'Sleep well in :city']), 'meta_description' => json_encode(['en' => 'Panel text about :city.'])]);
        DB::table('section_texts')->insert(['key' => 'hero_hotels', 'eyebrow' => json_encode(['en' => 'Panel eyebrow']), 'title' => json_encode(['en' => 'Rest in :city']), 'description' => json_encode(['en' => 'Panel hero for :city'])]);
        DB::table('page_banners')->insert([
            ['page_key' => 'hotels', 'city_id' => null, 'image' => 'hero/hot.webp', 'image_mobile' => 'hero/hot-m.webp', 'focus' => null],
            ['page_key' => 'hotels', 'city_id' => 6, 'image' => 'hero/spezia.webp', 'image_mobile' => null, 'focus' => 77],
        ]);
        DB::table('settings')->insert([['key' => 'banner_hotels_focus', 'value' => '64'], ['key' => 'banner_hotels_overlay', 'value' => 'soft'],
            ['key' => 'page_sections_hotels', 'value' => json_encode(['order' => ['faq', 'main', 'popular', 'blog', 'reviews'], 'on' => ['faq']])]]);
        DB::table('faqs')->insert(['page_key' => 'hotels', 'question' => json_encode(['en' => 'First question?']), 'answer' => json_encode(['en' => 'Yes.'])]);
        (new \ReflectionProperty(\App\Support\PageSections::class, 'cache'))->setValue(null, []);

        foreach (['/en/hotels', '/en/hotels/city/rome'] as $path) {
            Cache::store('file')->flush();
            $html = $this->page($path);
            // ":city"li panel başlığı şehir sayfalarınındır; /hotels genel başlığını taşır
            $seo = $path === '/en/hotels' ? ['<title>' . __('hotels.meta_title'), 'content="' . e(__('hotels.meta_description')) . '"'] : ['<title>Sleep well in Rome</title>', 'content="Panel text about Rome."'];
            foreach ([...$seo, 'Panel eyebrow', 'Rest in <span class="text-[#FF6B6E]">Rome</span>', 'Panel hero for Rome',
                'hero/hot-md.webp', 'hero/hot-m.webp', 'object-position: 64%', 'from-slate-950/60'] as $text) {
                $this->assertStringContainsString($text, $html, $path);
            }
            $this->assertStringNotContainsString('hero/act', $html);
            $this->assertLessThan(strpos($html, 'id="hotels-list"'), strpos($html, 'First question?'), 'bölüm sırası panelden');
        }
        $html = $this->page('/en/hotels/city/la-spezia');
        $this->assertStringContainsString('hero/spezia-md.webp', $html);
        $this->assertStringContainsString('object-position: 77%', $html);
        $this->assertStringNotContainsString('hero/hot-m.webp', $html); // şehrin kendi resmi varsa genel telefon resmi değil
    }

    public function test_sitemap_lists_only_city_pages_with_a_stay_section(): void
    {
        $this->preparePage();
        $this->staySection();
        $controller = app(\App\Http\Controllers\SitemapController::class);
        $urls = function (string $locale) use ($controller) {
            \Illuminate\Support\Once::flush();
            preg_match_all('~<loc>([^<]+)</loc>~', $controller->render($locale, 'pages'), $m);

            return array_values(array_filter(array_map(fn ($url) => parse_url($url, PHP_URL_PATH), $m[1]), fn ($path) => str_contains($path, '/hotels')));
        };
        $this->assertSame(['/en/hotels', '/en/hotels/city/rome'], $urls('en'));
        $this->assertSame(['/tr/hotels', '/tr/hotels/city/rome'], $urls('tr'));
        $this->assertSame(['/de/hotels'], $urls('de'), 'yazı Almancaya çevrilmemiş');

        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        $this->assertSame([], $urls('en'));
    }

    /** Sayfadaki yapısal veriler, türüne göre */
    private function jsonLd(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $m);

        return collect($m[1])->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))->filter(fn ($node) => isset($node['@type']))->keyBy('@type')->all();
    }

    public function test_structured_data_describes_the_page_itself(): void
    {
        $this->preparePage();
        $this->staySection();

        // /hotels: tek şehrin sayfası değil; yol "Oteller"de biter, liste yalnızca yazısı olan (dizindeki) şehirler
        $data = $this->jsonLd($this->page('/en/hotels'));
        $this->assertArrayNotHasKey('about', $data['CollectionPage']);
        $items = $data['CollectionPage']['mainEntity']['itemListElement'];
        $this->assertSame(['Hotels in Rome'], array_column($items, 'name'));
        $this->assertStringEndsWith('/en/hotels/city/rome', $items[0]['url']);
        $this->assertSame(['Home', 'Hotels'], array_map('html_entity_decode', array_column($data['BreadcrumbList']['itemListElement'], 'name')));

        $data = $this->jsonLd($this->page('/en/hotels/city/rome'));
        $this->assertSame('Rome', $data['CollectionPage']['about']['name']);
        $this->assertArrayNotHasKey('mainEntity', $data['CollectionPage']);
        $this->assertSame(['Home', 'Hotels', 'Rome'], array_column($data['BreadcrumbList']['itemListElement'], 'name'));
    }

    public function test_search_descriptions_fit_and_do_not_promise_guest_scores(): void
    {
        foreach (self::LOCALES as $locale) {
            $city = __('hotels.city_meta_description', ['city' => 'Washington, D.C.'], $locale);
            $this->assertStringContainsString('Washington, D.C.', $city, $locale);
            foreach ([__('hotels.meta_description', [], $locale), $city] as $text) {
                $this->assertLessThanOrEqual(160, mb_strlen($text), "$locale: $text");
            }
        }
        // firma kartlarında misafir puanı yok: arama sonucunda söz verilmez
        $this->assertStringNotContainsString('guest score', __('hotels.meta_description') . __('hotels.city_meta_description'));
    }

    public function test_sitemap_images_are_the_ones_on_the_page(): void
    {
        $this->preparePage();
        $this->staySection();
        DB::table('city_guide_sections')->update(['image_path' => 'sections/rome.webp']);
        DB::table('page_banners')->insert([['page_key' => 'activities', 'city_id' => 5, 'image' => 'hero/act-rome.webp'], ['page_key' => 'activities', 'city_id' => 6, 'image' => 'hero/act-spezia.webp']]);
        $xml = fn () => app(\App\Http\Controllers\SitemapController::class)->render('en', 'pages');
        $this->assertStringContainsString('hero/act-rome-md.webp', $xml());
        $this->assertStringContainsString('sections/rome.webp', $xml());
        $this->assertStringNotContainsString('act-spezia', $xml());

        // Oteller'in genel resmi yüklenince sayfada o görünür: Aktiviteler'in şehir resmi haritadan çıkar
        DB::table('page_banners')->insert(['page_key' => 'hotels', 'city_id' => null, 'image' => 'hero/hot.webp']);
        $this->assertStringNotContainsString('hero/', $xml());
        DB::table('page_banners')->insert(['page_key' => 'hotels', 'city_id' => 5, 'image' => 'hero/hot-rome.webp']);
        $this->assertStringContainsString('hero/hot-rome-md.webp', $xml());
    }

    public function test_llms_txt_lists_hotel_pages_only_when_open(): void
    {
        $this->preparePage();
        $this->contentTables();
        $this->staySection();
        Schema::table('activities', function (Blueprint $t) {
            $t->text('meta_description')->nullable();
            $t->text('description')->nullable();
            $t->integer('wiki_views')->default(0);
        });
        $text = $this->page('/llms.txt');
        $this->assertStringContainsString('[Hotels by city](', $text);
        $this->assertStringContainsString('/en/hotels/city/rome)', $text);
        $this->assertStringNotContainsString('/hotels/city/la-spezia', $text);

        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        $this->assertStringNotContainsString('/hotels', $this->page('/llms.txt'));
    }

    public function test_list_is_not_indexed_or_stored(): void
    {
        $this->open();
        $response = $this->get('/en/hotels/city/rome/list')->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_menu_shows_hotels_in_the_same_pill_as_activities(): void
    {
        $this->open();
        $header = file_get_contents(resource_path('views/partials/header.blade.php'));
        preg_match_all("~@class\(\['-mx-1 inline-flex.*?\]\)~s", $header, $m);
        $this->assertCount(2, $m[0]);
        $flat = fn ($text) => preg_replace('/\s+/', '', $text);
        $this->assertSame($flat($m[0][0]), $flat(str_replace('hotels.*', 'activities.*', $m[0][1])));
        $this->assertLessThan(strpos($header, "route('cities.index')"), strpos($header, "route('hotels.index')"));
        $this->assertGreaterThan(strpos($header, "route('activities.index')"), strpos($header, "route('hotels.index')"));
    }

    /** @param  list<array<string, mixed>>  $choices  hotel_choices satırları; null: tablo yok */
    private function staysWith(?array $choices, array $lookup = []): array
    {
        $this->open(key: 'gizli');
        if ($choices !== null) {
            Schema::create('hotel_choices', function (Blueprint $t) {
                $t->id();
                $t->integer('city_id');
                $t->string('hotel_id', 191);
                $t->boolean('hidden')->default(false);
                $t->boolean('featured')->default(false);
                $t->string('image')->nullable();
                $t->timestamps();
                $t->unique(['city_id', 'hotel_id']);
            });
            foreach ($choices as $choice) {
                DB::table('hotel_choices')->insert($choice + ['city_id' => 5]);
            }
        }
        \Illuminate\Support\Facades\Http::fake([
            '*hotelids=*' => \Illuminate\Support\Facades\Http::response(['results' => $lookup]),
            '*type=hotel*' => \Illuminate\Support\Facades\Http::response(['results' => [$this->hotel('a'), $this->hotel('b'), $this->hotel('c')]]),
            '*type=rental*' => \Illuminate\Support\Facades\Http::response(['results' => [$this->hotel('d')]]),
        ]);

        return \App\Support\Stays::forCity(City::find(5));
    }

    private function hotel(string $id, string $type = 'Hotel', ?string $image = null): array
    {
        return ['id' => $id, 'name' => "Hotel $id", 'type' => $type, 'suppliers' => ['booking' => ['link' => "https://www.stay22.com/$id", 'media' => ['thumbnail' => $image ?? "https://img.test/$id.jpg"], 'rating' => ['value' => 8.4, 'count' => 1200]]]];
    }

    public function test_without_the_choices_table_the_list_is_plain(): void
    {
        $this->assertSame(['a', 'b', 'c', 'd'], array_column($this->staysWith(null), 'id'));
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_hidden_hotels_are_dropped_even_when_featured(): void
    {
        $stays = $this->staysWith([['hotel_id' => 'a', 'hidden' => true], ['hotel_id' => 'b', 'hidden' => true, 'featured' => true], ['hotel_id' => 'c', 'city_id' => 6, 'hidden' => true]]);
        $this->assertSame(['c', 'd'], array_column($stays, 'id')); // başka şehirdeki seçim burayı etkilemez
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_featured_hotels_come_first_with_one_extra_request(): void
    {
        $stays = $this->staysWith([['hotel_id' => 'z', 'featured' => true], ['hotel_id' => 'c', 'featured' => true], ['hotel_id' => 'gone', 'featured' => true]], [$this->hotel('c'), $this->hotel('z', 'Apartment')]);
        $this->assertSame(['z', 'c', 'a', 'b', 'd'], array_column($stays, 'id'));
        $this->assertSame(['home', 'hotel', 'hotel', 'hotel', 'home'], array_column($stays, 'type'));
        \Illuminate\Support\Facades\Http::assertSentCount(3);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => ($request->data()['hotelids'] ?? null) === 'z,c,gone' && !isset($request->data()['address']) && $request->data()['campaign'] === 'rome_en');
    }

    public function test_our_own_image_replaces_only_the_photo(): void
    {
        $stays = $this->staysWith([['hotel_id' => 'b', 'image' => 'hotels/own.webp']]);
        $this->assertStringEndsWith('hotels/own.webp', $stays[1]['image']);
        $this->assertSame(['https://www.stay22.com/b', 8.4, 1200], [$stays[1]['url'], $stays[1]['rating'], $stays[1]['reviews']]);
        $this->assertSame('https://img.test/a.jpg', $stays[0]['image']);
        // ortaktan gelen hiçbir şey yazılmaz
        $this->assertEquals([['hotel_id' => 'b', 'image' => 'hotels/own.webp']], DB::table('hotel_choices')->get(['hotel_id', 'image'])->map(fn ($row) => (array) $row)->all());
    }

    // --- Sitenin öteki sayfalarından şehir otel sayfasına bağlantı -----------------------------------------

    public function test_city_links_include_the_hotel_page_when_open(): void
    {
        $this->preparePage();
        $hotels = [route('hotels.city', ['city' => 'rome']), 'Hotels in Rome'];
        $this->assertContains($hotels, \App\Support\InternalLinks::cityLinks(City::find(5)));

        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        \Illuminate\Support\Once::flush();
        $this->assertNotContains($hotels, \App\Support\InternalLinks::cityLinks(City::find(5)));
    }

    /** Şehir, yazı ve yer sayfaları: sayfada kaç kez hangi otel bağlantısı var */
    public function test_city_blog_and_attraction_pages_link_to_our_hotel_page(): void
    {
        $this->preparePage();
        $this->contentTables();
        $link = 'href="' . route('hotels.city', ['city' => 'rome']) . '"';
        $box = e(__('hotels.box_title', ['city' => 'Rome']));
        $expected = [ // [bağlantı sayısı, kutu var mı]
            '/en/cities/rome' => [3, false],                   // hero düğmesi + Oteller alanı + "yakında" kutusu
            '/en/blog/where-to-stay-in-rome' => [3, true],     // kutu + Oteller alanı + "Keşfetmeye devam"
            '/en/blog/rome-food-guide' => [2, false],          // Oteller alanı + "Keşfetmeye devam"
            '/en/attractions/colosseum' => [2, false],         // biletlerin altı + şehrin sayfaları
        ];
        foreach ($expected as $path => [$count, $hasBox]) {
            $html = $this->page($path);
            $this->assertSame($count, substr_count($html, $link), $path);
            $this->assertSame($hasBox, str_contains($html, $box), $path);
            $this->assertSame($path !== '/en/attractions/colosseum', str_contains($html, 'stay22.com'), $path); // firma kartları yalnızca Oteller alanında
        }
        $html = $this->page('/en/attractions/colosseum');
        $this->assertGreaterThan(strpos($html, 'id="tickets"'), strpos($html, $link), 'biletlerin altında');

        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        foreach (array_keys($expected) as $path) {
            Cache::store('file')->flush();
            $this->assertStringNotContainsString('/hotels', $this->page($path), $path);
        }
    }

    /** Oteller alanı (panel: Sayfalar › sayfa › Bölümler) */
    public function test_hotels_section_shows_on_pages_and_follows_the_panel(): void
    {
        $this->preparePage();
        $this->contentTables();
        $this->staySection();
        $fresh = function (string $path) {
            (new \ReflectionProperty(\App\Support\PageSections::class, 'cache'))->setValue(null, []);
            Cache::store('file')->flush();

            return $this->page($path);
        };
        // bölümün kendi parçası (sonraki bölüme kadar)
        $section = fn (string $html) => preg_match('~<div data-nav-section="hotels".*?(?=<div data-nav-section=|data-section-nav-root)~s', $html, $m) ? $m[0] : null;
        $paths = ['/en/activities/colosseum-tour', '/en/blog/rome-food-guide', '/en/cities/rome'];
        foreach ($paths as $path) {
            $html = $section($fresh($path));
            $this->assertStringContainsString('Hotels in Rome', (string) $html, $path);
            $this->assertStringContainsString('stay22.com', $html, $path);
            $this->assertStringContainsString(__('hotels.firms_lead', ['city' => 'Rome']), $html, $path);
            $this->assertStringContainsString('href="' . route('hotels.city', ['city' => 'rome']) . '"', $html, $path);
        }
        // rehberde "Nerede kalınır"ın hemen altında; eski kayıtlı sırada da
        foreach ([null, ['order' => ['guide:3', 'weather', 'reviews'], 'on' => ['guide:3', 'reviews']]] as $saved) {
            $saved && DB::table('settings')->insert(['key' => 'page_sections_cities', 'value' => json_encode($saved)]);
            preg_match_all('~<div data-nav-section="([^"]+)"~', $fresh('/en/cities/rome'), $m);
            $this->assertSame('hotels', $m[1][array_search('guide:3', $m[1], true) + 1]);
        }
        // oteller sayfasının kendisinde alan yok, kartların üstünde aynı yazı var
        $this->assertStringContainsString(__('hotels.firms_lead', ['city' => 'Rome']), $fresh('/en/hotels/city/rome'));
        $this->assertNull($section($fresh('/en/hotels/city/rome')));

        // panelde bu sayfada kapatılınca
        DB::table('settings')->insert(['key' => 'page_sections_activity', 'value' => json_encode(['order' => ['main', 'hotels', 'reviews'], 'on' => ['reviews']])]);
        $this->assertNull($section($fresh($paths[0])));
        DB::table('settings')->where('key', 'page_sections_activity')->delete();

        // oteller tümden kapalıyken hiçbir sayfada
        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        foreach ($paths as $path) {
            $html = $fresh($path);
            $this->assertStringNotContainsString('Hotels in Rome', $html, $path);
            $this->assertStringNotContainsString('stay22.com', $html, $path);
        }
    }

    /** Şehir seçmemiş ziyaretçi: Türkçede İstanbul, diğer dillerde Paris; görünür değilse en kalabalık şehir. Seçim hatırlanır, varsayılan hatırlanmaz */
    public function test_default_city_and_city_list_of_the_hotels_page(): void
    {
        $this->preparePage();
        $controller = \App\Http\Controllers\HotelController::class;
        $this->assertSame('Rome', $controller::defaultCity()->getRawOriginal('name')); // ikisi de yok: en kalabalık
        DB::table('cities')->insert([['id' => 8, 'country_id' => 1, 'name' => 'Paris', 'slug' => 'paris', 'population' => 1, 'active' => true], ['id' => 9, 'country_id' => 1, 'name' => 'Istanbul', 'slug' => 'istanbul', 'population' => 1, 'active' => true]]);
        foreach (['en' => 'paris', 'ar' => 'paris', 'tr' => 'istanbul'] as $locale => $slug) {
            app()->setLocale($locale);
            $this->assertSame($slug, $controller::defaultCity()->slug, $locale);
        }
        app()->setLocale('en');

        $html = $this->page('/en/hotels');
        $this->assertStringContainsString('<span class="text-[#FF6B6E]">Paris</span>', $html);
        $this->assertNull(session('selected_city_id'));
        // bütün şehirler gerçek bağlantı; şehir sayfasında bu kutu yok
        $box = fn (string $html) => preg_match('~<nav aria-label="' . __('travel.hotel.section') . '".*?</nav>~s', $html, $m) ? $m[0] : '';
        foreach (['rome', 'la-spezia', 'paris', 'istanbul'] as $slug) {
            $this->assertStringContainsString('href="' . route('hotels.city', ['city' => $slug]) . '"', $box($html));
        }
        $city = $this->page('/en/hotels/city/rome');
        $this->assertSame('', $box($city));
        $this->assertSame(5, session('selected_city_id'));
        $this->assertStringContainsString('<span class="text-[#FF6B6E]">Rome</span>', $this->page('/en/hotels')); // son bakılan şehir
    }

    /** Firma kartları hiçbir isteğe bağlı değildir; Stay22 anahtarı yoksa liste hiç sorulmaz */
    public function test_cards_and_how_it_works_never_wait_for_the_live_list(): void
    {
        $this->preparePage();
        $html = $this->page('/en/hotels/city/rome');
        $this->assertStringContainsString('stay22.com/', $html);
        $this->assertStringContainsString(__('hotels.how_1'), $html);
        foreach (['x-init="load()"', 'acts-skeleton', __('hotels.search'), '<div x-show="!loading"', '<div x-show="!failed" class="mt-12'] as $absent) {
            $this->assertStringNotContainsString($absent, $html);
        }
        DB::table('partners')->where('slug', 'stay22')->update(['hotel_key' => \Illuminate\Support\Facades\Crypt::encryptString('anahtar')]);
        \Illuminate\Support\Facades\Cache::store('file')->flush();
        $this->assertStringContainsString('x-init="load()"', $this->page('/en/hotels/city/rome'));
    }

    public function test_places_that_name_activities_name_hotels_too(): void
    {
        $error = fn () => preg_match('~<div class="mt-12 border-t.*~s', view('errors.error', ['code' => 404])->render(), $m) ? $m[0] : '';
        $this->preparePage();
        $this->assertStringContainsString('href="' . route('hotels.index') . '"', $error());
        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        \Illuminate\Support\Once::flush();
        $this->assertStringNotContainsString('/hotels"', $error());
    }

    public function test_hotels_section_prints_nothing_for_a_hidden_city(): void
    {
        $this->open();
        DB::table('cities')->where('id', 6)->update(['active' => false]);
        $this->assertSame('', trim(Blade::render('<x-hotels-section :city="$city" />', ['city' => City::find(6)])));
    }

    /** Şehirlere göre rehberler: /blog'da ve her şehrin yazı listesinde; hepsi HTML'de, 12'den fazlası düğmeyle açılır */
    public function test_blog_pages_list_the_guides_of_every_city(): void
    {
        $this->preparePage();
        $this->contentTables();
        foreach (range(10, 22) as $id) {
            DB::table('cities')->insert(['id' => $id, 'country_id' => 1, 'name' => "City {$id}", 'slug' => "city-{$id}"]);
            DB::table('blogs')->insert(['id' => $id, 'city_id' => $id, 'slug' => "guide-{$id}", 'title' => json_encode(['en' => "Guide {$id}"]), 'excerpt' => json_encode(['en' => 'x']),
                'content' => json_encode(['en' => '<p>x</p>']), 'cover_path' => 'c.webp', 'kind' => 'guide', 'published_at' => now()->subDays($id)]);
            DB::table('blog_city')->insert(['blog_id' => $id, 'city_id' => $id]);
        }
        $chip = fn (string $slug) => '<a href="' . route('blog.city', ['city' => $slug]) . '" class="lg-chip">';
        foreach (['/en/blog' => 14, '/en/blog/city/rome' => 13] as $path => $count) {
            $html = $this->page($path);
            $this->assertStringContainsString(__('links.directory'), $html, $path);
            $this->assertSame($count, substr_count($html, 'class="lg-chip"'), $path);
            $this->assertStringContainsString($chip('city-22'), $html, $path);
            $this->assertStringContainsString(__('links.show_all_cities'), $html, $path);
            $this->assertStringContainsString('data-nav-section="hotels"', $html, $path);
            $this->assertStringContainsString('Hotels in Rome', $html, $path);
        }
        $this->assertStringNotContainsString($chip('rome'), $html); // kendi sayfasında kendisi yok
        $this->assertStringNotContainsString(__('links.directory'), $this->page('/en/blog/travel-news'));
    }

    private function contentTables(): void
    {
        foreach (['city_guides' => ['city_id', 'title', 'description', 'intro'], 'attractions' => ['city_id', 'slug', 'name', 'summary', 'content', 'image_path', 'opening_hours', 'closed_days', 'getting_there', 'dress_code', 'good_to_know', 'official_url', 'image_focus']] as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $column) {
                    str_ends_with($column, '_id') ? $t->integer($column)->nullable() : $t->text($column)->nullable();
                }
                $t->boolean('active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->timestamps();
            });
        }
        foreach (['activity_attraction' => ['activity_id', 'attraction_id'], 'activity_blog' => ['activity_id', 'blog_id', 'sort_order']] as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    $t->integer($column)->nullable();
                }
            });
        }
        DB::table('activities')->insert(['id' => 1, 'city_id' => 5, 'slug' => 'colosseum-tour', 'name' => json_encode(['en' => 'Colosseum Tour']), 'type' => 'product', 'affiliate_url' => 'https://gyg.test/1']);
        DB::table('activity_images')->insert(['activity_id' => 1, 'path' => 'a.webp']);
        DB::table('attractions')->insert(['id' => 1, 'city_id' => 5, 'slug' => 'colosseum', 'name' => json_encode(['en' => 'Colosseum']), 'image_path' => 'p.webp']);
        DB::table('activity_attraction')->insert(['activity_id' => 1, 'attraction_id' => 1]);
        foreach (['Where to Stay in Rome', 'Rome Food Guide'] as $i => $title) {
            DB::table('blogs')->insert(['id' => $i + 1, 'city_id' => 5, 'slug' => \Illuminate\Support\Str::slug($title), 'title' => json_encode(['en' => $title]), 'excerpt' => json_encode(['en' => 'x']),
                'content' => json_encode(['en' => '<p>Intro.</p><h2>One</h2><p>First.</p><h2>Two</h2><p>Second.</p>']), 'cover_path' => 'c.webp', 'kind' => 'guide', 'published_at' => now()->subDays($i + 1)]);
            DB::table('blog_city')->insert(['blog_id' => $i + 1, 'city_id' => 5]);
        }
    }

    public function test_plan_trip_mail_links_the_hotel_page_only_when_a_stay_was_asked_for(): void
    {
        $this->preparePage();
        $this->contentTables();
        $mail = function (array $needs, array $cities = [5]) {
            \Illuminate\Support\Once::flush();
            $answers = ['cities' => $cities, 'city_names' => ['Rome'], 'needs' => $needs, 'group' => 'couple'];
            $item = (new \App\Models\HelpRequest())->forceFill(['name' => 'Ada L', 'email' => 'a@b.test', 'reference' => 'TS-1', 'answers' => $answers]);

            return view('emails.help-request-received', ['item' => $item, 'suggestions' => \App\Support\PlanTrip::suggestions($answers)])->render();
        };
        $link = 'href="' . route('hotels.city', ['city' => 'rome']) . '"';
        $this->assertSame(1, substr_count($mail(['stay', 'food']), $link));
        $this->assertStringNotContainsString('/hotels', $mail(['food']));
        // başka önerisi olmayan şehirde de bağlantı çıkar
        $this->assertStringContainsString('href="' . route('hotels.city', ['city' => 'la-spezia']) . '"', $mail(['stay'], [6]));
        $this->assertStringNotContainsString('/hotels', $mail(['stay'], []));

        DB::table('settings')->where('key', 'travel_hotel_active')->update(['value' => '0']);
        $this->assertStringNotContainsString('/hotels', $mail(['stay']));
    }

    public function test_the_home_intro_has_a_hotels_card_and_button_in_every_language(): void
    {
        $this->preparePage();
        foreach (array_keys(config('laravellocalization.supportedLocales')) as $locale) {
            foreach (['hotels', 'hotels_desc', 'discover_hotels'] as $key) {
                $this->assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('tripspoiler-intro.' . $key, $locale), "$locale: $key");
            }
        }
        $html = view('components.tripspoiler-intro', ['counts' => ['cities' => 3, 'experiences' => 2, 'passes' => 1, 'stories' => 4]])->render();
        $this->assertStringContainsString(__('tripspoiler-intro.hotels_desc'), $html);
        $this->assertStringContainsString(__('tripspoiler-intro.discover_hotels'), $html);
    }
}
