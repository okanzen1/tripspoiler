<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Gömülebilir araçlar (/embed/…) hangi sitelerde kullanılıyor: sahibi teşekkür edebilsin, kaynak bağlantısı duruyor mu baksın.
 *
 * Gizlilik: yalnızca aracın türü ve anahtarı (holidays/spain), dil, tema ve gömüldüğü sayfanın adresi (Referer: alan adı + yol;
 * soru işaretinden sonrası ve # atılır) kaydedilir. IP yok, tarayıcı bilgisi yok (yalnızca "bot mu" evet/hayır), çerez yok.
 *
 * Hız (paylaşımlı sunucu): istek sırasında veritabanına yazılmaz. Cevap gittikten sonra yerel bir tampon dosyaya tek kısa satır
 * eklenir (App\Http\Middleware\RecordEmbedUse); 10 dakikada bir embeds:aggregate komutu satırları günlük toplamlara çevirir
 * (tablolar panelde: embed_usage_daily, embed_sites). Panel › Analitik › Gömülü araçlar okur.
 */
class EmbedUsage
{
    /** Bizim alan adlarımız: kendi sayfalarımızdaki önizlemeler sayılmaz (alt alan adları da) */
    public const OWN_DOMAINS = ['tripspoiler.com'];

    /** Yerel adresler (tam eşleşme) */
    public const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1', '[::1]'];

    /** Tampon bundan büyükse yeni satır eklenmez (komut uzun süre çalışmazsa disk dolmasın) */
    public const HARD_CAP_BYTES = 8 * 1024 * 1024;

    /** Tablolar yokken tampon en fazla bu kadar tutulur (eskiler atılır) */
    public const KEEP_BYTES = 5 * 1024 * 1024;

    public static function dir(): string
    {
        return storage_path('app/embed-usage');
    }

    public static function bufferPath(): string
    {
        return self::dir() . '/buffer.log';
    }

    public static function isBot(?string $userAgent): bool
    {
        $ua = strtolower((string) $userAgent);

        return $ua === '' || (bool) preg_match('/bot|crawl|spider|preview|slurp|facebookexternalhit|headless|lighthouse/', $ua);
    }

    /**
     * Referer → [alan adı, yol]; bizim / yerel adreslerimiz, boş ya da http(s) olmayan adres için null.
     * Alan adı küçük harf, başındaki "www." atılır, port atılır; yoldan ?… ve #… atılır, uzunluk sınırlanır.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function page(?string $referer): ?array
    {
        $referer = trim((string) $referer);
        if ($referer === '' || strlen($referer) > 4000) {
            return null;
        }
        $parts = parse_url($referer);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        if ($host === '' || strlen($host) > 190 || !preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9.-]+)$/', $host) || self::isOwnHost($host)) {
            return null;
        }
        $path = '/' . ltrim((string) ($parts['path'] ?? ''), '/');
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path);
        if (strlen($path) > 255) {
            $path = mb_strcut($path, 0, 255, 'UTF-8');
        }

        return [$host, $path];
    }

    public static function isOwnHost(string $host): bool
    {
        if (in_array($host, self::LOCAL_HOSTS, true)) {
            return true;
        }
        $own = self::OWN_DOMAINS;
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        if ($appHost !== '' && !in_array($appHost, self::LOCAL_HOSTS, true)) {
            $own[] = preg_replace('/^www\./', '', $appHost);
        }
        foreach ($own as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bu istek için tampona yazılacak satır (JSON dizi) ya da null (kaydedilmez).
     * Araç türü route adından (embed.holidays → holidays), anahtar route parametrelerinden gelir: yeni araç türleri kendiliğinden sayılır.
     */
    public static function line(Request $request): ?string
    {
        $route = $request->route();
        $name = $route?->getName();
        if (!$name || !str_starts_with($name, 'embed.')) {
            return null;
        }
        $page = self::page($request->headers->get('referer'));
        if ($page === null) {
            return null;
        }
        $widget = substr(preg_replace('/[^a-z0-9_-]/', '', strtolower(substr($name, 6))), 0, 40);
        $key = collect($route->parameters())->filter(fn ($v) => is_scalar($v) && $v !== '')
            ->map(fn ($v) => preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $v)))->implode('/');
        $lang = strtolower((string) $request->query('lang', 'en'));
        $theme = strtolower((string) $request->query('theme', 'light'));

        return json_encode([
            now(Tracker::TIMEZONE)->format('Y-m-d H:i:s'),
            $widget,
            substr($key, 0, 120),
            preg_match('/^[a-z]{2,3}(-[a-z0-9]{2,4})?$/', $lang) ? $lang : 'en',
            in_array($theme, ['light', 'dark', 'auto'], true) ? $theme : 'light',
            $page[0],
            $page[1],
            self::isBot($request->userAgent()) ? 1 : 0,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    /** Tampona tek satır ekler (kilitli ekleme: aynı anda gelen istekler satırları karıştırmaz). Hata sessizce geçilir. */
    public static function append(string $line): void
    {
        $path = self::bufferPath();
        $size = @filesize($path);
        if ($size !== false && $size > self::HARD_CAP_BYTES) {
            return;
        }
        if ($size === false && !is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Tablolar yokken tampon büyümesin: KEEP_BYTES'tan büyükse en eski satırlar atılır (satır sınırından kesilir).
     */
    public static function trimBuffer(int $keep = self::KEEP_BYTES): void
    {
        $path = self::bufferPath();
        if (!is_file($path) || ($size = (int) @filesize($path)) <= $keep) {
            return;
        }
        $fh = @fopen($path, 'c+');
        if (!$fh) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return;
            }
            $size = fstat($fh)['size'];
            fseek($fh, max(0, $size - $keep));
            $tail = (string) stream_get_contents($fh);
            $nl = strpos($tail, "\n");
            $tail = $nl === false ? '' : substr($tail, $nl + 1);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, $tail);
            fflush($fh);
            flock($fh, LOCK_UN);
        } finally {
            fclose($fh);
        }
    }
}
