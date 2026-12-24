<?php

namespace App\Http\Controllers;

use App\Http\Middleware\PageCache;
use App\Models\Blog;
use App\Models\City;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Sayfa içi aramaların (şehir seçicileri, blog listesindeki arama kutusu) "her dilde ad" metinleri. Eskiden her kartın /
 * şehrin data-search özniteliğinde sayfaya yazılıyordu (blog listesinde ~90 KB, şehir sayfasında ~36 KB). Artık yalnızca
 * ziyaretçi seçiciyi açınca ya da arama kutusuna yazınca bir kez iner (tarayıcı ve sunucu önbelleğinde).
 * Gelmeden önce arama, kartta görünen yazıyla (ad, ülke, başlık, etiket) çalışır.
 * Dil öneki ve oturum yok ("web" grubu dışında): çerez yazılmaz, herkese aynı cevap.
 */
class SearchIndexController extends Controller
{
    /** Sunucu önbelleği (sn); panelde kayıt olunca PageCache::version() değişir, liste yenilenir */
    private const TTL = 3600;

    /** Şehir seçicileri: görünür şehirlerin adresteki adı => City::searchText() */
    public function cities(string $locale): JsonResponse
    {
        $this->locale($locale);
        $data = Cache::remember("search-index:cities:{$locale}:" . md5(PageCache::version()), self::TTL,
            fn () => City::visible()->with('country')->get()->mapWithKeys(fn (City $c) => [$c->slug => $c->searchText()])->all());

        return $this->json($data);
    }

    /** Blog listesi araması: yazı no => arama metni. $list: 'news' (Travel News) ya da şehir no (0: şehirsiz liste) */
    public function blogs(string $locale, string $list): JsonResponse
    {
        $this->locale($locale);
        $data = Cache::remember("search-index:blogs:{$locale}:{$list}:" . md5(PageCache::version()), self::TTL, function () use ($list) {
            $query = $list === 'news' ? Blog::published()->news() : Blog::published()->forCity((int) $list ?: null);

            return $query->get()->mapWithKeys(fn (Blog $blog) => [$blog->id => self::blogText($blog)])->all();
        });

        return $this->json($data);
    }

    /** Yazının arama metni (eskiden kartın data-search'ü): başlık, özet, etiketler ve başlığın bütün dillerdeki hali */
    public static function blogText(Blog $blog): string
    {
        return Str::lower(Str::ascii((string) ($blog->title . ' ' . $blog->excerpt . ' ' . implode(' ', (array) $blog->tags))))
            . ' ' . mb_strtolower(implode(' ', array_filter((array) $blog->getTranslations('title'))));
    }

    private function locale(string $locale): void
    {
        abort_unless(array_key_exists($locale, config('laravellocalization.supportedLocales', [])), 404);
        app()->setLocale($locale);
    }

    private function json(array $data): JsonResponse
    {
        return response()->json((object) $data, 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
