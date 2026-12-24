<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Site haritası denetimi: haritadaki her adres 200 dönüyor mu, kendini canonical gösteriyor mu, noindex değil mi?
 * Google haritadaki adreste yönlendirme / noindex / başka canonical görünce haritaya güvenmeyi azaltır.
 *
 * Yerelde çalışan siteye sırayla (tek tek) istek atar:
 *   php artisan serve --port 8103
 *   php artisan sitemap:check --base=http://127.0.0.1:8103
 *   php artisan sitemap:check --base=http://127.0.0.1:8103 --type=distance --type=holidays --locale=en
 * Canlı siteye (tripspoiler.com) yalnızca --delay=3 ve üstüyle ve küçük --limit ile çalışır: paylaşımlı sunucu aynı anda
 * gelen isteklerde çöküyor (2026-12-24). Sorun bulunursa çıkış kodu 1.
 */
class SitemapCheck extends Command
{
    protected $signature = 'sitemap:check
        {--base= : sitenin adresi (varsayılan APP_URL)}
        {--type=* : yalnızca bu haritalar (blog, distance, holidays…)}
        {--locale=* : yalnızca bu diller (en, tr)}
        {--limit=0 : her haritadan en fazla bu kadar adres (0 = hepsi)}
        {--delay=0 : iki istek arası bekleme (saniye)}';

    protected $description = 'Site haritasındaki adresleri denetler: 200, kendi canonical, noindex yok';

    public function handle(): int
    {
        $base = rtrim((string) ($this->option('base') ?: config('app.url')), '/');
        $delay = (float) $this->option('delay');
        if (str_contains((string) parse_url($base, PHP_URL_HOST), 'tripspoiler.com') && ($delay < 3 || (int) $this->option('limit') < 1)) {
            $this->error('Canlı site için --delay=3 (ya da fazlası) ve --limit gerekli: sunucu paralel/yoğun istekte çöküyor.');

            return self::FAILURE;
        }

        $index = $this->fetch($base . '/sitemap.xml', 0);
        if (!$index || $index->status() !== 200) {
            $this->error('sitemap.xml açılmadı (' . ($index?->status() ?? 'bağlantı yok') . ')');

            return self::FAILURE;
        }

        $children = $this->locs($index->body(), 'sitemap');
        $types = (array) $this->option('type');
        $locales = (array) $this->option('locale');
        $limit = (int) $this->option('limit');
        $problems = 0;
        $rows = [];

        foreach ($children as $childUrl) {
            if (!preg_match('#/sitemaps/([a-z]{2})-([a-z]+)\.xml$#', $childUrl, $m)) {
                continue;
            }
            [, $locale, $type] = $m;
            if (($types && !in_array($type, $types, true)) || ($locales && !in_array($locale, $locales, true))) {
                continue;
            }
            $child = $this->fetch($this->local($childUrl, $base), $delay);
            if (!$child || $child->status() !== 200) {
                $this->error("{$locale}-{$type}.xml açılmadı");
                $problems++;

                continue;
            }
            $urls = $this->locs($child->body(), 'url');
            $total = count($urls);
            if ($limit > 0) {
                $urls = array_slice($urls, 0, $limit);
            }
            $bad = 0;
            $bar = $this->output->createProgressBar(count($urls));
            $bar->setFormat("{$locale}-{$type}: %current%/%max%");
            foreach ($urls as $url) {
                $bar->advance();
                if ($error = $this->check($url, $base, $delay)) {
                    $bad++;
                    $this->newLine();
                    $this->line("  <fg=red>✗</> {$url} — {$error}");
                }
            }
            $bar->finish();
            $this->newLine();
            $problems += $bad;
            $rows[] = ["{$locale}-{$type}", $total, count($urls), $bad];
        }

        $this->table(['Harita', 'Adres', 'Denetlenen', 'Sorunlu'], $rows);
        $problems ? $this->error("{$problems} sorun bulundu") : $this->info('Hepsi tamam: 200, kendi canonical, noindex yok');

        return $problems ? self::FAILURE : self::SUCCESS;
    }

    /** Bir adresin sorunu (yoksa null) */
    private function check(string $url, string $base, float $delay): ?string
    {
        $response = $this->fetch($this->local($url, $base), $delay);
        if (!$response) {
            return 'bağlantı kurulamadı';
        }
        if ($response->status() !== 200) {
            $to = $response->header('Location');

            return 'durum ' . $response->status() . ($to ? " → {$to}" : '');
        }
        if (str_contains(strtolower((string) $response->header('X-Robots-Tag')), 'noindex')) {
            return 'X-Robots-Tag: noindex';
        }
        $html = $response->body();
        if (preg_match('#<meta\s+name="robots"\s+content="([^"]*)"#i', $html, $m) && str_contains(strtolower($m[1]), 'noindex')) {
            return 'robots: ' . $m[1];
        }
        if (!preg_match('#<link\s+rel="canonical"\s+href="([^"]*)"#i', $html, $m)) {
            return 'canonical yok';
        }
        $canonical = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($this->local($canonical, $base) !== $this->local($url, $base)) {
            return "canonical başka: {$canonical}";
        }

        return null;
    }

    /** Haritadaki adres APP_URL'le yazılmış olabilir: denetlenen sitenin adresine çevrilir */
    private function local(string $url, string $base): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = parse_url($url, PHP_URL_QUERY);

        return $base . $path . ($query ? '?' . $query : '');
    }

    private function fetch(string $url, float $delay): ?\Illuminate\Http\Client\Response
    {
        if ($delay > 0) {
            usleep((int) ($delay * 1_000_000));
        }
        try {
            return Http::withoutRedirecting()->timeout(120)->withHeaders(['User-Agent' => 'TripSpoiler sitemap:check'])->get($url);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<string> <sitemap><loc> ya da <url><loc> adresleri (resim adresleri hariç) */
    private function locs(string $xml, string $tag): array
    {
        preg_match_all('#<' . $tag . '>\s*<loc>([^<]+)</loc>#', $xml, $m);

        return array_map(fn ($loc) => html_entity_decode(trim($loc), ENT_QUOTES | ENT_XML1, 'UTF-8'), $m[1]);
    }
}
