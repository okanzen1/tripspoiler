<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Partner alan adları: partnerin sitesi (panelde yazılıysa), otel / araç adresi + partnerin aktivite ve "Aradığını bulamadın mı?" bağlantılarının
 * alan adları. Tıklama sayımı (TrackClickController) ve yazı içindeki partner bağlantıları (rel="sponsored", yeni sekme) bunu kullanır.
 * Partner sitesi boş olsa da yazı içindeki, kampanya sayfasındaki ya da linki sonradan değişmiş partner bağlantısı tanınır. 10 dk önbellek.
 */
class PartnerHosts
{
    /** @return array<string, string> alan adı (www'siz, küçük harf) => partner slug */
    public static function all(): array
    {
        return once(fn () => rescue(fn () => Cache::remember('track:partner-hosts', 600, fn () => self::build()), [], false));
    }

    /** Bu alan adı (ya da alt alan adı) bir partnerin mi: partner slug, değilse null */
    public static function partnerFor(?string $host): ?string
    {
        $host = self::clean('https://' . (string) $host);
        if ($host === '') {
            return null;
        }
        foreach (self::all() as $site => $slug) {
            if ($host === $site || str_ends_with($host, '.' . $site)) {
                return $slug;
            }
        }

        return null;
    }

    /**
     * Yazı / yer anlatımındaki partner bağlantıları: yeni sekmede açılır, rel="nofollow sponsored noopener" (Google kuralı,
     * reklam bağlantısı). Tıklama sayımı track.js'te bütün dış bağlantılar için zaten çalışır; bu yalnızca bağlantının kendisi.
     */
    public static function mark(string $html): string
    {
        if (stripos($html, '<a') === false || !self::all()) {
            return $html;
        }

        return preg_replace_callback('~<a\b([^>]*?)\bhref\s*=\s*(["\'])(https?://[^"\']+)\2([^>]*)>~i', function ($m) {
            if (!self::partnerFor(parse_url(html_entity_decode($m[3]), PHP_URL_HOST))) {
                return $m[0];
            }
            $strip = fn (string $attrs) => preg_replace('~\s+(rel|target)\s*=\s*(["\']).*?\2~i', '', $attrs);

            return '<a' . $strip($m[1]) . 'href=' . $m[2] . $m[3] . $m[2] . $strip($m[4]) . ' target="_blank" rel="nofollow sponsored noopener">';
        }, $html) ?? $html;
    }

    private static function clean(?string $url): string
    {
        return (string) preg_replace('/^www\./', '', strtolower((string) parse_url((string) $url, PHP_URL_HOST)));
    }

    /** @return array<string, string> */
    private static function build(): array
    {
        $rows = DB::table('partners')->get();
        $partners = $rows->whereNotNull('slug')->pluck('slug', 'id');
        $hosts = [];
        $add = function (?string $url, $partnerId) use (&$hosts, $partners) {
            $site = self::clean($url);
            if ($site !== '' && isset($partners[$partnerId]) && !isset($hosts[$site])) {
                $hosts[$site] = $partners[$partnerId];
            }
        };

        foreach (['website', 'hotel_url', 'car_url'] as $column) { // sütun yoksa (panelde migrate çalışmadıysa) atlanır
            foreach ($rows as $row) {
                $add($row->{$column} ?? null, $row->id);
            }
        }
        foreach (DB::table('activities')->whereNotNull('affiliate_url')->whereNotNull('partner_id')->distinct()->get(['partner_id', 'affiliate_url']) as $row) {
            $add($row->affiliate_url, $row->partner_id);
        }
        rescue(function () use ($add) {
            foreach (DB::table('partner_links')->whereNotNull('url')->get(['partner_id', 'url']) as $row) {
                $add($row->url, $row->partner_id);
            }
        }, null, false); // panelde migrate henüz çalışmadıysa (tablo yok)

        return $hosts;
    }
}
