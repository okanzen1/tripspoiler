<?php

namespace App\Console\Commands;

use App\Support\SearchIndex;
use Illuminate\Console\Command;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Site aramasının dizinini (App\Support\SearchIndex) dil dil, sırayla hazırlar; böylece hiçbir ziyaretçi hazırlanmasını beklemez.
 * İçeriği değişmemiş dil atlanır. Zamanlayıcı 30 dakikada bir çalıştırır; siteyi güncelledikten sonra bir kez elle çalıştırılabilir.
 */
class SearchIndexBuild extends Command
{
    protected $signature = 'search:index
        {--max-time=120 : En fazla kaç saniye çalışsın (kalan diller bir sonraki çalışmaya)}
        {--pause=700 : Hazırlanan dilden sonra kaç milisaniye beklensin}
        {--force : Değişmemiş dilleri de yeniden hazırla}';

    protected $description = 'Site aramasının dizinini her dil için hazırlar (değişmeyen dil atlanır)';

    public function handle(): int
    {
        $started = microtime(true);
        $locales = array_keys(LaravelLocalization::getSupportedLocales());
        usort($locales, fn ($a, $b) => (int) !in_array($a, ['en', 'tr'], true) <=> (int) !in_array($b, ['en', 'tr'], true));

        $force = (bool) $this->option('force');
        $built = $current = $left = 0;
        foreach ($locales as $locale) {
            if (!$force && !SearchIndex::isStale($locale)) {
                $current++;
            } elseif (microtime(true) - $started > (int) $this->option('max-time')) {
                $left++;
            } elseif ($force ? (bool) SearchIndex::rebuild($locale) : SearchIndex::refresh($locale)) {
                $built++;
                gc_collect_cycles();
                usleep(max(0, (int) $this->option('pause')) * 1000);
            } else {
                $current++;
            }
        }
        $this->info(sprintf('Arama dizini: %d dil hazırlandı, %d dil günceldi%s, %d sn.', $built, $current,
            $left ? ", {$left} dil sonraya kaldı" : '', (int) round(microtime(true) - $started)));

        return self::SUCCESS;
    }
}
