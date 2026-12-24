<?php

namespace App\Console\Commands;

use App\Http\Controllers\CityController;
use App\Http\Middleware\PageCache;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\Visit;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;
use Throwable;

/**
 * Önemli sayfaları hazır tutar (App\Http\Middleware\PageCache): yeni kod gönderiminden / panel değişikliğinden sonra
 * Google ve ziyaretçi hazırlanmamış (1-3 sn) sayfaya denk gelmesin.
 *
 * Sıra: 1) ziyaretçiye eski verilip o an yenilenemeyen sayfalar (PageCache::QUEUE), 2) ana sayfalar (önce en, tr),
 * 3) şehir sayfaları (en, tr), yerler, son blog yazıları ve son 14 günün en çok açılan sayfaları — önce hiç hazır
 * olmayanlar, sonra eskimişler, 4) site haritaları (önbellekte yoksa).
 * Taze sayfaya istek atılmaz: durum aynı sunucudaki önbellek dosyasından okunur. Sayfalar TEK TEK, aralarında bekleyerek
 * istenir (paylaşımlı sunucu aynı anda birkaç ağır istekte çöktü, 2026-12-24); süre sınırı dolunca kalan bir sonraki
 * çalışmaya kalır. Sunucu arka arkaya hata verirse çalışma durur.
 * Zamanlayıcı: 10 dk'da bir (routes/console.php).
 */
class PageCacheWarm extends Command
{
    protected $signature = 'page-cache:warm
        {--max-time=150 : En fazla kaç saniye çalışsın}
        {--pause=1500 : Hazırlanan sayfadan sonra kaç milisaniye beklensin}
        {--dry-run : İstek atmadan sırayı göster}';

    protected $description = 'Önemli sayfaların hazır HTML\'ini (sayfa önbelleği) sırayla, sunucuyu yormadan tazeler';

    /** İsteğe rağmen önbelleğe girmeyen adresler (bir gün tekrar denenmez) */
    private const SKIP = 'page-cache:warm-skip';

    public function handle(): int
    {
        $started = microtime(true);
        $deadline = $started + max(5, (int) $this->option('max-time'));
        $pause = max(0, (int) $this->option('pause')) * 1000;
        $dry = (bool) $this->option('dry-run');

        $base = rtrim((string) config('app.url'), '/');
        // Önbellek anahtarı canlıdaki gerçek adresle (şema + alan adı) kurulur; PageCache son gördüğünü yazar
        $keyBase = rtrim((string) (rescue(fn () => Cache::store('file')->get(PageCache::BASE), null, false) ?: $base), '/');

        $queue = $dry ? [] : (array) rescue(fn () => Cache::store('file')->pull(PageCache::QUEUE, []), [], false);
        $skip = (array) rescue(fn () => Cache::store('file')->get(self::SKIP, []), [], false);

        $plan = collect(array_keys($queue))->reverse()->map(fn ($p) => [$p, 'queue'])
            ->concat($this->homes()->map(fn ($p) => [$p, 'home']));
        $important = $this->important()->reject(fn ($p) => isset($skip[$p]));
        $states = $important->mapWithKeys(fn ($p) => [$p => PageCache::state($keyBase . $p)]);
        $plan = $plan
            ->concat($important->filter(fn ($p) => $states[$p] === 'missing')->map(fn ($p) => [$p, 'missing']))
            ->concat($important->filter(fn ($p) => $states[$p] === 'stale')->map(fn ($p) => [$p, 'stale']))
            ->unique(fn ($item) => $item[0])->values();

        $done = ['rendered' => 0, 'fresh' => 0, 'failed' => 0];
        $failures = 0;
        $left = [];
        foreach ($plan as $i => [$path, $why]) {
            if (microtime(true) > $deadline || $failures >= 3) {
                // kalanların sıradakileri bir sonraki çalışmaya
                foreach ($plan->slice($i) as [$rest, $restWhy]) {
                    if ($restWhy === 'queue') {
                        $left[] = $rest;
                    }
                }
                break;
            }
            if (PageCache::state($keyBase . $path) === 'fresh') {
                $done['fresh']++;

                continue;
            }
            if ($dry) {
                $this->line("{$why}\t{$path}");

                continue;
            }
            $response = rescue(fn () => Http::withHeaders([
                'User-Agent' => 'TripSpoilerCacheWarm/1.0',
                PageCache::WARM_HEADER => PageCache::warmToken(),
            ])->withoutRedirecting()->timeout(60)->get($base . $path), null, false);

            if (!$response || $response->serverError()) {
                $done['failed']++;
                $failures++;
                usleep($pause * 2);

                continue;
            }
            $failures = 0;
            if (!$response->successful() || $response->header('X-Page-Cache') === '') {
                $skip[$path] = time(); // önbelleğe girmeyen sayfa (yok, yönleniyor ya da farklı sayfa türü)
            }
            $done['rendered']++;
            usleep($pause); // hazırlanan (ağır) sayfadan sonra sunucuya nefes
        }

        if (!$dry) {
            foreach ($left as $path) {
                PageCache::enqueue($path);
            }
            rescue(fn () => Cache::store('file')->put(self::SKIP, array_filter($skip, fn ($at) => $at > time() - 86400), 86400), null, false);
            $done['sitemaps'] = microtime(true) < $deadline && $failures < 3 ? $this->sitemaps($base, $deadline, $pause) : 0;
        }

        $this->info(sprintf('%d sayfa hazırlandı, %d zaten tazeydi, %d hata%s, %d sn.',
            $done['rendered'], $done['fresh'], $done['failed'],
            isset($done['sitemaps']) ? ", {$done['sitemaps']} site haritası" : '', (int) round(microtime(true) - $started)));

        return self::SUCCESS;
    }

