<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use DateTimeInterface;
use App\Support\SitemapFiles;
use Illuminate\Support\Facades\Cache;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

/**
 * sitemap.xml = site haritası DİZİNİ: her dil ve içerik türü için ayrı, küçük bir harita (/sitemaps/en-blog.xml…).
 * Tek dosya 14 MB'ı bulmuştu (her sayfa her dilde + karşılıkları); arama motorları ve tarayıcılar küçük dosyaları
 * hızlı okur. Her adreste diğer dillerin hreflang karşılıkları durur (Google çok dilli siteler için önerir).
 * Yönlendiren adresler eklenmez. Haritalar hazır dosyadan verilir (App\Support\SitemapFiles; sitemap:build saatte bir
 * yeniler): Google hiçbir zaman haritanın hazırlanmasını beklemez.
 */
class SitemapController extends Controller
{
    public const TYPES = ['pages', 'cities', 'attractions', 'blog', 'activities', 'shop', 'holidays', 'distance'];

    /**
     * Dizinde listelenen diller. Google yeni ve az bağlantılı siteye az zaman ayırıyor: 12 dilde 10 bin adres verince
     * 2026-11'de yalnızca 152'si dizine girdi. Önce İngilizce sayfalar dizine girsin diye dizinde yalnızca İngilizce var.
     * Diğer dillerin haritaları (/sitemaps/de-blog.xml…) açık kalır ve hreflang karşılıkları İngilizce haritada durur;
     * dizine eklenen sayfa sayısı artınca buraya dil eklenir. Türkçe 2026-11-30'da eklendi: Türkçe aramalarda
     * ("Roma kart alınır mı" gibi) rakip az, yurt dışına giden Türk ziyaretçi çok.
     */
    public const INDEX_LOCALES = ['en', 'tr'];

    public function index()
    {
        return $this->xml(SitemapFiles::get('index', fn () => $this->renderIndex()));
    }

    /** Dizin (sitemap.xml) XML'i; <lastmod> haritanın gerçek son değişikliği */
    public function renderIndex(): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        $modified = [];
        foreach (array_intersect(self::INDEX_LOCALES, $this->locales()) as $locale) {
            foreach (self::TYPES as $type) {
                // Mağaza: yayında ürün yoksa haritada da yok
                if ($type === 'shop' && !\App\Support\Shop::available()) {
                    continue;
                }
                // Tatil Takvimi: panelde bilgi yoksa haritada da yok
                if ($type === 'holidays' && !\App\Support\Holidays::available()) {
                    continue;
                }
                $modified[$type] ??= self::lastModified($type);
                $out .= '  <sitemap><loc>'.$e(url("/sitemaps/{$locale}-{$type}.xml")).'</loc>'
                    .($modified[$type] ? '<lastmod>'.$e($modified[$type]->toAtomString()).'</lastmod>' : '')
                    .'</sitemap>'."\n";
            }
        }

