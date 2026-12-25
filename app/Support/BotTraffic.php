<?php

namespace App\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Robot (tarayıcı) ziyaretleri: Googlebot, Bingbot, GPTBot, facebookexternalhit, AhrefsBot… hangi sayfaları ne sıklıkla okuyor.
 * Panel › Analitik › Robotlar gösterir. Bunlar ziyaretçi DEĞİL: normal analitiğe (visits, görüntüleme, tıklama oranı) hiç girmez
 * (normal sayım tarayıcıdaki JavaScript'le olur, resources/js/track.js; robot imzası orada da reddedilir, TrackViewController).
 *
 * Hız (paylaşımlı sunucu): istek sırasında veritabanına yazılmaz. Cevap gittikten sonra tampon dosyaya tek kısa satır eklenir
 * (App\Http\Middleware\RecordBotTraffic); 10 dakikada bir bots:aggregate komutu satırları günlük toplamlara çevirir
 * (tablolar panelde: bot_hits, bot_hits_hourly; yapay zekâ botları ayrıca ai_crawler_hits'e, panel › Analitik › Yapay zekâ).
 *
 * Gizlilik: IP tutulmaz. Yalnızca kendini Googlebot / Bingbot diye tanıtan isteklerin IP'si tampona geçici yazılır; komut
 * "gerçekten Google / Microsoft mu" diye DNS'ten bakar (App\Support\BotVerifier), veritabanına yalnızca doğrulandı / sahte sayısı gider.
 */
class BotTraffic
{
    public const FAMILIES = ['search', 'ai', 'social', 'seo', 'other'];

    /**
     * Kullanıcı ajanında aranan parça (küçük harf) → [panelde görünen ad, tür]. Sıra önemli: ilk eşleşen kazanır
     * (Googlebot-Image, Googlebot'tan önce; Claude-SearchBot, ClaudeBot'tan önce…).
     * Not: "Google-Extended" / "Applebot-Extended" robots.txt izin adıdır, kullanıcı ajanında görünmez; yine de listede.
     */
    public const BOTS = [
        // Arama motorları
        'google-inspectiontool' => ['Google-InspectionTool', 'search'],
        'googlebot-image' => ['Googlebot-Image', 'search'],
        'googlebot-news' => ['Googlebot-News', 'search'],
        'googlebot-video' => ['Googlebot-Video', 'search'],
        'storebot-google' => ['Storebot-Google', 'search'],
        'adsbot-google' => ['AdsBot-Google', 'search'],
        'mediapartners-google' => ['Mediapartners-Google', 'search'],
        'google-extended' => ['Google-Extended', 'ai'],
        'google-cloudvertexbot' => ['Google-CloudVertexBot', 'ai'],
        'googleother' => ['GoogleOther', 'search'],
        'googlebot' => ['Googlebot', 'search'],
        'bingpreview' => ['BingPreview', 'search'],
        'bingbot' => ['Bingbot', 'search'],
        'adidxbot' => ['AdIdxBot', 'search'],
        'yandexbot' => ['YandexBot', 'search'],
        'yandeximages' => ['YandexBot', 'search'],
        'yandexmobilebot' => ['YandexBot', 'search'],
        'baiduspider' => ['Baiduspider', 'search'],
        'duckassistbot' => ['DuckAssistBot', 'ai'],
        'duckduckbot' => ['DuckDuckBot', 'search'],
        'applebot-extended' => ['Applebot-Extended', 'ai'],
        'applebot' => ['Applebot', 'search'],
        'petalbot' => ['PetalBot', 'search'],
        'seznambot' => ['SeznamBot', 'search'],
        'yeti/' => ['Naver Yeti', 'search'],
        'sogou web spider' => ['Sogou', 'search'],
        'qwantbot' => ['Qwantbot', 'search'],
        'qwantify' => ['Qwantbot', 'search'],
        'mojeekbot' => ['MojeekBot', 'search'],
        'coccocbot' => ['CocCocBot', 'search'],
        // Yapay zekâ
        'gptbot' => ['GPTBot', 'ai'],
        'oai-searchbot' => ['OAI-SearchBot', 'ai'],
        'chatgpt-user' => ['ChatGPT-User', 'ai'],
        'claude-searchbot' => ['Claude-SearchBot', 'ai'],
        'claude-user' => ['Claude-User', 'ai'],
        'claudebot' => ['ClaudeBot', 'ai'],
        'claude-web' => ['Claude-Web', 'ai'],
        'anthropic-ai' => ['Anthropic', 'ai'],
        'perplexity-user' => ['Perplexity-User', 'ai'],
        'perplexitybot' => ['PerplexityBot', 'ai'],
        'amazonbot' => ['Amazonbot', 'ai'],
        'bytespider' => ['Bytespider', 'ai'],
        'ccbot' => ['CCBot', 'ai'],
        'meta-externalagent' => ['Meta-ExternalAgent', 'ai'],
        'meta-externalfetcher' => ['Meta-ExternalFetcher', 'ai'],
        'facebookbot' => ['FacebookBot', 'ai'],
        'mistralai-user' => ['MistralAI-User', 'ai'],
        'cohere-ai' => ['Cohere', 'ai'],
        'youbot' => ['YouBot', 'ai'],
        'deepseekbot' => ['DeepSeekBot', 'ai'],
        'ai2bot' => ['AI2Bot', 'ai'],
        'diffbot' => ['Diffbot', 'ai'],
        'timpibot' => ['Timpibot', 'ai'],
        // Sosyal medya / mesajlaşma (paylaşılan bağlantının önizlemesi)
        'facebookexternalhit' => ['facebookexternalhit', 'social'],
        'facebookcatalog' => ['facebookcatalog', 'social'],
        'linkedinbot' => ['LinkedInBot', 'social'],
        'pinterestbot' => ['Pinterestbot', 'social'],
        'slackbot' => ['Slackbot', 'social'],
        'whatsapp' => ['WhatsApp', 'social'],
        'telegrambot' => ['TelegramBot', 'social'],
        'twitterbot' => ['Twitterbot', 'social'],
        'discordbot' => ['Discordbot', 'social'],
        'skypeuripreview' => ['SkypeUriPreview', 'social'],
        'redditbot' => ['Redditbot', 'social'],
        'mastodon' => ['Mastodon', 'social'],
        'bluesky' => ['Bluesky', 'social'],
        'vkshare' => ['VKShare', 'social'],
        'embedly' => ['Embedly', 'social'],
        'iframely' => ['Iframely', 'social'],
        // SEO araçları
        'ahrefs' => ['AhrefsBot', 'seo'],
        'semrush' => ['SemrushBot', 'seo'],
        'siteauditbot' => ['SemrushBot', 'seo'],
        'mj12bot' => ['MJ12bot', 'seo'],
        'dotbot' => ['DotBot', 'seo'],
        'dataforseo' => ['DataForSeoBot', 'seo'],
        'serpstatbot' => ['SerpstatBot', 'seo'],
        'barkrowler' => ['Barkrowler', 'seo'],
        'blexbot' => ['BLEXBot', 'seo'],
        'megaindex' => ['MegaIndex', 'seo'],
        'rogerbot' => ['Moz', 'seo'],
        'screaming frog' => ['Screaming Frog', 'seo'],
        'sitebulb' => ['Sitebulb', 'seo'],
        'seokicks' => ['SEOkicks', 'seo'],
        'linkdexbot' => ['Linkdex', 'seo'],
        'awariobot' => ['AwarioBot', 'seo'],
        'seranking' => ['SE Ranking', 'seo'],
    ];

    /** Kendini bu adla tanıtan istek DNS'ten doğrulanır (App\Support\BotVerifier): ad → kuruluş */
    public const VERIFY = [
        'Googlebot' => 'google', 'Googlebot-Image' => 'google', 'Googlebot-News' => 'google', 'Googlebot-Video' => 'google',
        'Google-InspectionTool' => 'google', 'Storebot-Google' => 'google', 'AdsBot-Google' => 'google', 'GoogleOther' => 'google',
        'Bingbot' => 'bing', 'BingPreview' => 'bing', 'AdIdxBot' => 'bing',
    ];

    /** Tampon bundan büyükse yeni satır eklenmez (komut uzun süre çalışmazsa disk dolmasın) */
    public const HARD_CAP_BYTES = 10 * 1024 * 1024;

    /** Tablolar yokken tampon en fazla bu kadar tutulur (eskiler atılır) */
    public const KEEP_BYTES = 5 * 1024 * 1024;

    /** Sayılmayan adresler: gömülü araçlar, analitik bildirimleri, API / JSON uçları, dosyalar */
    private const SKIP_PREFIXES = ['embed/', 't/', 'api/', 'build/', 'media/', 'storage/', 'livewire/', '_debugbar/', 'up'];

    /**
     * Kullanıcı ajanı → [ad, tür] (robot değilse null). Bilinen listede yoksa genel "bot / crawl / spider / headless" imzası
     * "other" türünde, imzadaki kelimeyle adlandırılır (ör. "FooBot").
     *
     * @return array{0: string, 1: string}|null
     */
    public static function classify(?string $agent): ?array
    {
        $ua = strtolower(trim((string) $agent));
        if ($ua === '' || strlen($ua) > 1000) {
            return null;
        }
        foreach (self::BOTS as $needle => $bot) {
            if (str_contains($ua, $needle)) {
                return $bot;
            }
        }
        // Genel imza (CUBOT telefonları robot değil)
        if (preg_match('/bot|crawl|spider|slurp|headless/', str_replace('cubot', '', $ua))) {
            return [self::genericName((string) $agent), 'other'];
        }

        return null;
    }

    /** "Mozilla/5.0 (compatible; FooBot/2.1; +http://…)" → "FooBot"; bulunamazsa "Diğer" */
    public static function genericName(string $agent): string
    {
        if (preg_match('/(?<![A-Za-z0-9._-])([A-Za-z0-9._-]*(?:bot|crawler|spider|slurp)[A-Za-z0-9._-]*|Headless[A-Za-z]+)/i', $agent, $m)
            && ($name = substr(trim($m[1], '._-'), 0, 40)) !== '') {
            return $name;
        }

        return 'Diğer';
    }

    /** Bu istek / cevap sayılır mı: GET/HEAD, sayfa (HTML, Markdown, robots / llms / site haritası); dosya ve JSON değil */
    public static function isPage(Request $request, Response $response): bool
    {
        $path = ltrim($request->path(), '/');
        foreach (self::SKIP_PREFIXES as $prefix) {
            if ($path === rtrim($prefix, '/') || str_starts_with($path, $prefix)) {
                return false;
            }
        }
        $type = strtolower((string) $response->headers->get('Content-Type'));
        if ($type === '') {
            // Yönlendirme ve boş cevaplar (301, 304…) sayfa isteği sayılır
            return $response->isRedirection() || $response->getStatusCode() === 304;
        }

        return (bool) preg_match('#^(text/html|text/markdown|text/plain|text/xml|application/xml|application/xhtml\+xml|application/rss\+xml|application/atom\+xml)#', $type);
    }

    /** Önbellek durumu (App\Http\Middleware\PageCache'in X-Page-Cache başlığı): hit | miss | - (önbelleğe uğramayan sayfa) */
    public static function cacheState(Response $response): string
    {
        return match ((string) $response->headers->get('X-Page-Cache')) {
            'hit', 'stale' => 'hit',
            'miss', 'refreshed' => 'miss',
            default => '-',
        };
    }

    /**
     * Tampona yazılacak satır (JSON dizi) ya da null (robot değil / sayılmaz).
     * [zaman, ad, tür, adres, durum kodu, ms, önbellek, yapay zekâ adı (Tracker::aiBot) | null, sayfa mı 0/1, IP | null]
     * Yapay zekâ botlarının her okuması (robots.txt, llms.txt dahil) eskisi gibi ai_crawler_hits'e gider; bot_hits'e yalnızca sayfalar.
     */
    public static function line(Request $request, Response $response, int $ms): ?string
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }
        $agent = $request->userAgent();
        $bot = self::classify($agent);
        $ai = Tracker::aiBot($agent);
        $page = $bot !== null && self::isPage($request, $response);
        if (!$page && $ai === null) {
            return null;
        }
        [$name, $family] = $bot ?? [$ai, 'ai'];
        $path = '/' . ltrim($request->path(), '/');
        $path = preg_replace('/[\x00-\x1F\x7F]/', '', $path);
        if (strlen($path) > 255) {
            $path = mb_strcut($path, 0, 255, 'UTF-8');
        }

        return json_encode([
            now(Tracker::TIMEZONE)->format('Y-m-d H:i:s'),
            $name,
            $family,
            $path,
            $response->getStatusCode(),
            max(0, min($ms, 600000)),
            self::cacheState($response),
            $ai,
            $page ? 1 : 0,
            isset(self::VERIFY[$name]) ? Tracker::ip($request) : null,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    public static function dir(): string
    {
        return storage_path('app/bot-traffic');
    }

    public static function bufferPath(): string
    {
        return self::dir() . '/buffer.log';
    }

    /** Tampona tek satır ekler (kilitli ekleme: aynı anda gelen istekler satırları karıştırmaz). Hata sessizce geçilir. */
    public static function append(string $line): void
    {
        $path = self::bufferPath();
        $size = @filesize($path);
        if ($size !== false && $size > self::HARD_CAP_BYTES) {
            return;
        }
        if ($size === false && !is_dir(self::dir())) {
            @mkdir(self::dir(), 0775, true);
        }
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
    }

    /** Tablolar yokken tampon büyümesin: KEEP_BYTES'tan büyükse en eski satırlar atılır (satır sınırından kesilir) */
    public static function trimBuffer(int $keep = self::KEEP_BYTES): void
    {
        $path = self::bufferPath();
        if (!is_file($path) || (int) @filesize($path) <= $keep) {
            return;
        }
        $fh = @fopen($path, 'c+');
        if (!$fh) {
            return;
        }
        try {
            if (!flock($fh, LOCK_EX)) {
                return;
            }
            $size = fstat($fh)['size'];
            fseek($fh, max(0, $size - $keep));
            $tail = (string) stream_get_contents($fh);
            $nl = strpos($tail, "\n");
            $tail = $nl === false ? '' : substr($tail, $nl + 1);
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, $tail);
            fflush($fh);
            flock($fh, LOCK_UN);
        } finally {
            fclose($fh);
        }
    }
}
