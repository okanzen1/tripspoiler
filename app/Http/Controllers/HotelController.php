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
 * Oteller: Aktiviteler gibi şehir şehir (/hotels son seçilen şehir, /hotels/city/{şehir} kalıcı adres). Kartlar sayfa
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
            : ($cities->firstWhere('id', (int) session('selected_city_id')) ?? $cities->first());
        abort_unless($city, 404);

        session(['selected_city_id' => $city->id]);
        if ($slug !== null) {
            request()->attributes->set('page_cache_session', ['selected_city_id' => $city->id]);
        }

        // Şehrin "Nerede kalınır" rehber yazısı: şehir sayfasının kendi metni. Yazı varsa sayfa dizine girer ve yalnızca
        // yazının tam çevrildiği dillerde gösterilir (App\Support\Translated); yoksa noindex
        $staySection = $slug !== null ? self::staySections($city->id)->first() : null;
        if ($staySection) {
            Translated::forPage($staySection);
        }

        // Banner (panel: Sayfalar › Oteller › Banner resimleri); resim yüklenmemişse Aktiviteler'inki
        $banner = PageBanner::urls('hotels', $city->id, 'activities');

        return view('hotels.index', [
            'cities' => $cities,
            'city' => $city,
            'isCityPage' => $slug !== null,
            'staySection' => $staySection,
            'banner' => $banner['desktop'],
            'bannerMobile' => $banner['mobile'],
            'bannerFocus' => $banner['focus'],
            'hasGuide' => in_array($city->id, CityController::guideCityIds(), true),
            'hasBlog' => \App\Models\Blog::published()->where('city_id', $city->id)->exists(),
        ]);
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
