<?php

namespace App\Http\Middleware;

use App\Support\EmbedUsage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gömülü araç hangi sayfada kullanılıyor (App\Support\EmbedUsage): /embed grubunun tamamına bağlı (routes/web.php),
 * yeni araç türleri de kendiliğinden sayılır. Veritabanına gidilmez; cevap gönderildikten sonra tampon dosyaya bir satır
 * eklenir (önbellekten verilen hızlı yol aynı hızda kalır). Hata olursa sessizce geçilir: sayaç yüzünden araç asla bozulmaz.
 */
class RecordEmbedUse
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /** Cevap gönderildikten sonra (terminable middleware): ziyaretçi beklemez */
    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethod('GET') && $response->getStatusCode() < 400) {
            rescue(function () use ($request) {
                if (($line = EmbedUsage::line($request)) !== null) {
                    EmbedUsage::append($line);
                }
            }, null, false);
        }
    }
}
