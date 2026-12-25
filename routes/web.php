<?php

use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Illuminate\Http\Request;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\NewsletterSubscribeController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\ReviewController;


/*
|--------------------------------------------------------------------------
| Global Routes
|--------------------------------------------------------------------------
*/

Route::get('/sitemap.xml', [SitemapController::class, 'index']);
// Google News haritası: son 2 günün haber yazıları
Route::get('/news-sitemap.xml', [SitemapController::class, 'news']);
// Dil ve türe göre alt haritalar (sitemap.xml bunları listeler)
Route::get('/sitemaps/{locale}-{type}.xml', [SitemapController::class, 'show'])->where(['locale' => '[a-z]{2}', 'type' => '[a-z]+']);
// Yapay zekâ asistanları için site özeti (llmstxt.org)
Route::get('/llms.txt', [\App\Http\Controllers\LlmsController::class, 'index']);
// Analitik (resources/js/track.js): sayfa görüntüleme ve partner bağlantısına tıklama
Route::post('/t/view', [\App\Http\Controllers\TrackViewController::class, 'store'])->middleware('throttle:120,1')->name('track.view');
Route::post('/t/click', [\App\Http\Controllers\TrackClickController::class, 'store'])->middleware('throttle:60,1')->name('track.click');
Route::post('/t/leave', [\App\Http\Controllers\TrackLeaveController::class, 'store'])->middleware('throttle:120,1')->name('track.leave');
// döviz kuru şeridindeki dünya hava durumu (sayfa açıldıktan sonra arka planda yüklenir)
Route::get('/w/ticker', [\App\Http\Controllers\WeatherTickerController::class, 'index'])->middleware('throttle:60,1')->name('weather.ticker');
// Sayfa içi aramaların her dildeki ad metinleri (şehir seçicileri, blog araması): ziyaretçi seçiciyi açınca / yazınca iner.
// Oturum / çerez yok, herkese aynı cevap (App\Http\Controllers\SearchIndexController)
Route::withoutMiddleware('web')->prefix('si')->name('search-index.')->group(function () {
    Route::get('/cities-{locale}.json', [\App\Http\Controllers\SearchIndexController::class, 'cities'])->where('locale', '[a-z]{2}')->name('cities');
    Route::get('/blogs-{locale}-{list}.json', [\App\Http\Controllers\SearchIndexController::class, 'blogs'])->where(['locale' => '[a-z]{2}', 'list' => 'news|[0-9]+'])->name('blogs');
});
// Gömülebilir araçlar (başka siteler iframe ile koyar, App\Http\Controllers\EmbedController): dil öneki yok (?lang=),
// "web" grubu yok: oturum / çerez / CSRF yazılmaz, hazır HTML dosya önbelleğinden verilir. iframe izni SecurityHeaders'ta
Route::withoutMiddleware('web')->middleware(\App\Http\Middleware\RecordEmbedUse::class)->prefix('embed')->name('embed.')->group(function () {
    Route::get('/holidays/{country}/{year?}', [\App\Http\Controllers\EmbedController::class, 'holidays'])->where(['country' => '[a-z0-9-]+', 'year' => '20[0-9]{2}'])->name('holidays');
    Route::get('/time/{city}', [\App\Http\Controllers\EmbedController::class, 'time'])->where('city', '[a-z0-9-]+')->name('time');
    Route::get('/distance/{from}/{to}', [\App\Http\Controllers\EmbedController::class, 'distance'])->where(['from' => '[a-z0-9-]+', 'to' => '[a-z0-9-]+'])->name('distance');
    // içerik kutuları: rehber yazısı, şehrin rehberleri, şehirde yapılacaklar, tek aktivite (fiyat / partner bağlantısı yok)
    Route::get('/guide/{post}', [\App\Http\Controllers\EmbedController::class, 'guide'])->where('post', '[^/]{1,200}')->name('guide');
    Route::get('/city-guides/{city}', [\App\Http\Controllers\EmbedController::class, 'cityGuides'])->where('city', '[a-z0-9-]+')->name('city-guides');
    Route::get('/things-to-do/{city}', [\App\Http\Controllers\EmbedController::class, 'thingsToDo'])->where('city', '[a-z0-9-]+')->name('things-to-do');
    Route::get('/activity/{activity}', [\App\Http\Controllers\EmbedController::class, 'activity'])->where('activity', '[^/]{1,200}')->name('activity');
});
// Bülten onay linki (maildeki imzalı link; dil önekinin dışında, yönlendirme imzayı bozmasın)
Route::get('/newsletter/confirm', [NewsletterSubscribeController::class, 'confirm'])->middleware(['signed', 'throttle:20,1'])->name('newsletter.confirm');


/*
|--------------------------------------------------------------------------
| Localized Routes
|--------------------------------------------------------------------------
*/

