<?php

namespace App\Http\Middleware;

use App\Support\HtmlToMarkdown;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yapay zekâ ajanları ve tarayıcılar için (Hostinger "AI görünürlüğü" önerileri):
 *  - Link başlığı: llms.txt (site özeti), site haritası ve sayfanın Markdown hali (RFC 8288)
 *  - "Accept: text/markdown" isteyene sayfanın ana içeriği Markdown olarak döner (HTML'den çok daha az token)
 *  - HTML'de iki etiket arasındaki boşluklar sıkıştırılır (metinler, script / style / pre / textarea ve HTML yorumları
 *    olduğu gibi kalır: Alpine kodundaki satır sonları ve yorumlar bozulmasın)
 *  - Açılış etiketlerinin içinde öznitelikler arasındaki boşluk (Blade'in çok satırlı etiketleri) ve class="…"
 *    değerlerindeki satır sonu/girinti tek boşluğa iner. Diğer öznitelik değerlerine (x-data, @click… içindeki JS)
 *    hiç dokunulmaz: oradaki satır sonları // yorumlarını bitirir
 */
class AgentFriendly
{
    private const PROTECTED = '#<(script|style|pre|textarea)\b[^>]*>.*?</\1>|<!--.*?-->#is';

    /**
     * Açılış etiketi, tarayıcının okuduğu gibi: ad, sonra öznitelikler (değer tırnaklı ya da tırnaksız), sonda > ya da />.
     * Tırnak içindeki ">" (ör. Alpine'deki "=>") etiketi bitirmez.
     */
    private const START_TAG = '#<[a-zA-Z][^\s/>]*+(?:\s++[^\s"\'>/=]++(?:\s*+=\s*+(?:"[^"]*+"|\'[^\']*+\'|[^\s"\'>]++))?+)*+\s*+/?>#';

    /** Etiket içinde: class değeri | başka tırnaklı değer (dokunulmaz) | boşluk dizisi */
    private const TAG_PARTS = '#(?<=\s)class="([^"]*+)"|"[^"]*+"|\'[^\']*+\'|\s{2,}+|[\t\r\n\f]#';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true) || $response->getStatusCode() !== 200
            || !str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }

        $base = rtrim(config('app.url'), '/');
        $self = $request->url();
        $response->headers->set('Link', implode(', ', [
            '<' . $base . '/llms.txt>; rel="describedby"; type="text/plain"',
            '<' . $base . '/sitemap.xml>; rel="sitemap"; type="application/xml"',
            '<' . $self . '>; rel="alternate"; type="text/markdown"',
        ]));
        $response->headers->set('Vary', trim(implode(', ', array_filter([$response->headers->get('Vary'), 'Accept'])), ', '));

        // HEAD isteğinde gövde yok: sadece başlıklar
        if (!is_string($content = $response->getContent()) || $content === '') {
            return $response;
        }

        if ($this->wantsMarkdown($request)) {
            return response(HtmlToMarkdown::page($content, $self), 200, [
                'Content-Type' => 'text/markdown; charset=UTF-8',
                'Vary' => 'Accept',
                'Link' => $response->headers->get('Link'),
                'X-Robots-Tag' => 'noindex',
            ]);
        }

        $response->setContent($this->minify($content));
        $this->compress($request, $response);

        return $response;
    }

    /**
     * HTML'i gzip (seviye 6) ile sıkıştırır. Sunucunun (LiteSpeed) kendi Brotli sıkıştırması dinamik sayfada zayıf
     * kalıyordu: anasayfa br ile 88 KB, gzip ile 57 KB. Zaten sıkıştırılmış cevaba sunucu tekrar dokunmaz.
     */
    private function compress(Request $request, Response $response): void
    {
        if (!function_exists('gzencode') || $response->headers->has('Content-Encoding')
            || !str_contains(strtolower((string) $request->header('Accept-Encoding')), 'gzip')) {
            return;
        }
        $gzipped = gzencode((string) $response->getContent(), 6);
        if ($gzipped === false) {
            return;
        }
        $response->setContent($gzipped);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', trim(implode(', ', array_unique(array_filter(array_map('trim', [...explode(',', (string) $response->headers->get('Vary')), 'Accept-Encoding'])))), ', '));
        $response->headers->remove('Content-Length');
    }

    private function wantsMarkdown(Request $request): bool
    {
        $accept = strtolower((string) $request->header('Accept'));

        return str_contains($accept, 'text/markdown')
            && (!str_contains($accept, 'text/html') || strpos($accept, 'text/markdown') < strpos($accept, 'text/html'));
    }

    /** Yalnızca iki etiket arasındaki boşluğu (">   <") tek boşluğa indirir; korunan bloklara dokunmaz */
    private function minify(string $original): string
    {
        $blocks = [];
        $html = preg_replace_callback(self::PROTECTED, function ($m) use (&$blocks) {
            $blocks[] = $m[0];

            return "\x00" . (count($blocks) - 1) . "\x00";
        }, $original);
        if ($html === null) {
            return $original;
        }

        $html = preg_replace('/>\s{2,}</u', '> <', $html);
        if ($html === null) {
            return $original;
        }

        // açılış etiketlerinin içi: öznitelikler arası boşluk ve class değerleri
        $html = preg_replace_callback(self::START_TAG, fn ($tag) => preg_replace_callback(self::TAG_PARTS, function ($part) {
            if (isset($part[1])) {
                return 'class="' . trim(preg_replace('/\s+/', ' ', $part[1])) . '"';
            }

            return $part[0][0] === '"' || $part[0][0] === "'" ? $part[0] : ' ';
        }, $tag[0]) ?? $tag[0], $html);
        if ($html === null) {
            return $original;
        }

        return preg_replace_callback("/\x00(\d+)\x00/", fn ($m) => $blocks[(int) $m[1]], $html) ?? $original;
    }
}
