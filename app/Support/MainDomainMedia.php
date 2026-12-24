<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Resimler ana alan adından: https://tripspoiler.com/media/… (eskiden yalnızca https://admin.tripspoiler.com/storage/media/…).
 * Google Görseller resmi hangi alan adından alıyorsa onu kaynak gösterir; resim ana sitede olunca ana site kazanır.
 *
 * Nasıl çalışır (php artisan media:link, saatte bir — routes/console.php):
 *  1) Panelin resim klasörü bulunur (discover): sitenin .env'indeki MEDIA_ROOT, yoksa panelin ortak veritabanına yazdığı
 *     yol (panel: media:beacon, Setting media_disk_root), yoksa Hostinger'ın bilinen klasör düzenleri. Her aday sıkı
 *     kontrolden geçer (validRoot): içinde activities/2026 gibi yıl klasörleri ve veritabanındaki resimler olmalı.
 *  2) public/media → o klasör bağlantısı (symlink) yoksa kurulur. Hiçbir şey silinmez (yalnızca hedefi yok olmuş eski bağlantı yenilenir).
 *  3) Bir resim gerçekten https://tripspoiler.com/media/… adresinden (200, image/*, aynı dosya) iniyor mu bir kez denenir;
 *     ancak o zaman işaret dosyası (storage/app/media-main-domain.json) yazılır. Günde bir yeniden doğrulanır.
 *  4) Site, işaret geçerliyken (baseUrl) resim adreslerini ana alan adıyla üretir; değilse panel adresleriyle (eskisi gibi).
 *     Bütün resim adresleri (sayfa, site haritası, og:image, JSON-LD) "media" diskinin adresinden geldiği için hepsi birlikte geçer.
 * Eski panel adresleri çalışmaya devam eder (Pinterest vb. onları kullanıyor); yönlendirme yok.
 */
class MainDomainMedia
{
    /** İşaret dosyası (storage altında) */
    public const FLAG = 'app/media-main-domain.json';

    /** İşaret bu kadar süre doğrulanmazsa geçersiz sayılır (komut günde bir doğrular; aradaki aksaklıklar için pay) */
    public const MAX_AGE = 3 * 86400;

    /** Bu süreden eski doğrulama yenilenir */
    public const REVERIFY_AFTER = 20 * 3600;

    /** Panelin resim klasörünü bildirdiği ayar (panel: media:beacon) */
    public const SETTING = 'media_disk_root';

    /** İstek başına bir kez hesaplanır; false = ana alan adı kullanılmaz */
    private static string|false|null $memo = null;

    public static function flagPath(): string
    {
        return storage_path(self::FLAG);
    }

    public static function linkPath(): string
    {
        return public_path('media');
    }

    /** Resimlerin ana alan adındaki adresi (https://tripspoiler.com/media) */
    public static function targetUrl(): string
    {
        return rtrim((string) config('app.url'), '/') . '/media';
    }

    /** Media diskini ana alan adına çevirir (AppServiceProvider::boot); işaret geçersizse hiçbir şey değişmez */
    public static function apply(): void
    {
        if (($base = self::baseUrl()) === null) {
            return;
        }
        config(['filesystems.disks.media.url' => $base]);
        if (app()->resolved('filesystem')) {
            app('filesystem')->forgetDisk('media');
        }
    }

    /** İşaret geçerliyse resimlerin taban adresi, değilse null (panel adresi kullanılır) */
    public static function baseUrl(): ?string
    {
        if (self::$memo === null) {
            self::$memo = rescue(fn () => self::validFlag()['base_url'] ?? false, false, false);
            if (self::$memo === false) {
                rescue(fn () => self::retireStaleFlag(), null, false);
            }
        }

        return self::$memo === false ? null : self::$memo;
    }

    /**
     * İşaret dosyası var ama artık geçersiz (bağlantı silinmiş, 3 gün doğrulanmamış…): dosya kaldırılır ve sitenin hazır
     * sayfaları (PageCache) eskitilir; içinde ana alan adlı resim adresleri olan eski hazır sayfa bir an bile gösterilmez.
     * Bu, isteğin başında (AppServiceProvider::boot, PageCache'ten önce) olur. Yalnızca dosyayı silen istek eskitir.
     */
    private static function retireStaleFlag(): void
    {
        if (is_file(self::flagPath()) && @unlink(self::flagPath())) {
            self::touchPageCache();
        }
    }

