<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Kendini Googlebot / Bingbot diye tanıtan istek gerçekten Google / Microsoft'tan mı (Google'ın ve Bing'in önerdiği yol):
 *  1. IP'nin adı (ters DNS) googlebot.com / google.com / googleusercontent.com (Bing: search.msn.com) ile bitmeli,
 *  2. o ad tekrar aynı IP'ye çıkmalı (ileri DNS).
 * İstek sırasında değil, yalnızca bots:aggregate komutunda yapılır. Sonuç önbellekte tutulur (anahtar IP'nin özeti; IP yazılmaz):
 * doğrulanan / sahte 7 gün, DNS cevap vermezse 1 gün "bilinmiyor". Bir çalışmada en fazla MAX_LOOKUPS yeni sorgu (yavaş DNS
 * komutu uzatmasın); kalanlar "bilinmiyor" sayılır, sonraki çalışmalarda önbellek dolar.
 */
class BotVerifier
{
    public const DOMAINS = [
        'google' => ['googlebot.com', 'google.com', 'googleusercontent.com'],
        'bing' => ['search.msn.com'],
    ];

    public const MAX_LOOKUPS = 40;

    private int $lookups = 0;

    /** 'verified' | 'fake' | null (bakılamadı) */
    public function check(string $owner, ?string $ip): ?string
    {
        $domains = self::DOMAINS[$owner] ?? null;
        if ($domains === null || $ip === null || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return null;
        }
        $key = 'bot-dns:' . $owner . ':' . sha1($ip);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            return $cached === 'unknown' ? null : $cached;
        }
        if ($this->lookups >= self::MAX_LOOKUPS) {
            return null;
        }
        $this->lookups++;

        $result = $this->resolve($domains, $ip);
        Cache::put($key, $result ?? 'unknown', $result === null ? 86400 : 7 * 86400);

        return $result;
    }

    /** @param list<string> $domains */
    private function resolve(array $domains, string $ip): ?string
    {
        $host = $this->reverse($ip);
        if ($host === null) {
            return null;
        }
        $host = strtolower(rtrim($host, '.'));
        if ($host === '' || $host === $ip) {
            // Adı yok: gerçek Google / Bing IP'lerinin hepsinin adı var
            return 'fake';
        }
        $owned = false;
        foreach ($domains as $domain) {
            if (str_ends_with($host, '.' . $domain)) {
                $owned = true;
            }
        }
        if (!$owned) {
            return 'fake';
        }
        $ips = $this->forward($host);
        if ($ips === null) {
            return null;
        }

        return in_array(inet_pton($ip), array_map(fn ($a) => @inet_pton($a), $ips), true) ? 'verified' : 'fake';
    }

    /** Ters DNS: IP → ad; DNS hatası null, adı yoksa IP'nin kendisi (gethostbyaddr gibi). Testlerde değiştirilir. */
    protected function reverse(string $ip): ?string
    {
        $host = @gethostbyaddr($ip);

        return $host === false ? null : $host;
    }

    /** İleri DNS: ad → IP listesi (IPv4 + IPv6); DNS hatası null. Testlerde değiştirilir. */
    protected function forward(string $host): ?array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if ($records === false) {
            return null;
        }

        return array_values(array_filter(array_map(fn ($r) => $r['ip'] ?? $r['ipv6'] ?? null, $records)));
    }
}
