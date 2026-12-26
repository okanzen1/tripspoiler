<?php

namespace App\Http\Controllers;

use App\Models\City;
use App\Models\Blog;
use Illuminate\Http\Request;

class BlogController extends Controller
{
    /**
     * Blog: seçili şehrin yazıları (şehir seçimi aktiviteler ve şehirler sayfasıyla ortak: session "selected_city_id").
     * En yeni yazı banner'da öne çıkar; diğerleri etiket ve aramayla süzülen kartlar.
     * Şehrin listesinin kalıcı adresi /blog/city/{şehir} (city()); /blog ziyaretçinin son seçtiği şehri gösterir.
     * Eski ?city_id= adresleri kalıcı adrese yönlenir (Google çerez taşımadığı için şehir listelerini göremiyordu).
     */
    public function index(Request $request)
    {
        if ($request->filled('city_id') && ($old = City::visible()->find((int) $request->get('city_id')))) {
            return redirect()->route('blog.city', ['city' => $old->slug], 301);
        }

        return $this->listing(null);
    }

    public function city(string $city)
    {
        return $this->listing($city);
    }

    private function listing(?string $slug)
    {
        [$cities, $generalCount] = self::listCities();

        if ($slug !== null) {
            // kalıcı şehir adresi: yazısı olmayan (görünür) şehir blog ana sayfasına, olmayan şehir 404
            $city = $cities->firstWhere('slug', $slug);
            if (!$city) {
                abort_unless(City::visible()->where('slug', $slug)->exists(), 404);

                return redirect()->route('blog.index');
            }
            session(['selected_city_id' => $city->id]);
            // sayfa önbelleğinden verilen ziyaretçinin seçimi de bu şehir olur (PageCache)
            request()->attributes->set('page_cache_session', ['selected_city_id' => $city->id]);
        } else {
            $city = $cities->firstWhere('id', (int) session('selected_city_id'));
            // Yazısı olan bir şehir seçildiyse seçim ortak olur; yoksa ilk şehrin yazıları gösterilir, seçim değişmez
            if ($city) {
                session(['selected_city_id' => $city->id]);
            } else {
                $city = $cities->first();
            }
        }

        // seçili şehrin yazıları + genel yazılar (şehir yoksa yalnızca genel yazılar)
        $blogs = Blog::published()->with('city')->forCity($city?->id)
            ->orderByRaw('sort_order = 0 desc')->orderBy('sort_order')->latest('published_at')->latest('id')->get();

        // En çok geçen etiketler (filtre çipleri)
        $tags = self::tagChips($blogs);

        return view('blog.index', [
            'cities' => $cities,
            'city' => $city,
            'blogs' => $blogs,
            'featured' => $blogs->first(),
            // banner'da öne çıkan yazının yanında sonraki iki yazı
            'side' => $blogs->slice(1, 2)->values(),
            // o şehrin aktiviteleri / rehberi varsa banner'da düğmesi çıkar
            'hasActivities' => (bool) $city?->activities_count,
            // şehir sayfasında gösterilecek bir şey varsa (rehber alanı, gezilecek yer ya da aktivite) "Şehir rehberi" düğmesi
            'hasGuide' => $city && \App\Support\InternalLinks::hubHasContent($city),
            'tags' => $tags,
            'cityId' => $city?->id,
            'news' => false,
            // altta bütün şehirlerin yazı listelerine kısa bağlantılar (şehir seçici tarayıcıda çalışır, Google göremez);
            // şehir sayfasında o şehrin kendisi yok
            'directory' => \App\Support\InternalLinks::blogCities()->when($slug !== null, fn ($list) => $list->where('id', '!=', $city->id)->values()),
            'newsCount' => Blog::published()->news()->count(),
            'cityPage' => $slug !== null,
            // şehrin kendi yazısı yoksa sayfa yalnızca genel yazıları gösterir: Google'a kapalı (kopya şehir sayfaları olmasın)
            'thinCity' => $slug !== null && $city && $city->blogs_count - $generalCount <= 0,
        ]);
    }

