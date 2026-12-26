<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// IP → ülke/şehir veritabanı (DB-IP Lite) her ayın 3'ünde yenilenir (canlıda cron: * * * * * php artisan schedule:run)
Illuminate\Support\Facades\Schedule::command('geoip:update')->monthlyOn(3, '05:00')->withoutOverlapping();

// Ziyaretlerin geldiği ağ (ev interneti mi, sunucu mu): panel robotları bununla ayırır (App\Console\Commands\VisitsNetwork)
Illuminate\Support\Facades\Schedule::command('visits:network')->cron('4-59/5 * * * *')->withoutOverlapping(10);

// Resimler ana alan adından (tripspoiler.com/media/…, Google Görseller ana siteyi kaynak göstersin): panelin resim klasörüne
// public/media bağlantısını kurar, günde bir internetten doğrular; doğrulanmazsa site panel adreslerinde kalır (App\Support\MainDomainMedia)
Illuminate\Support\Facades\Schedule::command('media:link')->hourlyAt(52)->withoutOverlapping(10);

// Site hızı: önemli sayfaların hazır HTML'i (App\Http\Middleware\PageCache) yeni kod gönderiminden / panel değişikliğinden
// sonra sırayla, tek tek tazelenir (App\Console\Commands\PageCacheWarm). Sayfaları önceden hazırlayan TEK iş budur (panelin
// site:cache-refresh'i artık yalnızca değişiklikleri yansıtır, 0 ve 30'da). 2026-12-25 işlemci acili: 10 dk'da bir 150 sn →
// 30 dk'da bir (5 ve 35) en fazla 60 sn / 40 sayfa; sunucu yoğunsa o tur atlanır (App\Support\ServerLoad)
Illuminate\Support\Facades\Schedule::command('page-cache:warm --max-time=60 --limit=40')->cron('5,35 * * * *')->withoutOverlapping(15)->runInBackground()
    ->skip(fn () => App\Support\ServerLoad::busy('page-cache:warm'));

// Ziyaretçiye eski verilip o an yenilenemeyen sayfalar (başka sayfa yenileniyordu / sunucu yoğundu) yarım saat beklemesin:
// dakikada bir, yalnızca bekleyen varsa, en fazla 25 sn / 6 sayfa; robotların açtıkları girmez, sunucu yoğunken çalışmaz.
// Yukarıdaki yarım saatlik işle aynı dakikalara düşmez
Illuminate\Support\Facades\Schedule::command('page-cache:warm --queue --max-time=25 --limit=6')->cron('0-4,7-34,37-59 * * * *')->withoutOverlapping(5)->runInBackground()
    ->when(fn () => App\Http\Middleware\PageCache::hasQueue() && !App\Support\ServerLoad::high());

// Site haritaları hazır dosyadan verilir (App\Support\SitemapFiles): saatte bir sırayla yeniden yazılır, Google hiçbir
// zaman haritanın hazırlanmasını beklemez (eskiden önbellek dolunca tr-blog 30 sn'de açılmıyordu). page-cache:warm ve
// panelin site:cache-refresh'iyle aynı dakikaya düşmesin diye :37
Illuminate\Support\Facades\Schedule::command('sitemap:build')->hourlyAt(37)->withoutOverlapping(30)->runInBackground()
    ->skip(fn () => App\Support\ServerLoad::busy('sitemap:build'));

// Dosya önbelleğinde süresi dolmuş kayıtlar (hazır sayfalar 3 gün, gömülü araçlar 1 gün…) yalnızca biri onları tekrar okuyunca
// silinir; hiç açılmayan sayfaların dosyası diskte birikmesin diye her gece süresi geçmişler silinir (App\Console\Commands\PruneFileCache)
Illuminate\Support\Facades\Schedule::command('cache:prune-files')->dailyAt('04:40')->withoutOverlapping(30);

// Gömülü araçların kullanıldığı siteler (App\Support\EmbedUsage): istekler tampon dosyaya satır yazar, bu komut 10 dakikada bir
// sırayla günlük toplamlara işler (en fazla 50.000 satır). Tablolar panelde; yoksa tampon saklanır. Diğer işlerle çakışmasın diye 3, 13, 23…
Illuminate\Support\Facades\Schedule::command('embeds:aggregate')->cron('3-59/10 * * * *')->withoutOverlapping(10);

// Robot ziyaretleri (Googlebot, GPTBot…; App\Support\BotTraffic): istekler tampon dosyaya satır yazar, bu komut 10 dakikada bir
// günlük / saatlik toplamlara işler, Googlebot / Bingbot'u DNS'ten doğrular (panel › Analitik › Robotlar ve › Yapay zekâ).
// Tablolar panelde; yoksa tampon saklanır. embeds:aggregate (3, 13…) ve page-cache:warm (5, 15…) ile çakışmasın diye 7, 17, 27…
Illuminate\Support\Facades\Schedule::command('bots:aggregate')->cron('7-59/10 * * * *')->withoutOverlapping(10);


// Site aramasının dizini (App\Support\SearchIndex): değişen diller sırayla hazırlanır, ziyaretçi beklemez. page-cache:warm (5, 35),
// panelin site:cache-refresh'i (0, 30) ve sitemap:build (37) ile çakışmasın diye 12 ve 42
Illuminate\Support\Facades\Schedule::command('search:index --max-time=60')->cron('12,42 * * * *')->withoutOverlapping(15)->runInBackground()
    ->skip(fn () => App\Support\ServerLoad::busy('search:index'));
