<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ziyaretçi takibi için ortak bilgiler (panel > Analitik bunları okur).
 * Ziyaretçi ve oturum tarayıcıdaki rastgele kimliklerdir; IP veritabanında yalnızca şifreli durur, 6 ay sonra silinir.
 *   ts_vid  ziyaretçi, 1 yıl     ts_sid  oturum, son hareketten 30 dk sonra biter
 */
class Tracker
{
    /**
     * Analitik saatleri her zaman bu saat diliminde yazılır (panel de öyle okur). Sunucunun ya da .env'nin
     * APP_TIMEZONE ayarı farklı olsa bile "son 5 dakika" ve günlük sayılar kaymasın.
     */
    public const TIMEZONE = 'Europe/Istanbul';

    /**
     * Kalma süresi / tıklama haritası tabloları var mı (panelde migrate yapılınca gelir). Yoksa site eskisi gibi çalışır.
     */
    public static function engagementReady(): bool
    {
        return once(fn () => (bool) \Illuminate\Support\Facades\Cache::remember('track:engagement-ready', 600,
            fn () => \Illuminate\Support\Facades\Schema::hasTable('page_clicks') ? 1 : 0));
    }

    /**
     * visits.interacted sütunu var mı (panelde migrate yapılınca gelir). Yoksa el hareketi bilgisi yazılmaz.
     */
    public static function interactionReady(): bool
    {
        return once(fn () => (bool) \Illuminate\Support\Facades\Cache::remember('track:interaction-ready', 600,
            fn () => \Illuminate\Support\Facades\Schema::hasColumn('visits', 'interacted') ? 1 : 0));
    }

    /**
     * affiliate_clicks.type sütunu var mı (panelde migrate yapılınca gelir). Yoksa tıklama türsüz yazılır.
     */
    public static function clickTypeReady(): bool
    {
        return once(fn () => (bool) \Illuminate\Support\Facades\Cache::remember('track:click-type-ready', 600,
            fn () => \Illuminate\Support\Facades\Schema::hasColumn('affiliate_clicks', 'type') ? 1 : 0));
    }

    public static function now(): string
    {
        return now(self::TIMEZONE)->format('Y-m-d H:i:s');
    }

    /**
     * Yapay zekâ tarayıcıları (sayfayı okuyan bot) → panelde görünen ad. Sıra önemli: ilk eşleşen kazanır.
     * Bunlar JavaScript çalıştırmadığı için ziyaret sayılmaz; sunucu tarafında tampona yazılır, bots:aggregate ai_crawler_hits'e
     * günlük toplam olarak işler (App\Http\Middleware\RecordBotTraffic, panel › Analitik › Yapay zekâ).
     * Not: "Google-Extended" ve "Applebot-Extended" ayrı tarayıcı değil, robots.txt izin adı; okuma Googlebot / Applebot ile olur.
     */
    public const AI_BOTS = [
        'gptbot' => 'GPTBot',
        'oai-searchbot' => 'OAI-SearchBot',
        'chatgpt-user' => 'ChatGPT-User',
        'chatgpt' => 'ChatGPT',
        'claudebot' => 'ClaudeBot',
        'claude-searchbot' => 'Claude-SearchBot',
        'claude-user' => 'Claude-User',
        'claude-web' => 'Claude-Web',
        'anthropic-ai' => 'Anthropic',
        'perplexitybot' => 'PerplexityBot',
        'perplexity-user' => 'Perplexity-User',
        'google-cloudvertexbot' => 'Google-CloudVertexBot',
        'googleother' => 'GoogleOther',
        'google-extended' => 'Google-Extended',
        'applebot-extended' => 'Applebot-Extended',
        'applebot' => 'Applebot',
        'bingbot' => 'Bingbot',
        'bytespider' => 'Bytespider',
        'ccbot' => 'CCBot',
        'amazonbot' => 'Amazonbot',
        'meta-externalagent' => 'Meta-ExternalAgent',
        'meta-externalfetcher' => 'Meta-ExternalFetcher',
        'facebookbot' => 'FacebookBot',
        'duckassistbot' => 'DuckAssistBot',
        'mistralai-user' => 'MistralAI-User',
        'cohere-ai' => 'Cohere',
        'youbot' => 'YouBot',
        'deepseekbot' => 'DeepSeekBot',
        'ai2bot' => 'AI2Bot',
        'diffbot' => 'Diffbot',
        'timpibot' => 'Timpibot',
    ];

