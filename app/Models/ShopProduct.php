<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * Mağaza ürünü (/shop/{slug}). Satış yapmayız: fiyat ve sepet yok, ziyaretçi talep gönderir; talep satıcıya
 * TripSpoiler üzerinden iletilir. Şehre bağlı değildir. Panel: Mağaza › Ürünler.
 */
class ShopProduct extends Model
{
    use HasTranslations, \App\Models\Concerns\HasLocalizedSlugs;

    /** Talep formunda sorulabilecek alanlar (panelle aynı: ShopProduct::REQUEST_FIELDS) */
    public const REQUEST_FIELDS = ['quantity', 'size', 'color', 'measurements'];

    public $translatable = ['name', 'description', 'highlights', 'features', 'sizing', 'shipping', 'meta_title', 'meta_description'];

    protected $casts = [
        'request_fields' => 'array',
        'is_featured' => 'boolean',
        'active' => 'boolean',
    ];

    /** Sitede görünenler: yayında, resmi var, satıcısı aktif (panelle aynı kural) */
    public function scopeVisible(Builder $query): void
    {
        $query->where($query->qualifyColumn('active'), true)->whereHas('images')->whereHas('seller', fn ($q) => $q->where('active', true));
    }

    public function seller()
    {
        return $this->belongsTo(ShopSeller::class, 'shop_seller_id');
    }

    public function category()
    {
        return $this->belongsTo(ShopCategory::class, 'shop_category_id');
    }

    public function images()
    {
        return $this->hasMany(ShopProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function cover()
    {
        return $this->hasOne(ShopProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function faqs()
    {
        return $this->hasMany(Faq::class)->where('active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class)->where('approved', true)->latest();
    }

    /** Çok satırlı bilgi alanı → maddeler */
    public function lines(string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->getTranslation($field, app()->getLocale()))), 'strlen'));
    }

    /** @return list<string> */
    public function requestFields(): array
    {
        return array_values(array_intersect(self::REQUEST_FIELDS, (array) $this->request_fields));
    }
}
