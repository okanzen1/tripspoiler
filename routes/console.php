<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// IP → ülke/şehir veritabanı (DB-IP Lite) her ayın 3'ünde yenilenir (canlıda cron: * * * * * php artisan schedule:run)
Illuminate\Support\Facades\Schedule::command('geoip:update')->monthlyOn(3, '05:00')->withoutOverlapping();

// Resimler ana alan adından (tripspoiler.com/media/…, Google Görseller ana siteyi kaynak göstersin): panelin resim klasörüne
// public/media bağlantısını kurar, günde bir internetten doğrular; doğrulanmazsa site panel adreslerinde kalır (App\Support\MainDomainMedia)
Illuminate\Support\Facades\Schedule::command('media:link')->hourlyAt(52)->withoutOverlapping(10);

// Site hızı: önemli sayfaların hazır HTML'i (App\Http\Middleware\PageCache) yeni kod gönderiminden / panel değişikliğinden
// sonra sırayla, tek tek tazelenir (App\Console\Commands\PageCacheWarm). Panelin site:cache-refresh'i (0, 10, 20…) ile
// aynı dakikaya düşmesin diye 5, 15, 25…; en fazla 150 sn sürer, kalan bir sonrakine kalır
Illuminate\Support\Facades\Schedule::command('page-cache:warm')->cron('5-59/10 * * * *')->withoutOverlapping(15)->runInBackground();

// Site haritaları hazır dosyadan verilir (App\Support\SitemapFiles): saatte bir sırayla yeniden yazılır, Google hiçbir
// zaman haritanın hazırlanmasını beklemez (eskiden önbellek dolunca tr-blog 30 sn'de açılmıyordu). page-cache:warm ve
// panelin site:cache-refresh'iyle aynı dakikaya düşmesin diye :37
Illuminate\Support\Facades\Schedule::command('sitemap:build')->hourlyAt(37)->withoutOverlapping(30)->runInBackground();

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
