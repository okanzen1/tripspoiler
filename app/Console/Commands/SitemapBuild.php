<?php

namespace App\Console\Commands;

use App\Http\Controllers\SitemapController;
use App\Http\Middleware\PageCache;
use App\Support\SitemapFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Site haritalarını hazır dosyaya yazar (App\Support\SitemapFiles): dizin + dizinde listelenen dillerin (en, tr) bütün
 * haritaları, TEK TEK ve aralarında bekleyerek (paylaşımlı sunucu). Siteye istek atmaz, haritayı aynı işlemde hazırlar.
 * Adresler canlıdaki gerçek adresle (PageCache'in son gördüğü şema + alan adı; yoksa APP_URL) yazılır.
 * Zamanlayıcı: saatte bir (routes/console.php); page-cache:warm da 10 dakikada bir eksik dosyayı --missing ile tamamlar.
 *
 *   php artisan sitemap:build                 en + tr + dizin
 *   php artisan sitemap:build --locales=all   bütün diller
 *   php artisan sitemap:build --missing       yalnızca dosyası olmayanlar
 */
class SitemapBuild extends Command
{
    protected $signature = 'sitemap:build
        {--locales= : virgülle diller (varsayılan: dizindeki diller; all = hepsi)}
        {--missing : yalnızca dosyası olmayan haritalar}
        {--pause=300 : iki harita arası bekleme (ms)}';

    protected $description = 'Site haritalarını sırayla hazır dosyaya yazar (Google beklemesin)';

    public function handle(SitemapController $sitemaps): int
    {
        $started = microtime(true);
        $base = rtrim((string) (rescue(fn () => Cache::store('file')->get(PageCache::BASE), null, false) ?: config('app.url')), '/');
        URL::forceRootUrl($base);
        if (str_starts_with($base, 'https://')) {
            URL::forceScheme('https');
        }

        $all = $sitemaps->locales();
        $option = (string) $this->option('locales');
        $locales = $option === 'all' ? $all : array_values(array_intersect($option !== '' ? array_map('trim', explode(',', $option)) : SitemapController::INDEX_LOCALES, $all));

        $jobs = ['index' => fn () => $sitemaps->renderIndex()];
        foreach ($locales as $locale) {
            foreach (SitemapController::TYPES as $type) {
                $jobs["{$locale}-{$type}"] = fn () => $sitemaps->render($locale, $type);
            }
        }

        $written = 0;
        $failed = 0;
        foreach ($jobs as $name => $build) {
            if ($this->option('missing') && SitemapFiles::read($name) !== null) {
                continue;
            }
            $t = microtime(true);
            try {
                SitemapFiles::write($name, $build());
                $written++;
                $this->line(sprintf('%-20s %5.1f sn', $name, microtime(true) - $t), verbosity: 'v');
            } catch (Throwable $e) {
                report($e);
                $failed++;
                $this->error("{$name}: {$e->getMessage()}");
            }
            usleep(max(0, (int) $this->option('pause')) * 1000);
        }

        $this->info(sprintf('%d site haritası yazıldı, %d hata, %d sn.', $written, $failed, (int) round(microtime(true) - $started)));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