    /** Sitenin hazır sayfalarını eskit (Setting page_cache_version; panel de içerik değişince aynısını yapar) */
    public static function touchPageCache(): void
    {
        rescue(fn () => Setting::query()->updateOrCreate(['key' => 'page_cache_version'], ['value' => (string) (int) (microtime(true) * 1000)]), null, false);
    }

    /** Testler ve komut için: bir sonraki baseUrl() yeniden hesaplasın */
    public static function forget(): void
    {
        self::$memo = null;
    }

    /**
     * Geçerli işaret: doğrulanmış, taze, bu sitenin adresi için yazılmış ve bağlantı hâlâ aynı klasörü gösteriyor.
     *
     * @return array{base_url: string, root: string, verified_at: int, sample?: string}|null
     */
    public static function validFlag(): ?array
    {
        $flag = self::readFlag();
        if ($flag === null
            || ($flag['base_url'] ?? null) !== self::targetUrl()
            || !is_int($flag['verified_at'] ?? null) || $flag['verified_at'] < now()->getTimestamp() - self::MAX_AGE || $flag['verified_at'] > now()->getTimestamp() + 3600
            || !is_string($flag['root'] ?? null)) {
            return null;
        }
        $link = self::linkPath();
        // Bağlantı silinmiş / hedefi yok olmuşsa işaret hemen geçersiz: kırık resim gösterilmez, panel adresine dönülür
        if (!is_link($link) || realpath($link) !== $flag['root']) {
            return null;
        }

        return $flag;
    }

    /** @return array<string, mixed>|null */
    public static function readFlag(): ?array
    {
        $raw = @file_get_contents(self::flagPath());
        $flag = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($flag) ? $flag : null;
    }