        return $out.'</sitemapindex>';
    }

    /**
     * Dizindeki <lastmod>: o haritadaki sayfaların en son değişme anı (her dilde aynı). Google bu tarihe bakıp haritayı
     * yeniden okuyup okumayacağına karar verir; her saat "şimdi" yazmak tarihi anlamsız kılıyordu (Google güvenmeyi bırakır).
     * Sayfaları kendi tarihini taşımayan haritalarda (sabit sayfalar, tatil, karşılaştırma) tarih yazılmaz: yanlış tarih
     * vermektense hiç vermemek doğru (sitemaps.org'da isteğe bağlı).
     */
    public static function lastModified(string $type): ?\Illuminate\Support\Carbon
    {
        try {
            $value = match ($type) {
                'blog' => collect([
                    Blog::published()->whereNotNull('slug')->max('updated_at'),
                    Blog::published()->whereNotNull('slug')->max('published_at'),
                ])->filter()->max(),
                'activities' => Activity::visible()->whereNotNull('slug')->max('updated_at'),
                'cities' => City::visible()->whereNotNull('slug')->max('updated_at'),
                'attractions' => \App\Models\Attraction::visible()->max('updated_at'),
                'shop' => \App\Models\ShopProduct::visible()->max('updated_at'),
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }

        return $value ? \Illuminate\Support\Carbon::parse($value) : null;
    }

    public function show(string $locale, string $type)
    {
        abort_unless(in_array($locale, $this->locales(), true) && in_array($type, self::TYPES, true), 404);

        return $this->xml(SitemapFiles::get("{$locale}-{$type}", fn () => $this->render($locale, $type)));
    }

    /** Bir dilin bir türünün harita XML'i (sitemap:build da bunu yazar) */
    public function render(string $locale, string $type): string
    {
        return $this->build($locale, $type)->render();
    }

    /**
     * Google News site haritası: son 2 günde yayınlanan TÜM yazılar (haber/rehber ayrımı yok — kullanıcı isteği;
     * hangisini Haberler'de göstereceğine Google karar verir). Google News yalnızca 48 saati okur; o aralıkta yazı yoksa en yeni 3 yazı yazılır (boş harita hata sayılıyor).
     * Her haber İngilizce ve (çevirisi varsa) Türkçe adresiyle, yayın adı ve tarihiyle yazılır. 10 dakika önbellekte.
     */
    public function news()
    {
        $xml = Cache::remember('sitemap-news.xml', now()->addMinutes(10), function () {
            $e = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $out = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
                .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">'."\n";
            $posts = Blog::published()->whereNotNull('slug')
                ->where(fn ($q) => $q->where('published_at', '>=', now()->subDays(2))
                    ->orWhere(fn ($q) => $q->whereNull('published_at')->where('created_at', '>=', now()->subDays(2))))
                ->latest('published_at')->limit(500)->get();
            // Son 2 günde yazı yoksa boş harita gitmesin (Search Console boş haritayı hata sayar): en yeni 3 yazı yazılır.
            if ($posts->isEmpty()) {
                $posts = Blog::published()->whereNotNull('slug')->latest('published_at')->latest('created_at')->limit(3)->get();
            }
            foreach ($posts as $post) {
                foreach (array_intersect(self::INDEX_LOCALES, $this->locales()) as $locale) {
                    $title = $post->getTranslation('title', $locale, false);
                    // Bu dilde tam çevrilmemiş yazı (App\Support\Translated) haritaya girmez: sayfası noindex
                    if (blank($title) || !\App\Support\Translated::isComplete($post, $locale)) {
                        continue;
                    }
                    $url = LaravelLocalization::getLocalizedURL($locale, route('blog.show', ['slug' => $post->localSlug($locale)], false), [], true);
                    $out .= '<url><loc>'.$e($url).'</loc><news:news><news:publication><news:name>TripSpoiler</news:name>'
                        .'<news:language>'.$e($locale).'</news:language></news:publication>'
                        .'<news:publication_date>'.$e(($post->published_at ?? $post->created_at)->toAtomString()).'</news:publication_date>'
                        .'<news:title>'.$e($title).'</news:title></news:news></url>'."\n";
                }
            }

            return $out.'</urlset>';
        });

        return $this->xml($xml);
    }

    private function xml(string $xml)
    {
        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** @return list<string> */
    public function locales(): array
    {
        return array_keys(LaravelLocalization::getSupportedLocales());
    }

    private function build(string $only, string $type): Sitemap
    {
        $sitemap = Sitemap::create();
        $locales = $this->locales();

        // $images: Google Görseller için sayfadaki resimler (mutlak adres)
        // $path: adres ya da dile göre adres veren fonksiyon (yazı / aktivite: her dilin kendi slug'ı)
        // Bu haritaya yalnızca $only dilinin adresi yazılır; diğer diller hreflang karşılığı olarak eklenir.
        // $complete: kaydın tam çevrildiği diller (App\Support\Translated). Verilirse $only bu dilde değilse adres yazılmaz,
        // hreflang'da yalnızca bu diller (+ x-default en) durur; sayfadaki hreflang listesiyle aynı.
        $add = function (string|\Closure $path, float $priority, string $frequency, ?DateTimeInterface $modified = null, array $images = [], ?array $complete = null) use ($sitemap, $locales, $only) {
            if ($complete !== null && !in_array($only, $complete, true)) {
                return;
            }
            $urls = collect($complete === null ? $locales : array_values(array_intersect($locales, $complete)))->mapWithKeys(fn ($locale) => [$locale => LaravelLocalization::getLocalizedURL($locale, $path instanceof \Closure ? $path($locale) : $path, [], true)]);

            $tag = Url::create($urls[$only])->setPriority($priority)->setChangeFrequency($frequency);
            if ($modified) {
                $tag->setLastModificationDate($modified);
            }
            foreach ($urls as $alternateLocale => $alternateUrl) {
                $tag->addAlternate($alternateUrl, $alternateLocale);
            }
            $tag->addAlternate($urls['en'] ?? $urls->first(), 'x-default');
            foreach (array_filter($images) as $image) {
                $tag->addImage(url($image));
            }
            $sitemap->add($tag);
        };

        match ($type) {
            'pages' => $this->pages($add),
            'cities' => $this->cities($add),
            'attractions' => $this->attractions($add),
            'blog' => $this->blog($add),
            'activities' => $this->activities($add),
            'shop' => $this->shop($add),
            'holidays' => $this->holidays($add),
            'distance' => $this->distance($add),
        };

        return $sitemap;
    }

    private function pages(\Closure $add): void
    {
        $add(route('home', [], false), 1.0, Url::CHANGE_FREQUENCY_DAILY);
        $add(route('activities.index', [], false), 0.8, Url::CHANGE_FREQUENCY_WEEKLY);
        $add(route('blog.index', [], false), 0.7, Url::CHANGE_FREQUENCY_WEEKLY);
        $add(route('blog.news', [], false), 0.6, Url::CHANGE_FREQUENCY_DAILY);
        // şehirlerin yazı listeleri (/blog/city/…): yalnızca kendi yazısı olan şehirler
        foreach (\App\Models\City::visible()->whereHas('blogs', fn ($q) => $q->published()->guides())->pluck('slug') as $slug) {
            $add(route('blog.city', ['city' => $slug], false), 0.6, Url::CHANGE_FREQUENCY_WEEKLY);
        }
        $add(route('reviews.index', [], false), 0.5, Url::CHANGE_FREQUENCY_WEEKLY);
        $add(route('about', [], false), 0.5, Url::CHANGE_FREQUENCY_MONTHLY);
        $add(route('contact', [], false), 0.4, Url::CHANGE_FREQUENCY_YEARLY);
        $add(route('collaborate', [], false), 0.5, Url::CHANGE_FREQUENCY_MONTHLY);
        if (\App\Support\PlanTrip::available()) {
            $add(route('plan', [], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY);
        }
        if (\App\Support\TravelLinks::available('hotel')) {
            $add(route('hotels.index', [], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY);
            // şehirlerin otel sayfaları: yalnızca "Nerede kalınır" yazısı olanlar (diğerleri noindex), yazının tam çevrildiği dillerde
            $stay = HotelController::staySections();
            // Google Görseller: sayfada görünen, şehrin kendi banner'ı (genel resim değil) + yazının resmi. Aktiviteler'in şehir
            // banner'ı yalnızca Oteller'e hiç genel resim yüklenmemişse görünür (PageBanner::urls)
            $banners = \App\Models\PageBanner::whereIn('page_key', ['hotels', 'activities'])->whereNotNull('image')->get(['page_key', 'city_id', 'image']);
            $general = $banners->contains(fn ($row) => $row->page_key === 'hotels' && $row->city_id === null);
            $banners = $banners->whereNotNull('city_id')->when($general, fn ($rows) => $rows->where('page_key', 'hotels'))
                ->sortBy(fn ($row) => $row->page_key === 'hotels')->pluck('image', 'city_id');
            foreach (City::visible()->whereNotNull('slug')->whereIn('id', $stay->keys())->orderBy('id')->get(['id', 'slug']) as $city) {
                $add(route('hotels.city', ['city' => $city->slug], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY, $stay[$city->id]->updated_at,
                    [$banners->has($city->id) ? \App\Models\ActivityImage::mediaUrl($banners[$city->id], 'md') : null, $stay[$city->id]->imageUrl()],
                    \App\Support\Translated::locales($stay[$city->id]));
            }
        }
        $add(route('privacy', [], false), 0.3, Url::CHANGE_FREQUENCY_YEARLY, complete: \App\Support\Translated::langFileLocales('privacy-page'));
        $add(route('rates', [], false), 0.4, Url::CHANGE_FREQUENCY_DAILY);
        $add(route('weather', [], false), 0.5, Url::CHANGE_FREQUENCY_DAILY);
        $add(route('time', [], false), 0.5, Url::CHANGE_FREQUENCY_MONTHLY);
        if (\App\Models\Campaign::liveCount() > 0) {
            $add(route('campaigns', [], false), 0.6, Url::CHANGE_FREQUENCY_WEEKLY);
        }
    }

    /** Şehir karşılaştırma: giriş sayfası + seçilmiş çiftler (en yakın 3 komşu + en yakın merkez + merkezler arası; App\Support\CityPairs) */
    private function distance(\Closure $add): void
    {
        $add(route('distance.index', [], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY);
        foreach (array_keys(\App\Support\CityPairs::indexed()) as $key) {
            [$from, $to] = explode('|', $key);
            $add(route('distance.show', ['from' => $from, 'to' => $to], false), 0.4, Url::CHANGE_FREQUENCY_MONTHLY);
        }
    }

    /** Tatil Takvimi: giriş sayfası + sitede şehri olan ülkelerin bu yılı ve sonrası (Holidays::isIndexed; diğerleri noindex) */
    private function holidays(\Closure $add): void
    {
        $add(route('holidays.index', [], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY);
        foreach (\App\Support\Holidays::countries() as $country) {
            foreach (array_filter($country->years, fn ($year) => \App\Support\Holidays::isIndexed($country, $year)) as $year) {
                $add(route('holidays.show', ['country' => $country->slug, 'year' => $year], false), 0.5, Url::CHANGE_FREQUENCY_MONTHLY);
            }
        }
    }

    private function cities(\Closure $add): void
    {
        // Google Görseller: şehrin kendi üst resmi (genel resim değil) + yazılmış rehber bölümlerinin resimleri
        $banners = \App\Models\PageBanner::where('page_key', 'cities')->whereNotNull('city_id')->whereNotNull('image')->pluck('image', 'city_id');
        $sections = \App\Models\CityGuideSection::where('active', true)->whereNotNull('image_path')->with('topic')->get()
            ->filter(fn ($section) => $section->topic && $section->isWritten())
            ->groupBy('city_id');

        // Rehber çevirisi (Translated::cityLocales): şehrin girişi ve açık, İngilizcesi yazılmış bölümleri
        $guides = \App\Models\CityGuide::all()->keyBy('city_id');
        $written = \App\Support\Translated::writtenSections(\App\Models\CityGuideSection::where('active', true)->with('topic')->get())->groupBy('city_id');

        // içi boş şehir (rehber, yer, aktivite yok) noindex: haritaya da yazılmaz (InternalLinks::hubCityIds)
        $hubs = \App\Support\InternalLinks::hubCityIds();
        foreach (City::visible()->whereNotNull('slug')->whereIn('id', $hubs)->get(['id', 'slug', 'latitude', 'updated_at']) as $city) {
            // Şehre özel hava durumu ve saat sayfaları (?city=) haritaya yazılmaz: satış getirmiyorlar ve
            // Google'ın siteye ayırdığı az zamanı şehir, yer, ürün ve blog sayfalarına bırakıyoruz.
            $images = collect([$banners->has($city->id) ? \App\Models\ActivityImage::mediaUrl($banners[$city->id], 'md') : null])
                ->merge(($sections[$city->id] ?? collect())->map(fn ($section) => $section->imageUrl()))
                ->filter()->unique()->take(10)->all();
            $add(route('cities.show', ['slug' => $city->slug], false), 0.7, Url::CHANGE_FREQUENCY_MONTHLY, $city->updated_at, $images,
                \App\Support\Translated::cityLocales($guides->get($city->id), $written->get($city->id, collect())));
        }
    }

    private function attractions(\Closure $add): void
    {
        foreach (\App\Models\Attraction::visible()->get() as $place) {
            $add(route('attractions.show', ['slug' => $place->slug], false), 0.8, Url::CHANGE_FREQUENCY_WEEKLY, $place->updated_at, [$place->imageUrl()],
                \App\Support\Translated::locales($place));
        }
    }

    private function blog(\Closure $add): void
    {
        // Google Görseller: kapak + yazının resim galerisi
        $gallery = Blog::hasGallery();
        foreach (Blog::published()->whereNotNull('slug')->when($gallery, fn ($q) => $q->with('images'))->get() as $post) {
            // galeri sayfada yalnızca kapak varsa görünür (blog/show)
            $images = collect([$post->coverUrl()])->merge($gallery && $post->coverUrl() ? $post->images->map(fn ($image) => $image->url()) : [])->filter()->unique()->take(10)->all();
            $add(fn ($locale) => route('blog.show', ['slug' => $post->localSlug($locale)], false), 0.6, Url::CHANGE_FREQUENCY_MONTHLY, $post->updated_at ?? $post->published_at, $images,
                \App\Support\Translated::locales($post));
        }
    }

    private function shop(\Closure $add): void
    {
        if (!\App\Support\Shop::available()) {
            return;
        }
        $add(route('shop.index', [], false), 0.6, Url::CHANGE_FREQUENCY_WEEKLY);
        foreach (\App\Models\ShopProduct::visible()->with('images')->get() as $product) {
            $add(fn ($locale) => route('shop.show', ['slug' => $product->localSlug($locale)], false), 0.6, Url::CHANGE_FREQUENCY_WEEKLY, $product->updated_at,
                $product->images->take(10)->map(fn ($image) => $image->url())->all(), \App\Support\Translated::locales($product));
        }
    }

    /**
     * Ürünler + şehirlerin ürün listeleri (/activities/city/{şehir}, "Things to do in …"). Listeler ayrı harita yerine
     * buraya yazılır: sayfa ürünlerden oluşur, tarihi de şehrin en son değişen ürünü. Böylece dizindeki tarih (bütün
     * ürünlerin en sonu) iki tür sayfa için de doğru kalır. Yalnızca görünür ürünü olan şehirler (boş şehir yönlenir).
     */
    private function activities(\Closure $add): void
    {
        // Google Görseller: şehrin aktiviteler sayfası için yüklenmiş kendi banner'ı (genel resim değil)
        $banners = \App\Models\PageBanner::where('page_key', 'activities')->whereNotNull('city_id')->whereNotNull('image')->pluck('image', 'city_id');
        $latest = Activity::visible()->groupBy('city_id')->selectRaw('city_id, MAX(activities.updated_at) as latest')->pluck('latest', 'city_id');
        foreach (City::visible()->whereNotNull('slug')->whereIn('id', $latest->keys())->orderBy('id')->get(['id', 'slug']) as $city) {
            $add(route('activities.city', ['city' => $city->slug], false), 0.8, Url::CHANGE_FREQUENCY_WEEKLY,
                $latest[$city->id] ? \Illuminate\Support\Carbon::parse($latest[$city->id]) : null,
                [$banners->has($city->id) ? \App\Models\ActivityImage::mediaUrl($banners[$city->id], 'md') : null]);
        }

        foreach (Activity::visible()->with('images')->whereNotNull('slug')->get() as $activity) {
            $add(fn ($locale) => route('activities.show', ['slug' => $activity->localSlug($locale)], false), 0.7, Url::CHANGE_FREQUENCY_WEEKLY, $activity->updated_at,
                $activity->images->take(10)->map(fn ($image) => $image->url())->all(), \App\Support\Translated::locales($activity));
        }
    }
}