    /** Kullanıcı ajanından yapay zekâ tarayıcısının adı (yoksa null) */
    public static function aiBot(?string $agent): ?string
    {
        $agent = strtolower((string) $agent);
        if ($agent === '') {
            return null;
        }
        foreach (self::AI_BOTS as $needle => $name) {
            if (str_contains($agent, $needle)) {
                return $name;
            }
        }

        return null;
    }

    /**
     * Yapay zekâ asistanlarından gelen ziyaretler: yönlendiren adres (ya da utm_source) → tek, sabit kaynak adı.
     * Aynı asistanın farklı adresleri (chat.openai.com, Android uygulaması "com.openai.chatgpt") tek kaynakta toplanır;
     * panel bu adları "ChatGPT", "Perplexity"… diye gösterir (panel: App\Support\AiAssistants).
     */
    public const AI_REFERRERS = [
        'chatgpt.com' => 'chatgpt.com',
        'chat.openai.com' => 'chatgpt.com',
        'com.openai.chatgpt' => 'chatgpt.com',
        'chatgpt' => 'chatgpt.com',
        'perplexity.ai' => 'perplexity.ai',
        'perplexity' => 'perplexity.ai',
        'ai.perplexity.sonar' => 'perplexity.ai',
        'gemini.google.com' => 'gemini.google.com',
        'bard.google.com' => 'gemini.google.com',
        'gemini' => 'gemini.google.com',
        'com.google.android.apps.bard' => 'gemini.google.com',
        'copilot.microsoft.com' => 'copilot.microsoft.com',
        'copilot.cloud.microsoft' => 'copilot.microsoft.com',
        'm365copilot.com' => 'copilot.microsoft.com',
        'copilot.com' => 'copilot.microsoft.com',
        'copilot' => 'copilot.microsoft.com',
        'com.microsoft.copilot' => 'copilot.microsoft.com',
        'claude.ai' => 'claude.ai',
        'claude' => 'claude.ai',
        'com.anthropic.claude' => 'claude.ai',
        'chat.deepseek.com' => 'deepseek.com',
        'deepseek.com' => 'deepseek.com',
        'chat.mistral.ai' => 'mistral.ai',
        'grok.com' => 'grok.com',
        'meta.ai' => 'meta.ai',
        'you.com' => 'you.com',
        'phind.com' => 'phind.com',
        'kagi.com' => 'kagi.com',
    ];

    /** Yapay zekâ asistanıysa sabit kaynak adı (ör. "chat.openai.com" → "chatgpt.com"), değilse olduğu gibi */
    public static function normalizeSource(?string $source): ?string
    {
        if ($source === null || $source === '') {
            return $source;
        }
        $key = preg_replace('/^www\./', '', strtolower(trim($source)));

        return self::AI_REFERRERS[$key] ?? (str_ends_with($key, '.perplexity.ai') ? 'perplexity.ai' : $source);
    }

    public const VISITOR_COOKIE = 'ts_vid';

    public const SESSION_COOKIE = 'ts_sid';

    private const BOTS = '/bot\b|bot\/|crawl|spider|slurp|preview|facebookexternalhit|facebookcatalog|meta-externalagent|embedly|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|curl|wget|python|httpclient|okhttp|go-http|java\/|axios|node-fetch|scrapy|semrush|ahrefs|mj12|dotbot|petalbot|bytespider|gptbot|chatgpt|oai-searchbot|claudebot|claude-web|anthropic|perplexity|mistralai|cohere-ai|diffbot|meta-externalfetcher|ccbot|amazonbot|applebot|bingpreview|yandex(bot|images)|baiduspider|duckduckbot|sogou|exabot|seznambot|whatsapp|telegrambot|discordbot|slackbot|twitterbot|linkedinbot|pinterest|skypeuripreview|vkshare|qwantify|archive\.org|ia_archiver|feedfetcher|google-inspectiontool|googleother|adsbot|mediapartners|storebot|dataforseo|serpstat|barkrowler|blexbot|megaindex|zoominfo|censys|zgrab|masscan|nmap|nuclei/i';

    /**
     * Sahte yönlendirme (referrer spam) yapan siteler: bunlardan gelen ziyaretler hiç sayılmaz.
     * Alt alan adları da engellenir (ör. "x.aocr.org").
     */
    public const SPAM_REFERRERS = ['aocr.org'];

    public static function isSpamReferrer(?string $host): bool
    {
        $host = preg_replace('/^www\./', '', strtolower((string) $host));

        foreach (self::SPAM_REFERRERS as $spam) {
            if ($host === $spam || str_ends_with($host, '.' . $spam)) {
                return true;
            }
        }

        return false;
    }

