<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Sayfa önbelleği: herkese aynı görünen sayfaların hazır HTML'i saklanır, sonraki ziyaretçiye veritabanına gitmeden
 * verilir (sunucu sayfayı her seferinde ~0,7 sn'de hazırlıyordu).
 *
 * - Sadece ROUTES'taki sayfalar (ziyaretçinin seçtiği şehre göre değişen liste sayfaları önbelleğe girmez; şehrin kalıcı
 *   adresli listeleri /blog/city/…, /activities/city/… girer: şehir adreste).
 * - Formların güvenlik kodu (CSRF) saklanmaz: hazır sayfa verilirken her ziyaretçinin kendi koduyla değiştirilir.
 * - Panelde bir içerik kaydedilince panel Setting page_cache_version'ı değiştirir: bütün hazır sayfalar eskimiş sayılır.
 *   Ayrıca en geç TTL sonra yeniden hazırlanır.
 * - Flaş mesajı / form hatası olan ziyaretçiye hazır sayfa verilmez ve onun sayfası saklanmaz.
 * - Eskimiş sayfa (yeni kod gönderimi, panelde değişiklik ya da TTL doldu) bekletilmez: ziyaretçiye hemen eski hazır sayfa
 *   verilir (X-Page-Cache: stale), cevap gittikten sonra aynı işlemde yenisi hazırlanır (aşağıda "Eski sayfa + arkada yenile").
 *   Eskiden her kod gönderiminde (günde çok kez) bütün sayfalar soğuk kalıyordu; Google'ın açtığı sayfaların çoğu 1-3 sn sürüyordu.
 */
class PageCache
{
    /** Önbelleğe giren sayfalar (route adı) */
    private const ROUTES = ['home', 'activities.show', 'activities.city', 'hotels.city', 'attractions.show', 'blog.show', 'blog.news', 'blog.city', 'cities.show', 'about', 'privacy', 'widgets'];

    /** Adreste bulunsa da sayfayı değiştirmeyen parametreler (reklam / paylaşım izleri) */
    private const IGNORED_QUERY = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid', 'msclkid', 'ref'];

    /** Bu süreden (sn) yeni ve sürümü tutan sayfa "taze"dir; sonra eski sayılır (ziyaretçiye verilir, arkada yenilenir) */
    private const TTL = 1800;

    /** Eski sayfa en fazla bu kadar saklanır / verilir (sn); daha eskisi yoksa ziyaretçi sayfanın hazırlanmasını bekler */
    private const STALE_TTL = 3 * 86400;

    private const TOKEN = '%%PAGE-CACHE-CSRF%%';

