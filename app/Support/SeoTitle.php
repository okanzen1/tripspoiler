<?php

namespace App\Support;

/**
 * Sayfa başlığı ~60 karakteri geçmesin: Google / Bing sonrasını keser (tarama raporu 2026-12-25: İngilizce yer
 * sayfalarının üçte biri, Türkçe şehir / tatil sayfaları 60'ı geçiyordu).
 *
 * - Şablondan üretilen başlıklarda (yer, şehir, mesafe, tatil, saat, hava) önce uzun kalıp, sığmazsa kısa kalıp
 *   (dil dosyasındaki *_short), o da sığmazsa yalnızca ad: pick().
 * - Panelden yazılmayan başlıklar (aktivite adı, yazı başlığı) uzunsa sondaki alt başlık atılır (": …", " – …", ", …"),
 *   yine sığmazsa kelime sınırında kısaltılır; asla kelimenin ortasından kesilmez: shorten().
 * - Panelde yazılan meta_title'lara dokunulmaz (yalnızca layout'taki marka eki kuralı geçerli: finalize()).
 * - " | TripSpoiler" eki sığmıyorsa atılır (layout da aynısını yapar); ölçü ekin atılmış hâlidir.
 * - Ham metinle çalışır (Blade @section('title', …) sonra kaçırır); layout'taki finalize() kaçırılmış metni de ölçer.
 */
class SeoTitle
{
    public const MAX = 60;

    public const SUFFIX = ' | TripSpoiler';

    /** Görünen uzunluk (HTML varlıkları çözülmüş) */
    public static function length(string $title): int
    {
        return mb_strlen(html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Layout'ta son adım: uzun başlıkta marka eki atılır */
    public static function finalize(string $title): string
    {
        if (self::length($title) > self::MAX && str_ends_with($title, self::SUFFIX)) {
            return substr($title, 0, -strlen(self::SUFFIX));
        }

        return $title;
    }

    /** Marka eki atıldıktan sonra sığıyor mu */
    public static function fits(string $title): bool
    {
        return self::length(self::finalize($title)) <= self::MAX;
    }

    /**
     * Sığan ilk aday; hiçbiri sığmazsa sonuncusu kelime sınırında kısaltılır.
     */
    public static function pick(string ...$candidates): string
    {
        $candidates = array_values(array_filter(array_map('trim', $candidates), fn ($c) => $c !== ''));
        foreach ($candidates as $candidate) {
            if (self::fits($candidate)) {
                return $candidate;
            }
        }

        return self::shorten(self::finalize((string) end($candidates)));
    }

    /**
     * Uzun serbest başlık (aktivite adı, yazı başlığı): önce sondaki alt başlıklar atılır (kalan en az $min karakterse),
     * sonra ($words) kelime sınırında kısaltılır; sonda bağlaç / noktalama kalmaz. $words = false: alt başlık atılarak
     * sığmıyorsa başlık olduğu gibi kalır (yazı başlığı, aktivite adı yarım cümleyle bitmesin). " | TripSpoiler" eki varsa ve sığıyorsa korunur.
     */
    public static function shorten(string $title, int $max = self::MAX, int $min = 25, bool $words = true): string
    {
        $title = trim($title);
        if (self::fits($title) || self::length($title) <= $max) {
            return $title;
        }
        $suffix = str_ends_with($title, self::SUFFIX) ? self::SUFFIX : '';
        $base = $suffix ? substr($title, 0, -strlen($suffix)) : $title;
        $limit = fn (string $text) => self::length($text . $suffix) <= $max ? $suffix : '';

        // 1) alt başlıkları sondan at: "Ana başlık: alt başlık", "… – …", "… | …", "…, …", "… (…)"
        $text = $base;
        while (self::length($text) > $max) {
            if (!preg_match('/^(.+)(?:\s*[:|–—]\s+|\s+-\s+|,\s+|\s+\()/u', $text, $m)) {
                break;
            }
            $head = rtrim($m[1], " \t,:;–—-(");
            if (self::length($head) < $min) {
                break;
            }
            $text = $head;
        }
        if (self::length($text) <= $max) {
            return $text . $limit($text);
        }
        if (!$words) {
            return $title; // insan yazdığı başlık yarım cümleyle bitmesin: Google kendisi "…" ile keser
        }

        // 2) kelime sınırında kısalt; sonda bağlaç / edat / noktalama bırakma
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $parts = preg_split('/\s+/u', $decoded);
        $out = '';
        foreach ($parts as $word) {
            $next = $out === '' ? $word : $out . ' ' . $word;
            if (mb_strlen($next) > $max) {
                break;
            }
            $out = $next;
        }
        if ($out === '') {
            return $text; // tek uzun kelime: kesilmez
        }
        $weak = '/(?:\s+(?:and|or|with|from|to|of|in|the|a|an|for|at|on|by|&|\+|ve|ile|veya|und|mit|von|et|avec|de|du|des|la|le|y|con|e|com|da|do|di|del|и|с|в))+$/iu';
        $out = preg_replace($weak, '', $out);
        $out = rtrim($out, " \t,:;–—-(&+");

        return $out;
    }
}
