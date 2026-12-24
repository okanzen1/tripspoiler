<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Site haritaları hazır dosya olarak (storage/app/sitemaps/*.xml). Eskiden her harita bir saat önbellekte duruyordu;
 * süresi dolunca ilk isteyen (çoğu zaman Google) haritanın baştan hazırlanmasını bekliyordu: tr-blog 30 sn'de açılmadı,
 * tr-activities 10,7 sn sürdü (tarama raporu 2026-12-25).
 *
 * Şimdi:
 * - sitemap:build (zamanlayıcı, saatte bir) dizinde listelenen dillerin (en, tr) bütün haritalarını sırayla dosyaya yazar.
 * - İstek her zaman dosyadan cevaplanır (ms). Dosya FRESH saniyeden eskiyse (zamanlayıcı aksadıysa ya da dizinde olmayan
 *   bir dilse) eski dosya hemen verilir, cevap gittikten sonra aynı işlemde yenisi yazılır (PageCache'teki gibi; sunucu
 *   genelinde aynı anda tek yenileme).
 * - Dosya hiç yoksa (ilk kurulum, yeni dil) o istekte hazırlanır ve yazılır.
 * İçerik değişince en geç ~1 saatte haritada görünür. Harita içeriği SitemapController::build ile aynı (değişmedi).
 */
class SitemapFiles
{
    /** Bu süreden (sn) eski dosya arkada yenilenir */
    public const FRESH = 3600;

    /** Testlerde kapalı (her test kendi veritabanıyla hazırlar; dosyalar testler arasında kalmasın). null = otomatik */
    public static ?bool $enabled = null;

    public static function enabled(): bool
    {
        return self::$enabled ?? !app()->runningUnitTests();
    }

    /** Klasör (testlerde geçici klasör verilir) */
    public static ?string $dir = null;

    public static function dir(): string
    {
        return self::$dir ?? storage_path('app/sitemaps');
    }

    public static function path(string $name): string
    {
        return self::dir() . '/' . preg_replace('/[^a-z0-9-]/', '', $name) . '.xml';
    }

    /** @return array{xml: string, age: int}|null */
    public static function read(string $name): ?array
    {
        $path = self::path($name);
        clearstatcache(true, $path);
        if (!is_file($path) || ($xml = @file_get_contents($path)) === false || $xml === '') {
            return null;
        }

        return ['xml' => $xml, 'age' => max(0, time() - (int) filemtime($path))];
    }

    /** Yarım dosya okunmasın: geçici dosyaya yazılıp yerine taşınır */
    public static function write(string $name, string $xml): void
    {
        if (!is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        $path = self::path($name);
        $tmp = $path . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $xml) === false || !@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException("Site haritası yazılamadı: {$path}");
        }
    }

    /**
     * Haritanın XML'i: dosyadan; yoksa hemen hazırlanır, eskiyse eski verilir ve cevaptan sonra yenilenir.
     *
     * @param  \Closure(): string  $build
     */
    public static function get(string $name, \Closure $build): string
    {
        if (!self::enabled()) {
            return $build();
        }
        $file = rescue(fn () => self::read($name), null, false);
        if ($file === null) {
            $xml = $build();
            rescue(fn () => self::write($name, $xml), null, false);

            return $xml;
        }
        if ($file['age'] >= self::FRESH && \App\Http\Middleware\PageCache::canRefreshInBackground()) {
            app()->terminating(function () use ($name, $build) {
                // aynı anda tek yenileme (paylaşımlı sunucu): kilit doluysa bu sefer atlanır, eski dosya kalır
                $lock = rescue(fn () => Cache::lock('sitemap-file-refresh', 300), null, false);
                if (!$lock || !$lock->get()) {
                    return;
                }
                try {
                    @set_time_limit(300);
                    self::write($name, $build());
                } catch (\Throwable $e) {
                    report($e);
                } finally {
                    $lock->release();
                }
            });
        }

        return $file['xml'];
    }
}