    /** Ekip: panele giriş yapılan tarayıcı (ts_staff çerezi) ya da panelde "sayılmayan IP'ler" listesindekiler (site sahibi, ekip) analitiğe yazılmaz (Setting analytics_ignore_ips) */
    public static function isIgnoredIp(Request $request): bool
    {
        if ($request->cookie('ts_staff') === '1') {
            return true; // panele giriş yapmış ekip tarayıcısı (panel yazar)
        }
        // panele girenlerin IP'leri (otomatik) + panelde elle yazılan istenmeyen IP'ler (Yönetim › Analitik ayarları)
        $settings = \App\Models\Setting::many(['analytics_ignore_ips', 'analytics_block_ips']);
        $list = trim(($settings['analytics_ignore_ips'] ?? '') . ',' . ($settings['analytics_block_ips'] ?? ''), ',');

        return $list !== '' && in_array($request->ip(), array_map('trim', explode(',', $list)), true);
    }

    /**
     * Meta (Facebook / Instagram) ağı: paylaşılan bağlantıyı kontrol eden robotlar sıradan Chrome kimliğiyle gelir
     * (ör. 2a03:2880:… "m.facebook.com"dan, ziyaretçi sayısını şişirip tıklama oranını düşürüyordu). Gerçek kişiler bu ağdan gezmez.
     */
    private const META_NETWORKS = ['2a03:2880::/32', '31.13.24.0/21', '31.13.64.0/18', '66.220.144.0/20', '69.63.176.0/20', '69.171.224.0/19', '173.252.64.0/18', '57.141.0.0/16'];

    public static function isMetaNetwork(?string $ip): bool
    {
        return $ip !== null && $ip !== '' && \Symfony\Component\HttpFoundation\IpUtils::checkIp($ip, self::META_NETWORKS);
    }