    /** Ana sayfalar: önce İngilizce ve Türkçe, sonra diğer diller */
    private function homes(): Collection
    {
        $locales = array_keys(LaravelLocalization::getSupportedLocales());
        usort($locales, fn ($a, $b) => (array_search($a, ['en', 'tr'], true) === false ? 2 : array_search($a, ['en', 'tr'], true))
            <=> (array_search($b, ['en', 'tr'], true) === false ? 2 : array_search($b, ['en', 'tr'], true)));

        return collect($locales)->map(fn ($code) => '/' . $code);
    }

    /** Google'ın ve ziyaretçinin en çok açtığı sayfalar */
    private function important(): Collection
    {
        $paths = collect();
        try {
            $cityIds = CityController::guideCityIds();
            $cities = City::visible()->where(fn ($q) => $q->whereIn('id', $cityIds)->orWhereHas('activities', fn ($a) => $a->active()))
                ->orderByDesc('population')->pluck('slug');
            foreach (['en', 'tr'] as $locale) {
                $paths = $paths->concat($cities->map(fn ($slug) => "/{$locale}/cities/{$slug}"));
            }
            $paths = $paths->concat(Attraction::visible()->orderBy('sort_order')->orderBy('id')->pluck('slug')->map(fn ($slug) => "/en/attractions/{$slug}"));
            $paths = $paths->concat(Blog::published()->orderByDesc('published_at')->orderByDesc('id')->limit(30)->pluck('slug')->map(fn ($slug) => "/en/blog/{$slug}"));
        } catch (Throwable $e) {
            report($e);
        }
        try {
            $paths = $paths->concat(Visit::query()
                ->where('created_at', '>=', now()->subDays(14))
                ->where('path', 'not like', '%?%')
                ->selectRaw('path, count(*) as n')->groupBy('path')->orderByDesc('n')
                ->limit(150)->pluck('path'));
        } catch (Throwable) {
            // ziyaret tablosu yoksa (yerel kurulum) yalnızca yukarıdakiler
        }

        // yalnızca sayfa önbelleğine giren türde adresler
        return $paths->filter(fn ($path) => is_string($path) && strlen($path) < 300
            && preg_match('#^/[a-z]{2}/(cities|activities|attractions|blog)/[a-z0-9][a-z0-9/-]*$#', $path)
            && !preg_match('#^/[a-z]{2}/blog/feed$#', $path))
            ->unique()->values();
    }

    /** Site haritaları: önbellekte yoksa sırayla bir kez istenir (Google beklemesin) */
    private function sitemaps(string $base, float $deadline, int $pause): int
    {
        $urls = ['/sitemap.xml' => 'sitemap-index:v2.xml'];
        foreach (['en', 'tr'] as $locale) {
            foreach (\App\Http\Controllers\SitemapController::TYPES as $type) {
                $urls["/sitemaps/{$locale}-{$type}.xml"] = "sitemap:{$locale}:{$type}";
            }
        }
        $count = 0;
        foreach ($urls as $path => $key) {
            if (microtime(true) > $deadline) {
                break;
            }
            if (rescue(fn () => Cache::has($key), false, false)) {
                continue;
            }
            $response = rescue(fn () => Http::withHeaders(['User-Agent' => 'TripSpoilerCacheWarm/1.0'])->timeout(60)->get($base . $path), null, false);
            if (!$response || $response->serverError()) {
                break;
            }
            $count++;
            usleep($pause);
        }

        return $count;
    }
}
