<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\City;
use App\Models\Activity;

class ActivityController extends Controller
{
    /**
     * Aktiviteler: seçili şehrin ürünleri. Şehrin listesinin kalıcı adresi /activities/city/{şehir} (city());
     * /activities ziyaretçinin son seçtiği şehri gösterir. Eski ?city= adresleri kalıcı adrese 301 ile yönlenir, diğer
     * parametreler (?page=, ?type=…) korunur: Google çerez taşımadığı ve ?city= adresleri haritada olmadığı için
     * "Things to do in …" sayfalarını neredeyse hiç görmüyordu (blogdaki d3af8ae ile aynı düzen).
     */
    public function index(Request $request)
    {
        if ($request->has('city')) {
            $requested = $request->query('city');
            $old = is_string($requested) && $requested !== '' ? City::visible()->where('slug', $requested)->first() : null;
            $rest = \Illuminate\Support\Arr::except($request->query(), ['city']);
            $query = $rest ? '?' . http_build_query($rest) : '';
            // ürünü olan şehir: kalıcı adrese (tek adımda); ürünü olmayan şehir: şimdilik aktiviteler sayfasına (geçici,
            // ürün eklenince kalıcı adres açılır); olmayan / gizli şehir: parametresiz aktiviteler sayfasına
            if ($old && Activity::visible()->where('city_id', $old->id)->exists()) {
                return redirect()->to(route('activities.city', ['city' => $old->slug]) . $query, 301);
            }

            return redirect()->to(route('activities.index') . $query, $old ? 302 : 301);
        }

        return $this->listing(null);
    }

    /** Şehrin ürün listesi (kalıcı adres): olmayan şehir 404, ürünü olmayan (görünür) şehir aktiviteler sayfasına */
    public function city(string $city)
    {
        return $this->listing($city);
    }

    /** Kalıcı şehir adresi (iç bağlantılar): ürünü olmayan şehirde (yönlendirme olmasın) aktiviteler sayfası */
    public static function cityUrl(?City $city): string
    {
        return $city && Activity::visible()->where('city_id', $city->id)->exists()
            ? route('activities.city', ['city' => $city->slug])
            : route('activities.index');
    }

    private function listing(?string $slug)
    {
        // Sadece aktivitesi olan şehirler (boş şehir seçenek olarak çıkmasın)
        $cities = City::visible()
            ->with('country')
            ->whereHas('activities', fn ($q) => $q->active())
            ->withCount(['activities' => fn ($q) => $q->active()])
            ->orderByDesc('population')
            ->get();

        if ($slug !== null) {
            // kalıcı şehir adresi: olmayan şehir 404, ürünü olmayan (görünür) şehir aktiviteler sayfasına (geçici yönlendirme:
            // ürün eklenince bu adres açılır; haritada da yok)
            $city = $cities->firstWhere('slug', $slug);
            if (!$city) {
                abort_unless(City::visible()->where('slug', $slug)->exists(), 404);

                return redirect()->route('activities.index');
            }
            session(['selected_city_id' => $city->id]);
            // sayfa önbelleğinden verilen ziyaretçinin seçimi de bu şehir olur (PageCache)
            request()->attributes->set('page_cache_session', ['selected_city_id' => $city->id]);
        } else {
            $city = $cities->firstWhere('id', (int) session('selected_city_id')) ?? $cities->first();

            // Hiçbir şehirde aktivite yoksa da bir şehir seçili olsun: başlık şehirsiz yarım kalmasın ("Things to do in …"),
            // sayfa "bu şehirde henüz aktivite yok" der
            $city ??= City::visible()->with('country')->orderByDesc('population')->first();

            if ($city && $cities->contains('id', $city->id)) {
                session(['selected_city_id' => $city->id]);
            }
        }

        $activities = $city
            ? \App\Support\Popularity::cityOrder(Activity::visible()->where('city_id', $city->id)->with(['cover', 'city', 'partner']))->get()
            : collect();

        // Banner resmi (panel: Sayfalar › Aktiviteler › Banner resimleri)
        $banner = \App\Models\PageBanner::urls('activities', $city?->id);

        return view('activities.index', [
            'banner' => $banner['desktop'],
            'bannerMobile' => $banner['mobile'],
            'bannerFocus' => $banner['focus'],
            'cities' => $cities,
            'city' => $city,
            'activities' => $activities,
            // banner'ın sağındaki kısayollar: şehrin rehberi ve blog yazıları varsa düğmeleri çıkar
            'hasGuide' => $city && in_array($city->id, CityController::guideCityIds(), true),
            'hasBlog' => $city && \App\Models\Blog::published()->where('city_id', $city->id)->exists(),
            // listenin sonunda "Aradığını bulamadın mı?" kartları (partnerin şehir sayfasına)
            'moreLinks' => \App\Models\PartnerLink::forCity($city?->id),
            'stats' => [
                'total' => $activities->count(),
                'passes' => $activities->where('type', 'pass')->count(),
                'audio' => $activities->where('audio_guide', true)->count(),
                'languages' => count(\Mcamara\LaravelLocalization\Facades\LaravelLocalization::getSupportedLocales()),
            ],
        ]);
    }

    public function show(string $slug)
    {
        $locale = app()->getLocale();

        $activity = Activity::firstBySlugOrFail(Activity::visible()->with(['images', 'city.country', 'partner']), $slug);

        // Bu dilin adresi başka: kalıcı yönlendirme
        if ($activity->localSlug() !== $slug) {
            return redirect()->to(route('activities.show', $activity->localSlug()) . (request()->getQueryString() ? '?' . request()->getQueryString() : ''), 301);
        }
        \App\Support\LocalUrl::current('activities.show', $activity);

        $name = $activity->name;
        // panel başlığı yoksa ad; uzun adın sonundaki alt başlık atılır (App\Support\SeoTitle, yarım cümle bırakılmaz)
        $metaTitle = \App\Support\SeoYear::add($activity->getTranslation('meta_title', $locale) ?: \App\Support\SeoTitle::shorten($name, min: 40, words: false) . ' | TripSpoiler');
        $metaDescription = $activity->getTranslation('meta_description', $locale) ?: 'Learn about ' . $name . '. What it includes, how it works, and whether it makes sense for your trip.';

        // Aynı şehirdeki diğer deneyimler ("Bunlar da ilgini çekebilir")
        $related = \App\Support\Popularity::cityOrder(Activity::visible()->with(['images', 'city'])
            ->where('city_id', $activity->city_id)->whereKeyNot($activity->id))->limit(4)->get();

        // Altta "… gezi rehberleri": bu aktiviteye bağlı ve aynı şehrin yazıları
        $relatedPosts = \App\Support\RelatedPosts::forActivity($activity);

        return view('activities.show', compact(
            'activity',
            'related',
            'relatedPosts',
            'locale',
            'metaTitle',
            'metaDescription',
        ));
    }
}