    public static function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return self::isIgnoredIp($request)
            || $agent === ''
            || preg_match(self::BOTS, $agent) === 1
            || BotTraffic::classify($agent) !== null // panel › Robotlar'da görünen her robot burada da robot
            || self::isMetaNetwork(self::ip($request))
            || !$request->hasHeader('Accept-Language'); // gerçek tarayıcılar her zaman gönderir
    }

    /** Tarayıcının arka planda önceden yüklediği sayfalar sayılmaz */
    public static function isPrefetch(Request $request): bool
    {
        return str_contains(strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? $request->header('X-Moz'))), 'prefetch');
    }

    /** @return array{0: string, 1: string} [ziyaretçi, oturum] — yoksa yeni üretilir */
    public static function ids(Request $request): array
    {
        $visitor = $request->cookie(self::VISITOR_COOKIE);
        $session = $request->cookie(self::SESSION_COOKIE);

        return [
            is_string($visitor) && strlen($visitor) === 32 ? $visitor : Str::random(32),
            is_string($session) && strlen($session) === 32 ? $session : Str::random(32),
        ];
    }

    /** Ziyaretçi çerezlere izin verdi mi (partials/cookie-consent: "ts_consent" = all) */
    public static function consented(Request $request): bool
    {
        return $request->cookie('ts_consent') === 'all';
    }

    /**
     * Kimlikleri cevaba yazar; oturum her sayfada 30 dk uzar. İzin yoksa çerez yazılmaz, varsa silinir
     * (ziyaret yine sayılır: her sayfa yeni rastgele kimlik, panel ziyaretçiyi şifreli IP'nin parmak iziyle gruplar).
     */
    public static function remember(Response $response, string $visitor, string $session): void
    {
        if (!self::consented(request())) {
            foreach ([self::VISITOR_COOKIE, self::SESSION_COOKIE] as $name) {
                if (request()->hasCookie($name)) {
                    $response->headers->clearCookie($name, '/');
                }
            }

            return;
        }

        $secure = request()->isSecure();
        $response->headers->setCookie(Cookie::create(self::VISITOR_COOKIE, $visitor, now()->addYear(), '/', null, $secure, true, false, Cookie::SAMESITE_LAX));
        $response->headers->setCookie(Cookie::create(self::SESSION_COOKIE, $session, now()->addMinutes(30), '/', null, $secure, true, false, Cookie::SAMESITE_LAX));
    }

    /** Ziyaretçinin gerçek IP'si (Cloudflare arkasındaysa onun ilettiği; başlık yalnızca Cloudflare / yerel ağdan gelirse geçerli) */
    public static function ip(Request $request): ?string
    {
        $cf = (string) $request->header('CF-Connecting-IP');
        if ($request->hasHeader('CF-Ray') && filter_var($cf, FILTER_VALIDATE_IP) && TrustedProxies::isProxy($request->server('REMOTE_ADDR'))) {
            return $cf;
        }

        return $request->ip();
    }

    /**
     * Bildirim bizim sayfamızdan mı geldi: başka bir siteden (ya da tarayıcı dışı bir araçtan "cross-site" diye) gelen
     * sahte görüntüleme / tıklama sayılmaz. Tarayıcı Origin göndermezse (eski tarayıcı) kabul edilir.
     */
    public static function sameOrigin(Request $request): bool
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return false;
        }
        $origin = (string) $request->headers->get('Origin');
        if ($origin === '' || $origin === 'null') {
            return $origin === '';
        }
        $host = (string) parse_url($origin, PHP_URL_HOST);
        $own = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        return $host === $request->getHost() || ($own !== '' && in_array($host, [$own, 'www.' . $own], true));
    }

    /** Ortak alanlar: IP (şifreli + parmak izi, App\Support\Privacy; açık IP hiç yazılmaz), ülke ve şehir (IP'den; Cloudflare ülkesi varsa o), cihaz, tarayıcı, işletim sistemi, dil */
    public static function context(Request $request, ?string $locale = null): array
    {
        $ip = self::ip($request);
        $geo = GeoIp::lookup($ip);
        $cfCountry = strtoupper((string) $request->header('CF-IPCountry'));
        $agent = (string) $request->userAgent();

        return [
            'ip' => $ip ? \Illuminate\Support\Facades\Crypt::encryptString($ip) : null,
            'ip_hash' => Privacy::hash($ip),
            'country' => preg_match('/^[A-Z]{2}$/', $cfCountry) && !in_array($cfCountry, ['XX', 'T1'], true) ? $cfCountry : $geo['country'],
            'city' => $geo['city'],
            'device' => self::device($agent),
            'browser' => self::browser($agent),
            'os' => self::os($agent),
            'locale' => Str::limit($locale ?? app()->getLocale(), 5, ''),
        ];
    }

    public static function browser(string $agent): ?string
    {
        return match (true) {
            (bool) preg_match('/edg(e|a|ios)?\//i', $agent) => 'Edge',
            (bool) preg_match('/opr\/|opera/i', $agent) => 'Opera',
            (bool) preg_match('/samsungbrowser/i', $agent) => 'Samsung Internet',
            (bool) preg_match('/yabrowser/i', $agent) => 'Yandex',
            (bool) preg_match('/firefox|fxios/i', $agent) => 'Firefox',
            (bool) preg_match('/chrome|crios/i', $agent) => 'Chrome',
            (bool) preg_match('/safari/i', $agent) => 'Safari',
            default => null,
        };
    }

    public static function os(string $agent): ?string
    {
        return match (true) {
            (bool) preg_match('/iphone|ipad|ipod/i', $agent) => 'iOS',
            (bool) preg_match('/android/i', $agent) => 'Android',
            (bool) preg_match('/windows/i', $agent) => 'Windows',
            (bool) preg_match('/mac os x|macintosh/i', $agent) => 'macOS',
            (bool) preg_match('/cros/i', $agent) => 'ChromeOS',
            (bool) preg_match('/linux/i', $agent) => 'Linux',
            default => null,
        };
    }

    public static function device(string $agent): string
    {
        return match (true) {
            (bool) preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $agent) => 'tablet',
            (bool) preg_match('/mobi|iphone|ipod|android|blackberry|opera mini|iemobile/i', $agent) => 'mobile',
            default => 'desktop',
        };
    }

    /** Adresten sayfa türü: "/tr/activities/x" → activity (dil öneki atlanır) */
    public static function pageTypeFromPath(string $path): string
    {
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        if ($segments && array_key_exists($segments[0], config('laravellocalization.supportedLocales', []))) {
            array_shift($segments);
        }

        return match ($segments[0] ?? '') {
            '' => 'home',
            'cities' => 'city',
            'activities' => 'activity',
            'hotels' => 'hotel',
            'blog' => 'blog',
            default => 'other',
        };
    }

    /** Sayfa türü (panelde "En çok görüntülenen sayfalar") */
    public static function pageType(?string $route): string
    {
        return match (true) {
            $route === 'home' => 'home',
            str_starts_with((string) $route, 'cities.') => 'city',
            str_starts_with((string) $route, 'activities.') => 'activity',
            str_starts_with((string) $route, 'hotels.') => 'hotel',
            str_starts_with((string) $route, 'blog.') => 'blog',
            default => 'other',
        };
    }
}
