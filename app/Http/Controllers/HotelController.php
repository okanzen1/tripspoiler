<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\CityGuideSection;
use App\Models\PageBanner;
use App\Support\Stays;
use App\Support\Translated;
use App\Support\TravelLinks;
use Illuminate\Support\Collection;

/**
 * Oteller: Aktiviteler gibi şehir şehir (/hotels son seçilen şehir, ilk kez gelende defaultCity, /hotels/city/{şehir} kalıcı adres). Kartlar sayfa
 * açıldıktan sonra …/list'ten gelir (Stays). Fiyat yazılmaz, satış yapılmaz. Panelden kapalıysa 404 (App\Support\TravelLinks).
 */
class HotelController extends Controller
{
    public function index()
    {
        return $this->listing(null);
    }

    public function city(string $city)
    {
        return $this->listing($city);
    }

    /** Otel kartları (parça HTML): saklanmaz, arama motoruna kapalı */
    public function cards(string $city)
    {
        abort_unless(TravelLinks::available(TravelLinks::HOTEL), 404);
        $city = City::visible()->with('country')->where('slug', $city)->firstOrFail();

        return response()->view('hotels.cards', ['city' => $city, 'stays' => Stays::forCity($city)])
            ->withHeaders(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    private function listing(?string $slug)
    {
        abort_unless(TravelLinks::available(TravelLinks::HOTEL), 404);

        $cities = City::visible()->with('country')->orderByDesc('population')->get();
        $city = $slug !== null
            ? $cities->firstWhere('slug', $slug)
            : ($cities->firstWhere('id', (int) session('selected_city_id')) ?? self::defaultCity($cities));
        abort_unless($city, 404);

        // Ziyaretçi şehir seçmediyse varsayılan şehir hatırlanmaz: Aktiviteler vb. kendi varsayılanıyla açılmaya devam eder
        if ($slug !== null) {
            session(['selected_city_id' => $city->id]);
            request()->attributes->set('page_cache_session', ['selected_city_id' => $city->id]);
        }

        // Şehrin "Nerede kalınır" rehber yazısı. Şehir sayfasında (/hotels/city/…) sayfanın kendi metnidir: varsa sayfa dizine
        // girer ve yalnızca yazının tam çevrildiği dillerde gösterilir (App\Support\Translated); yoksa noindex.
        // Genel sayfada (/hotels) seçili şehrinki görünür; yazı bu dile çevrilmemişse çıkmaz (sayfanın dizinini etkilemez)
        $staySection = self::staySections($city->id)->first();
        if ($staySection && $slug !== null) {
            Translated::forPage($staySection);
        } elseif ($staySection && !in_array(app()->getLocale(), Translated::locales($staySection), true)) {
            $staySection = null;
        }

        // Banner (panel: Sayfalar › Oteller › Banner resimleri); resim yüklenmemişse Aktiviteler'inki
        $banner = PageBanner::urls('hotels', $city->id, 'activities');

        // /hotels yapısal verisindeki şehir listesi: "Nerede kalınır" bölümü açık (sayfası dizinde) en büyük şehirler.
        // Yalnızca numaralar okunur, yazıların kendisi değil (sayfa önbellekte değil)
        $listed = $slug === null
            ? CityGuideSection::where('active', true)->whereNotNull('content')->whereHas('topic', fn ($q) => $q->where('key', 'stay'))->pluck('city_id')
            : collect();

        return view('hotels.index', [
            'cities' => $cities,
            'listedCities' => $cities->whereIn('id', $listed)->take(50)->values(),
            'city' => $city,
            'isCityPage' => $slug !== null,
            'staySection' => $staySection,
            'hasList' => Stays::configured(),
            'banner' => $banner['desktop'],
            'bannerMobile' => $banner['mobile'],
            'bannerFocus' => $banner['focus'],
            'hasGuide' => in_array($city->id, CityController::guideCityIds(), true),
            'hasBlog' => \App\Models\Blog::published()->where('city_id', $city->id)->exists(),
        ]);
    }

    /**
     * Şehir seçmemiş ziyaretçinin otel şehri: Türkçede İstanbul, diğer dillerde Paris; görünür değilse en kalabalık şehir.
     * Yalnızca dile bakar (oturuma değil): ana sayfanın Oteller alanı da bunu kullanır ve o sayfa önbellektedir.
     *
     * @param  Collection<int, City>|null  $cities  hazır görünür şehirler (kalabalıktan aza)
     */
    public static function defaultCity(?Collection $cities = null): ?City
    {
        $slug = app()->getLocale() === 'tr' ? 'istanbul' : 'paris';

        return $cities
            ? ($cities->firstWhere('slug', $slug) ?? $cities->first())
            : (City::visible()->with('country')->where('slug', $slug)->first() ?? City::visible()->with('country')->orderByDesc('population')->first());
    }

    /**
     * Açık ve (İngilizcesi) yazılmış "Nerede kalınır" rehber bölümleri, şehir numarasıyla. Şehir otel sayfasının dizine
     * girmesi ve site haritası (SitemapController) aynı listeye bakar.
     *
     * @return Collection<int, CityGuideSection>
     */
    public static function staySections(?int $cityId = null): Collection
    {
        return Translated::writtenSections(CityGuideSection::where('active', true)
            ->whereHas('topic', fn ($q) => $q->where('key', 'stay'))
            ->when($cityId, fn ($q) => $q->where('city_id', $cityId))
            ->with('topic')->get())->keyBy('city_id');
    }
}
