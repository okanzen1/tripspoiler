<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Sabit sayfaların (anasayfa, aktiviteler, iletişim…) SEO başlığı ve açıklaması: panelde Yönetim › Sayfalar'da yazılır
 * (pages tablosu, dile göre JSON). Panelde o dil boşsa sitedeki varsayılan metin (dil dosyası, o dilde) kullanılır.
 */
class PageSeo
{
    public static function title(string $key, string $fallback): string
    {
        return self::get($key, 'meta_title') ?? $fallback;
    }

    public static function description(string $key, string $fallback): string
    {
        return self::get($key, 'meta_description') ?? $fallback;
    }

    /**
     * Sayfanın robots değeri. Adreste içerik parametresi varsa (?city=, ?type=, ?tag=, ?sort=, ?q=…) sayfa "noindex, follow":
     * /weather?city=rome, /activities/city/rome?type=pass, /blog?tag=… gibi sürümler ya ana sayfanın kopyası ya da süzülmüş
     * hali; haritada yoklar ama iç bağlantılardan bulunuyorlar ve Google'ın az zamanını yiyorlardı (2026-12 denetimi).
     * Bağlantıları izlenir (follow). İzleme parametreleri (utm_…, gclid…) zaten canonical'dan atıldığı için sayılmaz;
     * ?page=N sayfalı listenin kendi sayfası (Google sayfalamayı noindex yapmamayı önerir).
     * Şehrin ürün listesinin kalıcı adresi /activities/city/{şehir} parametresiz olduğu için dizinde kalır; eski
     * /activities?city= istisnası kalktı (o adresler artık kalıcı adrese yönleniyor).
     */
    public static function robots(string $fromView): string
    {
        $query = parse_url(Schema::stripTracking(request()->fullUrl()), PHP_URL_QUERY);
        parse_str((string) $query, $params);
        unset($params['page']);

        return $params ? 'noindex, follow' : $fromView;
    }

    private static function get(string $key, string $field): ?string
    {
        $locale = app()->getLocale();
        $pages = Cache::remember('page-seo', now()->addMinutes(10), function () {
            try {
                return DB::table('pages')->get(['key', 'meta_title', 'meta_description'])->keyBy('key')
                    ->map(fn ($row) => [
                        'meta_title' => json_decode((string) $row->meta_title, true) ?: [],
                        'meta_description' => json_decode((string) $row->meta_description, true) ?: [],
                    ])->all();
            } catch (\Throwable) {
                return [];
            }
        });
        $values = $pages[$key][$field] ?? [];
        // Bu dilde panel metni yoksa sitedeki varsayılan (dil dosyası, çevrili) kullanılır, İngilizce panel metni DEĞİL:
        // /de sayfasında İngilizce başlık, İngilizce sayfayla aynı başlık demekti (Yandex: aynı başlık / açıklama, 2026-12)
        $value = trim((string) ($values[$locale] ?? ''));

        return $value !== '' ? $value : null;
    }
}