Route::group(
    [
        'prefix' => LaravelLocalization::setLocale(),
        'middleware' => [
            'localeSessionRedirect',
            'localizationRedirect',
            'localeViewPath'
        ]
    ],
    function () {

        /*
    |--------------------------------------------------------------------------
    | Home
    |--------------------------------------------------------------------------
    */

        Route::get('/', [HomeController::class, 'index'])->name('home');


        /*
    |--------------------------------------------------------------------------
    | Activities
    |--------------------------------------------------------------------------
    */

        Route::prefix('activities')->name('activities.')->group(function () {

            Route::get('/', [ActivityController::class, 'index'])->name('index');

            // şehrin ürün listesi ("Things to do in …"; kalıcı adres, eski ?city= buraya yönlenir). {slug} yakalayıcısından
            // önce durmalı. Ürün adresleri Str::slug ile üretildiği için "/" içermez: city/… hiçbir ürünün adresi olamaz
            Route::get('city/{city}', [ActivityController::class, 'city'])->name('city')->where('city', '[a-z0-9-]+');

            Route::get('{slug}', [ActivityController::class, 'show'])
                ->name('show')
                ->where('slug', '.*');
        });


        /*
    |--------------------------------------------------------------------------
    | Shop (satış yok: seçtiğimiz ürünleri tanıtırız, ziyaretçi talep gönderir)
    |--------------------------------------------------------------------------
    */

        Route::prefix('shop')->name('shop.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ShopController::class, 'index'])->name('index');
            // Talep: sayfa yenilenmeden (JSON); "Talebimi sorgula" numara + e-posta
            Route::post('status', [\App\Http\Controllers\ShopRequestController::class, 'status'])->name('status')->middleware('throttle:10,1');
            Route::get('{slug}', [\App\Http\Controllers\ShopController::class, 'show'])->name('show')->where('slug', '[a-z0-9-]+');
            Route::post('{slug}/request', [\App\Http\Controllers\ShopRequestController::class, 'store'])->name('request')->where('slug', '[a-z0-9-]+')->middleware('throttle:5,1');
        });


        /*
    |--------------------------------------------------------------------------
    | Cities
    |--------------------------------------------------------------------------
    */

        // Yer sayfaları (panel: Yerler)
        Route::get('/attractions/{slug}', [\App\Http\Controllers\AttractionController::class, 'show'])
            ->name('attractions.show')->where('slug', '[a-z0-9-]+');

        Route::prefix('cities')->name('cities.')->group(function () {

            Route::get('/', [CityController::class, 'index'])->name('index');

            Route::get('{slug}', [CityController::class, 'show'])
                ->name('show')
                ->where('slug', '.*');
        });


        /*
    |--------------------------------------------------------------------------
    | Blog
    |--------------------------------------------------------------------------
    */

        Route::prefix('blog')->name('blog.')->group(function () {

            Route::get('/', [BlogController::class, 'index'])->name('index');

            // RSS akışı (Google News, Microsoft Start, Flipboard, Feedly…): yazı adresinden önce tanımlı olmalı
            Route::get('feed', [\App\Http\Controllers\BlogFeedController::class, 'index'])->name('feed');

            // Travel News: güncel seyahat haberleri (şehir listelerinden ayrı)
            Route::get('travel-news', [BlogController::class, 'news'])->name('news');

            // şehrin yazı listesi (kalıcı adres; eski ?city_id= buraya yönlenir)
            Route::get('city/{city}', [BlogController::class, 'city'])->name('city')->where('city', '[a-z0-9-]+');

            Route::get('{slug}', [BlogController::class, 'show'])
                ->name('show')
                ->where('slug', '.*');
        });


        /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    */

        Route::get('/search', [SearchController::class, 'search'])
            ->name('search')
            ->middleware('throttle:90,1')
            // yazarken sık gelir, herkese aynı cevap: oturum okunup yazılmaz, çerez verilmez
            ->withoutMiddleware([\Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
                \Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class,
                \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, \App\Http\Middleware\PageCache::class]);

        // tam sonuç sayfası (Enter / "Tüm sonuçlar"); Google'a kapalı
        Route::get('/search/results', [SearchController::class, 'results'])
            ->name('search.results')
            ->middleware('throttle:60,1');


        /*
    |--------------------------------------------------------------------------
    | Newsletter
    |--------------------------------------------------------------------------
    */

        Route::post('/newsletter/subscribe', [NewsletterSubscribeController::class, 'store'])
            ->name('newsletter.subscribe')
            ->middleware('throttle:5,1');


        /*
    |--------------------------------------------------------------------------
    | Static Pages
    |--------------------------------------------------------------------------
    */

        Route::view('/privacy', 'other.privacy')->name('privacy');

        // Kullanım koşulları: menüde ve site haritasında yok; TikTok uygulama başvurusu için adres (tripspoiler.com/en/terms)
        Route::view('/terms', 'other.terms')->name('terms');

        // Yapay zekâ bağlantısı belgesi: Claude/ChatGPT dizin başvurularında "documentation URL" (tripspoiler.com/en/ai-assistants)
        Route::view('/ai-assistants', 'other.connector')->name('connector');

        Route::view('/exchange-rates', 'other.rates')->name('rates');

        Route::get('/campaigns', [\App\Http\Controllers\CampaignController::class, 'index'])->name('campaigns');

        Route::get('/weather', [\App\Http\Controllers\WeatherController::class, 'index'])->name('weather');

        Route::get('/time', [\App\Http\Controllers\TimeController::class, 'index'])->name('time');

        // Tatil Takvimi: ülke ülke resmi tatiller ve uzun hafta sonları (bilgi panelden, App\Support\Holidays)
        Route::get('/holidays', [\App\Http\Controllers\HolidayController::class, 'index'])->name('holidays.index');
        Route::get('/holidays/{country}', [\App\Http\Controllers\HolidayController::class, 'country'])->where('country', '[a-z0-9-]+')->name('holidays.country');
        // Şehir karşılaştırma: uzaklık, uçuş süresi, saat farkı, iki şehir yan yana (App\Support\CityPairs)
        Route::get('/distance', [\App\Http\Controllers\DistanceController::class, 'index'])->name('distance.index');
        Route::get('/distance/{from}/{to}', [\App\Http\Controllers\DistanceController::class, 'show'])->where(['from' => '[a-z0-9-]+', 'to' => '[a-z0-9-]+'])->name('distance.show');
        Route::get('/holidays/{country}/{year}', [\App\Http\Controllers\HolidayController::class, 'show'])->where(['country' => '[a-z0-9-]+', 'year' => '20[0-9]{2}'])->name('holidays.show');

        // Ücretsiz araçlar sayfası: sitelerin gömebileceği kutular (tatil, saat, mesafe), önizleme + kopyalanacak kod
        Route::get('/widgets', [\App\Http\Controllers\EmbedController::class, 'widgets'])->name('widgets');

        // Oteller: aktiviteler gibi şehir şehir (panelden kapalıysa 404; App\Support\TravelLinks). Kartlar sayfa açılınca
        // …/list adresinden gelir (ortağın canlı listesi, kaydedilmez; App\Support\Stays)
        Route::prefix('hotels')->name('hotels.')->group(function () {
            Route::get('/', [\App\Http\Controllers\HotelController::class, 'index'])->name('index');
            Route::get('city/{city}', [\App\Http\Controllers\HotelController::class, 'city'])->name('city')->where('city', '[a-z0-9-]+');
            Route::get('city/{city}/list', [\App\Http\Controllers\HotelController::class, 'cards'])->name('list')->where('city', '[a-z0-9-]+')->middleware('throttle:30,1');
        });

        Route::view('/about', 'other.about')->name('about');

        // Yazar adresi tahmin edenler (/authors, /author, /author/ad): ayrı yazar sayfası yok, yazar Editör Ekibi;
        // 404 yerine Hakkımızda › Editör ekibi bölümüne kalıcı yönlenir (BlogPosting.author.url ile aynı yer)
        Route::get('/{authors}', fn () => redirect()->to(route('about') . '#editorial-team', 301))
            ->where('authors', 'authors?(/[a-z0-9-]+)?')->name('authors.redirect');

        // İş birliği: tur/ürün listelemek, misafir yazı yazmak isteyenleri iletişim formuna yönlendirir (para yok)
        Route::view('/collaborate', 'other.collaborate')->name('collaborate');

        // Gezi planı: misafir ne istediğini anlatır, yardım talebi bırakır (App\Http\Controllers\PlanController)
        Route::get('/plan-your-trip', [\App\Http\Controllers\PlanController::class, 'show'])->name('plan');
        Route::post('/plan-your-trip', [\App\Http\Controllers\PlanController::class, 'store'])->name('plan.store')->middleware('throttle:5,1');
        Route::post('/plan-your-trip/status', [\App\Http\Controllers\PlanController::class, 'status'])->name('plan.status')->middleware('throttle:10,1');

        Route::view('/contact', 'other.contact')->name('contact');

        Route::post('/contact', [ContactController::class, 'submit'])
            ->name('contact.submit')
            ->middleware('throttle:5,1');

        /*
    |--------------------------------------------------------------------------
    | Reviews
    |--------------------------------------------------------------------------
    */
        Route::post('/reviews/go', [ReviewController::class, 'go'])->middleware('throttle:30,1')->name('reviews.go');
        Route::get('/reviews', [ReviewController::class, 'index'])->name('reviews.index');
        Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:5,1')->name('reviews.store');


        Route::post('/set-city', function (Request $request) {
            $data = $request->validate(['city_id' => ['required', 'integer', 'min:1']]);
            session(['selected_city_id' => (int) $data['city_id']]);
            return response()->json(['ok' => true]);
        })->middleware('throttle:30,1');
    }

);
