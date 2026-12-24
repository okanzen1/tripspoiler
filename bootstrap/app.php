<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Gerçek ziyaretçi IP'si: yalnızca Cloudflare / yerel ağdan gelen X-Forwarded-For'a güvenilir (hız sınırları kişi başına çalışsın)
        $middleware->trustProxies(at: \App\Support\TrustedProxies::all(), headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR);
        $middleware->prepend(\App\Http\Middleware\CanonicalHost::class);
        $middleware->append(\App\Http\Middleware\CacheImages::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Yapay zekâ ajanları: Link başlığı, Markdown hali, HTML boşluk sıkıştırma
        $middleware->append(\App\Http\Middleware\AgentFriendly::class);
        // Yapay zekâ tarayıcılarının okuduğu sayfalar (günlük toplam; panel › Analitik › Yapay zekâ)
        $middleware->append(\App\Http\Middleware\RecordAiCrawlers::class);
        // Herkese aynı görünen sayfaların hazır HTML'i (oturum açıldıktan sonra: form güvenlik kodu her ziyaretçiye kendi)
        $middleware->appendToGroup('web', \App\Http\Middleware\PageCache::class);
        // Analitik bildirimleri tarayıcıdan arka planda gelir (sendBeacon, resources/js/track.js), CSRF anahtarı taşımaz
        $middleware->validateCsrfTokens(except: ['t/view', 't/click', 't/leave']);
        // Çerez onayı tarayıcıda (JavaScript) yazılır; şifresiz okunur (partials/cookie-consent)
        $middleware->encryptCookies(except: ['ts_consent', 'ts_staff']); // ts_staff: panel yazar, ekip analitikte sayılmaz
        $middleware->alias([
            'localeSessionRedirect' => LocaleSessionRedirect::class,
            'localizationRedirect' => LaravelLocalizationRedirectFilter::class,
            'localeViewPath' => LaravelLocalizationViewPath::class,
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {
        // Eski / adı değişmiş adresler 404 yerine güncel sayfaya kalıcı yönlenir (App\Support\LegacyRedirects)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
            return \App\Support\LegacyRedirects::respond($request);
        });
    })->create();
