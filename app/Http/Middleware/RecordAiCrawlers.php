<?php

namespace App\Http\Middleware;

use App\Support\Tracker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yapay zekâ tarayıcıları (GPTBot, ClaudeBot, PerplexityBot, ChatGPT-User…) hangi sayfaları okuyor: panel › Analitik › Yapay zekâ.
 * Bunlar JavaScript çalıştırmadığı için normal ziyaret sayımına (resources/js/track.js) hiç girmez; burada sunucu
 * tarafında yakalanır. Her istek ayrı satır değil, günlük toplam: (gün, bot, adres) başına tek satır, hits +1.
 * Cevap gönderildikten sonra yazılır (ziyaretçi/bot beklemez). Tablo yoksa (panelde migrate yapılmadıysa) hiçbir şey yapılmaz,
 * yazma hata verirse sessizce geçilir: sayaç yüzünden sayfa asla bozulmaz.
 */
class RecordAiCrawlers
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (in_array($request->getMethod(), ['GET', 'HEAD'], true) && $response->getStatusCode() < 400
            && ($bot = Tracker::aiBot($request->userAgent())) !== null && Tracker::aiCrawlersReady()) {
            $path = Str::limit('/' . ltrim($request->path(), '/'), 255, '');
            app()->terminating(fn () => self::record($bot, $path));
        }

        return $response;
    }

    public static function record(string $bot, string $path): void
    {
        $now = now(Tracker::TIMEZONE);
        rescue(fn () => DB::table('ai_crawler_hits')->upsert(
            [['date' => $now->toDateString(), 'bot' => $bot, 'path' => $path, 'hits' => 1, 'last_at' => $now->format('Y-m-d H:i:s')]],
            ['date', 'bot', 'path'],
            ['hits' => DB::raw('hits + 1'), 'last_at'],
        ), null, false);
    }
}