    public static function writeFlag(string $root, string $sample): void
    {
        $path = self::flagPath();
        @mkdir(dirname($path), 0755, true);
        $data = json_encode(['base_url' => self::targetUrl(), 'root' => $root, 'verified_at' => now()->getTimestamp(), 'sample' => $sample], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        // Önce geçici dosya, sonra yer değiştir: aynı anda okuyan istek yarım dosya görmesin
        $tmp = $path . '.' . getmypid() . '.tmp';
        file_put_contents($tmp, $data);
        rename($tmp, $path);
        self::forget();
    }

    public static function removeFlag(): bool
    {
        self::forget();

        return is_file(self::flagPath()) && @unlink(self::flagPath());
    }

    /**
     * Panelin resim klasörünü bulur. Sıra: .env MEDIA_ROOT → panelin bildirdiği yol (veritabanı) → bilinen Hostinger düzenleri.
     *
     * @param  array<string, string>  $tried  denenen adaylar (kaynak => yol), komut çıktısı için
     * @return array{path: string, source: string}|null
     */
    public static function discover(array &$tried = []): ?array
    {
        $candidates = [];
        if (is_string($env = config('filesystems.disks.media.root')) && $env !== '') {
            $candidates[] = ['.env MEDIA_ROOT', $env];
        }
        if (is_string($beacon = rescue(fn () => Setting::many([self::SETTING])[self::SETTING], null, false)) && $beacon !== '') {
            $candidates[] = ['panelin bildirdiği yol', $beacon];
        }
        foreach (self::probePaths() as $path) {
            $candidates[] = ['bilinen klasör düzeni', $path];
        }

        foreach ($candidates as [$source, $path]) {
            $tried[$source . ': ' . $path] = $path;
            if (($real = self::validRoot($path)) !== null) {
                return ['path' => $real, 'source' => $source];
            }
        }

        return null;
    }

    /**
     * Hostinger'da panelin olası yerleri (site: …/domains/tripspoiler.com/public_html):
     *  - …/domains/admin.tripspoiler.com/public_html   (alt alan adı kendi klasöründe — en yaygın)
     *  - …/domains/tripspoiler.com/public_html/admin   (alt alan adı ana sitenin içinde)
     *  - …/domains/tripspoiler.com/admin.tripspoiler.com, …/domains/tripspoiler.com/admin
     * Yalnızca panelin adı (ADMIN_URL, varsayılan admin.tripspoiler.com) denenir: aynı hesaptaki başka sitelere bakılmaz.
     *
     * @return list<string>
     */
    public static function probePaths(): array
    {
        $base = realpath(base_path()) ?: base_path();
        $media = '/storage/app/public/media';
        $paths = [];
        foreach (self::adminHosts() as $host) {
            $label = explode('.', $host)[0];
            array_push($paths,
                dirname($base, 2) . '/' . $host . '/public_html' . $media,
                dirname($base, 2) . '/' . $host . $media,
                $base . '/' . $label . $media,
                $base . '/' . $host . $media,
                dirname($base) . '/' . $host . $media,
                dirname($base) . '/' . $label . $media,
                dirname($base) . '/' . $host . '/public_html' . $media,
            );
        }

        return array_values(array_unique($paths));
    }

    /**
     * Panelin alan adı: ADMIN_URL'deki ve sitenin adının başına "admin." eklenmiş hali (ikisi aynıysa bir kez).
     *
     * @return list<string>
     */
    public static function adminHosts(): array
    {
        $hosts = [];
        $admin = (string) parse_url((string) config('app.admin_url'), PHP_URL_HOST);
        $site = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        foreach ([$admin, $site !== '' && !str_starts_with($site, 'admin.') ? 'admin.' . preg_replace('/^www\./', '', $site) : ''] as $host) {
            // Yalnızca alan adı (harf içeren, nokta ile ayrılmış): IP / localhost gibi yerel adresler denenmez
            if (preg_match('/^(?=.*[a-z])[a-z0-9-]+(\.[a-z0-9-]+)+$/i', $host) && !preg_match('/^[0-9.]+$/', $host)) {
                $hosts[] = strtolower($host);
            }
        }

        return array_values(array_unique($hosts));
    }

    /**
     * Aday klasör gerçekten panelin resim klasörü mü? Gerçek yolu ya da null.
     * Kurallar: okunabilir klasör; kök / çok sığ bir yol değil; sitenin kendisi, sitenin üst klasörü ya da sitenin kendi
     * storage/public klasörü değil; activities/2026 gibi yıl klasörü var; veritabanında resim kaydı varsa son kayıtlardan
     * en az birinin dosyası bu klasörde (başka bir sitenin/kopyanın klasörü bağlanmasın).
     */
    public static function validRoot(string $path): ?string
    {
        $real = @realpath($path);
        if ($real === false || !@is_dir($real) || !@is_readable($real) || substr_count(trim($real, '/\\'), DIRECTORY_SEPARATOR) < 2) {
            return null;
        }
        $base = realpath(base_path()) ?: base_path();
        foreach ([$base . DIRECTORY_SEPARATOR . 'storage', $base . DIRECTORY_SEPARATOR . 'public'] as $own) {
            if ($real === $own || str_starts_with($real, $own . DIRECTORY_SEPARATOR)) {
                return null; // sitenin kendi klasörü (ör. boş storage/app/public/media ya da public/media bağlantısının kendisi)
            }
        }
        if ($real === $base || str_starts_with($base, $real . DIRECTORY_SEPARATOR)) {
            return null; // sitenin kendisini ya da üst klasörünü yayına açma
        }
        if (glob($real . '/activities/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR | GLOB_NOSORT) === []) {
            return null;
        }
        $known = self::knownPaths();
        if ($known !== [] && !collect($known)->contains(fn (string $p) => is_file($real . '/' . ltrim($p, '/')))) {
            return null;
        }

        return $real;
    }

    /**
     * Veritabanındaki son resim kayıtları (klasörü tanımak için). Veritabanı yoksa / tablo boşsa boş liste.
     *
     * @return list<string>
     */
    public static function knownPaths(): array
    {
        return rescue(fn () => DB::table('activity_images')->whereNotNull('path')->orderByDesc('id')->limit(20)->pluck('path')
            ->filter(fn ($p) => is_string($p) && $p !== '' && !str_contains($p, '..'))->values()->all(), [], false);
    }

    /**
     * Doğrulamada indirilecek örnek resim (klasöre göre göreli yol): önce veritabanındaki son aktivite resimlerinden
     * dosyası olan, yoksa activities/<son yıl> altındaki ilk resim.
     */
    public static function sample(string $root): ?string
    {
        foreach (self::knownPaths() as $path) {
            if (is_file($root . '/' . $path) && preg_match('/\.(webp|jpe?g|png)$/i', $path)) {
                return ltrim($path, '/');
            }
        }
        $years = glob($root . '/activities/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR) ?: [];
        rsort($years);
        foreach ($years as $year) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($year, \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && preg_match('/\.(webp|jpe?g|png)$/i', $file->getFilename())) {
                    return ltrim(substr($file->getPathname(), strlen($root)), '/');
                }
            }
        }

        return null;
    }
}
