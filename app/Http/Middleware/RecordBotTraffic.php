<?php

namespace App\Http\Middleware;

use App\Support\BotTraffic;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Robot ziyaretleri (App\Support\BotTraffic): Googlebot, GPTBot, facebookexternalhit… hangi sayfayı okudu.
 * Panel › Analitik › Robotlar ve › Yapay zekâ. Bunlar trafiğe (ziyaretçi, görüntüleme) eklenmez.
 *
 * Veritabanına gidilmez: cevap gönderildikten sonra (terminate) tampon dosyaya tek satır eklenir; insanlar için yalnızca
 * kullanıcı ajanına bir kez bakılır. Hata olursa sessizce geçilir: sayaç yüzünden sayfa asla bozulmaz.
 * (Eskiden App\Http\Middleware\RecordAiCrawlers her yapay zekâ okumasında ai_crawler_hits'e doğrudan yazıyordu; artık o
 * tablo da bu tampondan, bots:aggregate ile dolar.)
 */
class RecordBotTraffic
{
    private const ATTRIBUTE = 'bot_traffic_line';

    public function handle(Request $request, Closure $next): Response
    {
        $started = microtime(true);
        $response = $next($request);

        rescue(function () use ($request, $response, $started) {
            $from = defined('LARAVEL_START') ? min((float) LARAVEL_START, $started) : $started;
            $line = BotTraffic::line($request, $response, (int) round((microtime(true) - $from) * 1000));
            if ($line !== null) {
                $request->attributes->set(self::ATTRIBUTE, $line);
            }
        }, null, false);

        return $response;
    }

    /** Cevap gönderildikten sonra: robot beklemez */
    public function terminate(Request $request, Response $response): void
    {
        if (is_string($line = $request->attributes->get(self::ATTRIBUTE))) {
            rescue(fn () => BotTraffic::append($line), null, false);
        }
    }
}