    /**
     * Şehir seçicideki şehirler ve genel (şehirsiz) rehber sayısı. Seçicide sadece yayında yazısı olan şehirler; genel
     * rehber varsa her şehirde okunacak yazı vardır. Haberler (Travel News) şehir listelerine girmez: ayrı sayfada (news).
     * Seçim yoksa /blog ilk şehri gösterir (seo:link-graph de bunu okur).
     *
     * @return array{0: \Illuminate\Support\Collection<int, City>, 1: int}
     */
    public static function listCities(): array
    {
        $generalCount = Blog::published()->guides()->doesntHave('cities')->count();
        $hasGeneral = $generalCount > 0;
        $cities = City::visible()
            ->with('country')
            ->withCount(['blogs' => fn ($q) => $q->published()->guides(), 'activities' => fn ($q) => $q->active()])
            ->unless($hasGeneral, fn ($q) => $q->whereHas('blogs', fn ($q) => $q->published()->guides()))
            ->orderByDesc('blogs_count')
            ->orderByDesc('population')
            ->get()
            // seçicideki yazı sayısı genel yazıları da sayar
            ->each(fn (City $c) => $c->blogs_count += $generalCount);

        return [$cities, $generalCount];
    }

    /** Etiketin eşleştirme anahtarı: büyük-küçük harf farkı yok ("Seyahat İpuçları" = "Seyahat ipuçları") */
    public static function tagKey(string $tag): string
    {
        return mb_strtolower(str_replace('İ', 'i', trim($tag)));
    }

    /**
     * En çok geçen 8 etiket: anahtar => görünen ad (aynı etiketin farklı yazılışları birleşir, en çok kullanılan yazılış görünür)
     *
     * @return \Illuminate\Support\Collection<string, string>
     */
    private static function tagChips($blogs): \Illuminate\Support\Collection
    {
        return $blogs->flatMap(fn (Blog $blog) => array_filter((array) $blog->tags))
            ->groupBy(fn ($tag) => self::tagKey($tag))
            ->sortByDesc(fn ($group) => $group->count())
            ->take(8)
            ->map(fn ($group) => $group->countBy()->sortDesc()->keys()->first());
    }

    /**
     * Travel News: güncel seyahat haberleri (vize, ulaşım, etkinlik, turizm), şehirden bağımsız, en yenisi önce.
     * Blog sayfasının aynı görünümü, şehir seçicisiz.
     */
    public function news()
    {
        $blogs = Blog::published()->news()->with('city')->latest('published_at')->latest('id')->get();
        $tags = self::tagChips($blogs);

        return view('blog.index', [
            'cities' => collect(),
            'city' => null,
            'blogs' => $blogs,
            'featured' => $blogs->first(),
            'side' => $blogs->slice(1, 2)->values(),
            'hasActivities' => false,
            'hasGuide' => false,
            'tags' => $tags,
            'cityId' => null,
            'news' => true,
            'newsCount' => $blogs->count(),
        ]);
    }

    public function show(string $slug)
    {
        $locale = app()->getLocale();

        $blog = Blog::firstBySlugOrFail(Blog::published()->with([
            'city.country',
            'activities' => fn ($q) => $q->visible()->with(['city.country', 'cover']),
        ]), $slug);

        // Bu dilin adresi başka (ör. /de/blog/english-slug → /de/blog/deutscher-slug): kalıcı yönlendirme
        if ($blog->localSlug() !== $slug) {
            return redirect()->to(route('blog.show', $blog->localSlug()) . (request()->getQueryString() ? '?' . request()->getQueryString() : ''), 301);
        }
        \App\Support\LocalUrl::current('blog.show', $blog);

        // Panelde aktivite bağlanmamışsa kendiliğinden: yazıda geçen yerlerin biletleri, sonra şehrin popülerleri
        if ($blog->activities->isEmpty() && !$blog->isNews()) {
            $blog->setRelation('activities', \App\Support\InternalLinks::suggestedActivities($blog));
        }

        // Keşfet kutusu (yazıdaki yerler, aynı yerlerden bahseden yazılar) ve altta şehirde tarihçe en yakın yazılar
        $explore = \App\Support\InternalLinks::postExplore($blog);
        $related = $explore['related'];

        // metin içindeki yer adları yer sayfalarına bağlı (App\Support\AutoLinks)
        $content = \App\Support\InternalLinks::linkedContent($blog, $locale);

        return view('blog.show', compact('blog', 'locale', 'related', 'content', 'explore'));
    }
}
