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
