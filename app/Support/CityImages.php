<?php

namespace App\Support;

use App\Models\ActivityImage;
use App\Models\PageBanner;

/**
 * Şehirlerin kendi resmi (panel: Sayfalar › Şehirler › Banner resimleri; yoksa Oteller, yoksa Aktiviteler banner'ı).
 * Arama sonuçlarındaki küçük resim ve ana sayfadaki "şehir şehir oteller" kartları buradan. Genel resme düşülmez.
 */
class CityImages
{
    private const PAGES = ['cities', 'hotels', 'activities'];

    /** @return array<int, string> şehir no → resim adresi */
    public static function all(string $size = 'sm'): array
    {
        $rows = rescue(fn () => PageBanner::whereIn('page_key', self::PAGES)->whereNotNull('city_id')
            ->whereNotNull('image')->where('image', '!=', '')->get(['page_key', 'city_id', 'image']), collect(), false);

        return $rows->sortByDesc(fn ($row) => array_search($row->page_key, self::PAGES, true)) // öndeki sayfa sonda yazılır, o kalır
            ->mapWithKeys(fn ($row) => [(int) $row->city_id => ActivityImage::mediaUrl($row->image, $size)])->all();
    }
}