    public function handle(Request $request, Closure $next): Response
    {
        $key = $this->key($request);
        if ($key === null) {
            return $next($request);
        }

        $request->attributes->set('page_cacheable', true);
        $version = self::version();
        $store = Cache::store('file');
        $refreshing = (bool) $request->attributes->get(self::REFRESH_ATTR); // arkada yenileme: hazır sayfaya bakılmaz
        $warm = !$refreshing && self::isWarmRequest($request);
        $hit = $refreshing ? null : rescue(fn () => $store->get($key), null, false);

        if (is_array($hit) && is_string($html = @gzdecode($hit['html'] ?? ''))) {
            $fresh = ($hit['version'] ?? null) === $version && now()->getTimestamp() - (int) ($hit['at'] ?? 0) < self::TTL;
            // Eski sayfa yalnızca: ısıtma isteği değilse, sunucu cevabı erken kapatabiliyorsa (yenileme ziyaretçiyi bekletmez)
            // ve sayfanın istediği CSS/JS dosyaları hâlâ duruyorsa (yoksa site stilsiz görünür)
            $stale = !$fresh && !$warm && self::canRefreshInBackground() && self::assetsExist($html);
            if ($fresh || $stale) {
                // Sayfanın kendi oturum etkisi (ör. şehir rehberi açılınca aktiviteler o şehirle açılır)
                foreach ($hit['session'] ?? [] as $name => $value) {
                    if ($name !== 'selected_city_id' || !session('keep_selected_city')) {
                        session([$name => $value]);
                    }
                }
                $refresh = $stale ? $this->scheduleRefresh($request, $store) : null;

                return response(str_replace(self::TOKEN, csrf_token(), $html), 200, [
                    'Content-Type' => 'text/html; charset=utf-8',
                    'X-Page-Cache' => $fresh ? 'hit' : 'stale',
                ] + ($refresh ? ['X-Page-Cache-Refresh' => $refresh] : []));
            }
        }

        // Isıtma isteği: arkadaki yenilemeyle aynı anda iki ağır sayfa hazırlanmasın (paylaşımlı sunucu), en fazla 15 sn sırasını bekler
        $lock = $warm ? $store->lock(self::LOCK, 60) : null;
        $locked = $lock ? rescue(fn () => $lock->block(15), false, false) : false;

        try {
            $response = $next($request);
        } finally {
            if ($locked) {
                $lock->release();
            }
        }

        if ($response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && is_string($content = $response->getContent()) && $content !== '' && strlen($content) < 3_000_000
            && !$response->headers->has('Content-Encoding')) {
            $token = csrf_token();
            rescue(fn () => $store->put($key, [
                'version' => $version,
                'at' => now()->getTimestamp(),
                'html' => gzencode($token ? str_replace($token, self::TOKEN, $content) : $content, 6),
                'session' => (array) $request->attributes->get('page_cache_session', []),
            ], self::STALE_TTL), null, false);
            rescue(fn () => $store->get(self::BASE) === ($base = $request->getSchemeAndHttpHost()) || $store->forever(self::BASE, $base), null, false);
            $response->headers->set('X-Page-Cache', $refreshing ? 'refreshed' : 'miss');
        } elseif ($response->getStatusCode() < 500 && ($refreshing || $warm)) {
            // Sayfa artık yok / yönleniyor (yayından kalktı, adı değişti): eski hazır kopya bir daha verilmesin.
            // Sunucu hatasında (5xx) eski kopya kalır: bozuk koddansa önceki sağlam sayfa
            rescue(fn () => $store->forget($key), null, false);
        }

        return $response;
    }

    /**
     * Önbellek sürümü. Panelde içerik değişince (page_cache_version) ve site her güncellendiğinde (derlenmiş CSS/JS'in listesi
     * değişir) hazır sayfalar eskir. Yeni kod gönderimi (git pull) da: sadece sayfa kodu değişse de eski hazır sayfa kalmasın.
     * Dosya tarihine değil kodun sürüm numarasına bakılır: sunucu yeni kod var mı diye her baktığında (FETCH_HEAD) tarih
     * değişiyor, yeni kod gelmese de bütün hazır sayfalar dakikada bir eskiyordu (2026-12-24)
     */
    public static function version(): string
    {
        return (string) (Setting::many(['page_cache_version'])['page_cache_version'] ?? '0')
            . '|' . (@md5_file(public_path('build/manifest.json')) ?: '')
            . '|' . self::commit();
    }

    /** Çalışan kodun sürümü (git commit); .git yoksa boş */
    public static function commit(): string
    {
        static $commit = null;
        if ($commit !== null) {
            return $commit;
        }
        $head = trim((string) @file_get_contents(base_path('.git/HEAD')));
        if (!str_starts_with($head, 'ref: ')) {
            return $commit = $head; // ayrık HEAD: doğrudan commit
        }
        $ref = substr($head, 5);
        $sha = trim((string) @file_get_contents(base_path('.git/' . $ref)));
        if ($sha === '' && is_string($packed = @file_get_contents(base_path('.git/packed-refs')))
            && preg_match('/^([0-9a-f]{40}) ' . preg_quote($ref, '/') . '$/m', $packed, $m)) {
            $sha = $m[1];
        }

        return $commit = $sha;
    }

