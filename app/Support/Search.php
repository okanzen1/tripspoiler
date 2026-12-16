<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Arama metni kuralı (sayfadaki JS ile aynı): küçük harf, "ı" → "i", aksanlar atılır (Kapadokya = kapadokya,
 * Bükreş = bukres). Latin dışı yazılar (Arapça, Rusça, Japonca…) korunur; Latin harflere çevrilmiş hali de eklenir.
 */
class Search
{
    /** $withAscii: arama metnine Latin karşılığını da ekle (aranan kelimede kullanılmaz) */
    public static function norm(?string $text, bool $withAscii = false): string
    {
        $text = mb_strtolower(str_replace(['ı', 'I'], ['i', 'i'], (string) $text));
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text;
        }
        $text = preg_replace('/[\x{0300}-\x{036f}]/u', '', $text);
        $ascii = $withAscii ? Str::lower(Str::ascii($text)) : $text;

        return trim(preg_replace('/\s+/u', ' ', $text . ($withAscii && $ascii !== $text ? ' ' . $ascii : '')));
    }
}
