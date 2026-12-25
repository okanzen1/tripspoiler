<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Sayfa banner resmi (panelde Sayfalar › Aktiviteler / Şehirler › Banner resimleri).
 * Sıra: şehrin resmi → sayfanın genel resmi → anasayfa hero'su → varsayılan. Telefon resmi yoksa masaüstü kullanılır.
 */
class PageBanner extends Model
{
    /**
     * focus: şehrin kendi kadrajı (panelde şehir "Düzenle" paneli; şehrin resmi olmasa da genel resmi o şehirde böyle kırpar).
     * null ise sayfa kadrajı kullanılır (PageHero::visual).
     *
     * @return array{desktop: string, mobile: string|null, focus: int|null}
     */
    /**
     * Paylaşım resmi (og:image) için şehirlerin KENDİ banner'ı (panel: Sayfalar › Şehirler › şehir resmi): verilen
     * sıradaki ilk resimli şehir. Genel resme / ana sayfa resmine düşülmez (null: sayfa kendi zincirini kullanır).
     * Mesafe, tatil, saat sayfaları paylaşılınca hepsi ana sayfa resmiyle görünüyordu (tarama raporu 2026-12-25).
     */
    public static function cityImage(iterable $cityIds, string $size = 'md'): ?string
    {
        $ids = collect($cityIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->isEmpty()) {
            return null;
        }
        $images = rescue(fn () => static::where('page_key', 'cities')->whereIn('city_id', $ids)->whereNotNull('image')->where('image', '!=', '')->pluck('image', 'city_id'), collect(), false);
        $first = $ids->first(fn ($id) => $images->has($id));

        return $first ? ActivityImage::mediaUrl($images[$first], $size) : null;
    }

    /** @param  string|null  $fallback  bu sayfaya hiç resim yüklenmemişse resmi kullanılacak sayfa (Oteller → Aktiviteler) */
    public static function urls(string $page, ?int $cityId, ?string $fallback = null): array
    {
        $banners = static::where('page_key', $page)
            ->where(fn ($q) => $q->whereNull('city_id')->when($cityId, fn ($q) => $q->orWhere('city_id', $cityId)))
            ->get();
        $own = $cityId ? $banners->firstWhere('city_id', $cityId) : null;
        $general = $banners->firstWhere('city_id', null);

        $desktop = $own?->image ?: $general?->image;
        // Telefon: şehrin telefon resmi; şehrin kendi masaüstü resmi varsa onu, yoksa genel telefon resmi
        $mobile = $own?->image_mobile ?: ($own?->image ? null : $general?->image_mobile);

        $focus = $own?->focus !== null ? max(0, min(100, (int) $own->focus)) : null;
        if (!$desktop && $fallback !== null) {
            $other = static::urls($fallback, $cityId);

            return ['desktop' => $other['desktop'], 'mobile' => $mobile ? ActivityImage::mediaUrl($mobile) : $other['mobile'], 'focus' => $focus ?? $other['focus']];
        }

        $desktopUrl = $desktop
            ? ActivityImage::mediaUrl($desktop, 'md')
            : (($home = Setting::many(['hero_image'])['hero_image']) ? ActivityImage::mediaUrl($home, 'md') : asset('images/hero-banner.webp'));

        return [
            'desktop' => $desktopUrl,
            'mobile' => $mobile ? ActivityImage::mediaUrl($mobile) : null,
            'focus' => $focus,
        ];
    }
}