    /** Önbellek anahtarı; bu istek önbelleğe uygun değilse null */
    private function key(Request $request): ?string
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)
            || !in_array($request->route()?->getName(), self::ROUTES, true)
            || $request->hasSession() && ($request->session()->has('errors') || $request->session()->get('_flash.old', []) !== [])) {
            return null;
        }
        $query = array_diff_key($request->query(), array_flip(self::IGNORED_QUERY));
        if ($query !== []) {
            return null; // ?city=… gibi parametreli adresler her seferinde hazırlanır
        }
        try {
            return self::keyFor($request->getSchemeAndHttpHost() . $request->getPathInfo());
        } catch (Throwable) {
            return null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Eski sayfa + arkada yenile (stale-while-revalidate)
    |--------------------------------------------------------------------------
    | Ziyaretçiye eski hazır sayfa hemen verilir; cevap gönderilip bağlantı kapandıktan sonra (litespeed_finish_request /
    | fastcgi_finish_request) aynı PHP işlemi sayfayı yeniden hazırlayıp saklar (terminate). Sunucu genelinde aynı anda
    | tek yenileme (kilit): paylaşımlı sunucu aynı anda birkaç ağır sayfada zorlanıyor. Kilit doluysa adres sıraya yazılır;
    | ziyaretçinin açtığını page-cache:warm --queue bir dakika içinde, robotunkini yarım saatlik page-cache:warm hazırlar. Yenileme kendi boş oturumuyla çalışır: ziyaretçinin oturumuna,
    | çerezine dokunmaz; sayfa artık yoksa (404 / yönlendirme) eski kopya silinir.
    */

    /** Arkada yenileme isteğinin işareti (yalnızca sunucu içinden konur; dışarıdan gelen istek bunu taşıyamaz) */
    public const REFRESH_ATTR = 'page_cache_refresh';

    /** Sunucu genelindeki tek yenileme kilidi */
    private const LOCK = 'page-cache:refresh';

    /** Ziyaretçinin açtığı, o an yenilenemeyen adresler (page-cache:warm --queue dakikada bir işler) */
    public const QUEUE = 'page-cache:queue';

    /** Aynısı, robotların açtıkları: acelesi yok, yalnızca yarım saatlik page-cache:warm işler */
    public const BOT_QUEUE = 'page-cache:queue-bots';

    /** Canlıdaki gerçek adres başı (şema + alan adı): page-cache:warm anahtarı bununla kurar */
    public const BASE = 'page-cache:base';

    /** Isıtma isteğinin başlığı (page-cache:warm gönderir, değeri APP_KEY'den türetilir) */
    public const WARM_HEADER = 'X-Page-Cache-Warm';

    /** Testler için: null = sunucuya göre (cevabı erken kapatabiliyor mu) */
    public static ?bool $background = null;

    public static function canRefreshInBackground(): bool
    {
        return self::$background ?? (PHP_SAPI !== 'cli' && (function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request')));
    }

    public static function warmToken(): string
    {
        return hash_hmac('sha256', 'page-cache-warm', (string) config('app.key'));
    }

    private static function isWarmRequest(Request $request): bool
    {
        $value = (string) $request->headers->get(self::WARM_HEADER, '');

        return $value !== '' && hash_equals(self::warmToken(), $value);
    }

    /** Eski sayfanın istediği derlenmiş CSS/JS dosyaları sunucuda duruyor mu (yeni derlemede eskiler silinir) */
    private static function assetsExist(string $html): bool
    {
        preg_match_all('~/build/assets/[A-Za-z0-9._-]+~', $html, $m);
        foreach (array_unique($m[0]) as $path) {
            if (!is_file(public_path($path))) {
                return false;
            }
        }

        return true;
    }

    /** @return string yenileme ne oldu: now (cevaptan sonra), queued-load (sunucu yoğun), queued-lock (başka sayfa yenileniyor) */
    private function scheduleRefresh(Request $request, \Illuminate\Contracts\Cache\Repository $store): string
    {
        $bot = \App\Support\BotTraffic::classify($request->userAgent()) !== null;
        // Sunucu yoğun (2026-12-25 işlemci acili): ziyaretçi eski sayfayı alır, yenileme page-cache:warm'a kalır
        if (\App\Support\ServerLoad::high()) {
            self::enqueue($request->getPathInfo(), $bot);

            return 'queued-load';
        }
        $lock = $store->lock(self::LOCK, 60);
        if (rescue(fn () => $lock->get(), false, false)) {
            $request->attributes->set('page_cache_refresh_lock', $lock->owner());

            return 'now';
        }
        self::enqueue($request->getPathInfo(), $bot);

        return 'queued-lock';
    }

    /** Yenilenemeyen adresi sıraya yaz */
    public static function enqueue(string $path, bool $bot = false): void
    {
        self::requeue([$path => time()], $bot);
    }

    /**
     * Adresleri istendikleri zamanla sıraya koyar: en son açılan en sonda durur, en fazla 300 (en eskisi düşer).
     * İşlenemeyip geri konan adres, o arada yeni açılanların önüne geçmez.
     *
     * @param  array<string, int>  $entries  adres => istendiği an
     */
    public static function requeue(array $entries, bool $bot = false): void
    {
        if ($entries === []) {
            return;
        }
        rescue(function () use ($entries, $bot) {
            $store = Cache::store('file');
            $name = $bot ? self::BOT_QUEUE : self::QUEUE;
            $queue = (array) $store->get($name, []);
            foreach ($entries as $path => $at) {
                $at = max($at, (int) ($queue[$path] ?? 0));
                unset($queue[$path]);
                $queue[$path] = $at;
            }
            asort($queue);
            $store->put($name, array_slice($queue, -300, null, true), 86400);
        }, null, false);
    }

    /**
     * Sıradan en son istenen adresleri alır (en yenisi önce); kalanlar sırada durur.
     *
     * @return array<string, int> adres => istendiği an
     */
    public static function takeQueue(int $limit, bool $bot = false): array
    {
        return (array) rescue(function () use ($limit, $bot) {
            $store = Cache::store('file');
            $name = $bot ? self::BOT_QUEUE : self::QUEUE;
            $queue = (array) $store->get($name, []);
            if ($queue === []) {
                return [];
            }
            $taken = array_slice($queue, -$limit, null, true);
            $rest = array_diff_key($queue, $taken);
            $rest === [] ? $store->forget($name) : $store->put($name, $rest, 86400);

            return array_reverse($taken, true);
        }, [], false);
    }

    /** Ziyaretçinin açtığı, yenilenmeyi bekleyen sayfa var mı */
    public static function hasQueue(): bool
    {
        return (array) rescue(fn () => Cache::store('file')->get(self::QUEUE, []), [], false) !== [];
    }

    /** Cevap ziyaretçiye gittikten sonra: eski verilen sayfayı yeniden hazırla */
    public function terminate(Request $request, Response $response): void
    {
        $owner = $request->attributes->get('page_cache_refresh_lock');
        if (!is_string($owner)) {
            return;
        }
        $request->attributes->remove('page_cache_refresh_lock');

        try {
            self::refresh($request);
        } finally {
            rescue(fn () => Cache::store('file')->restoreLock(self::LOCK, $owner)->release(), null, false);
        }
    }

    /** Aynı adresi bu işlemin içinde, boş bir oturumla yeniden açar; sayfa handle() içinde saklanır (ya da silinir) */
    public static function refresh(Request $original): ?Response
    {
        @ignore_user_abort(true);
        @set_time_limit(60);
        $app = app();
        $driver = config('session.driver');
        $sub = Request::create($original->getSchemeAndHttpHost() . $original->getPathInfo(), 'GET', [], [], [], [
            'HTTP_USER_AGENT' => 'TripSpoilerPageCache/1.0',
            'HTTP_ACCEPT' => 'text/html',
            'REMOTE_ADDR' => '127.0.0.1',
        ]);
        $sub->attributes->set(self::REFRESH_ATTR, true);

        try {
            // ziyaretçinin oturumu değil: kayıt yazılmayan geçici oturum
            config(['session.driver' => 'array']);

            return $app->make(\Illuminate\Contracts\Http\Kernel::class)->handle($sub);
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            config(['session.driver' => $driver]);
            $app->instance('request', $original);
        }
    }

    /**
     * page-cache:warm için: bu adresin hazır sayfası ne durumda (HTTP isteği atmadan, aynı sunucudaki dosyadan bakılır).
     *
     * @return 'fresh'|'stale'|'missing'
     */
    public static function state(string $url): string
    {
        $hit = rescue(fn () => Cache::store('file')->get(self::keyFor($url)), null, false);
        if (!is_array($hit)) {
            return 'missing';
        }

        return ($hit['version'] ?? null) === self::version() && now()->getTimestamp() - (int) ($hit['at'] ?? 0) < self::TTL ? 'fresh' : 'stale';
    }

    /** Tam adres (şema + alan adı + yol) → önbellek anahtarı; key() ile aynı */
    public static function keyFor(string $url): string
    {
        return 'page:' . sha1($url);
    }
}
