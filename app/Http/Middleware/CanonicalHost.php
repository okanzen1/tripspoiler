<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * www.tripspoiler.com → tripspoiler.com, /public/… → /…, /index.php/… → /… ve büyük harfli adres → küçük harf (kalıcı, 301).
 * İki adres aynı içeriği verirse Google sayfaları kopya sayar ve sıralama ikiye bölünür. www ve /public yalnızca canlıda
 * (APP_URL'in alan adı) çalışır; /index.php ve büyük harf her yerde.
 */
class CanonicalHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        if ($host && $request->getHost() === 'www.' . $host) {
            return redirect()->away('https://' . $host . $request->getRequestUri(), 301);
        }

        $uri = $request->getRequestUri();
        [$path, $query] = array_pad(explode('?', $uri, 2), 2, null);
        $target = $path;
        $base = $request->getSchemeAndHttpHost();

        // /public/fr/… → /fr/… : sunucuda proje klasörü de açık olduğu için "/public" önekli adres sitenin kopyasını
        // veriyordu (Bing bu adresleri dizine almıştı). Kalıcı yönlendirme: tek adres kalsın.
        if ($host && ($target === '/public' || str_starts_with($target, '/public/'))) {
            $target = '/' . ltrim(substr($target, 7), '/');
            $base = 'https://' . $host;
        }

        // /index.php ve /index.php/… → / ve /… : dosya adı adreste kalınca Laravel bütün bağlantıları /index.php/en/… diye
        // üretiyordu (sitenin bütün sayfalarının kopyası, Google'da sonsuz zincir; 2026-12 denetimi).
        if ($target === '/index.php' || str_starts_with($target, '/index.php/')) {
            $target = '/' . ltrim(substr($target, 10), '/');
        }

        // Büyük harfli adres → küçük harf (/en/cities/ISTANBUL, /EN/blog/…): veritabanı büyük-küçük harf ayırmadığı için
        // aynı sayfa 200 ile ikinci bir adreste açılıyordu (kopya). Yalnızca İngilizce harfler küçülür; %C3%A7 gibi kodlar ve
        // dosya adları (/build/…, uzantılı adresler) olduğu gibi kalır.
        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && self::hasUppercase($target)) {
            $target = self::lowercase($target);
        }

        if ($target !== $path) {
            return redirect()->away($base . $target . ($query !== null && $query !== '' ? '?' . $query : ''), 301);
        }

        return $next($request);
    }

    /** Adreste (yüzde kodları ve dosya adları dışında) büyük İngilizce harf var mı */
    private static function hasUppercase(string $path): bool
    {
        if (str_starts_with($path, '/build/') || str_starts_with($path, '/storage/') || preg_match('#\.[A-Za-z0-9]{1,5}$#', $path)) {
            return false;
        }

        return (bool) preg_match('/[A-Z]/', preg_replace('/%[0-9A-Fa-f]{2}/', '', $path));
    }

    /** Yalnızca İngilizce harfleri küçültür; %XX kodlarına dokunmaz (tarayıcılar onları büyük harfle gönderir) */
    private static function lowercase(string $path): string
    {
        return implode('', array_map(
            fn ($part) => preg_match('/^%[0-9A-Fa-f]{2}$/', $part) ? $part : strtolower($part),
            preg_split('/(%[0-9A-Fa-f]{2})/', $path, -1, PREG_SPLIT_DELIM_CAPTURE)
        ));
    }
}
