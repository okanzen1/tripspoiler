<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ziyaretçi yorumu. activity_id ve shop_product_id boşsa sitenin geneli hakkında. E-posta şifreli tutulur.
 */
class Review extends Model
{
    protected $fillable = [
        'activity_id',
        'shop_product_id',
        'name',
        'email',
        'rating',
        'comment',
        'approved',
    ];

    protected $casts = [
        'name' => 'encrypted', // ad ve e-posta şifreli (App\Support\Privacy)
        'email' => 'encrypted',
        'rating' => 'integer',
        'approved' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $review) {
            $review->email_hash = \App\Support\Privacy::hash($review->email);
        });
    }

    /**
     * Sitede gösterilen ad: ad tam, soyadın yalnızca baş harfi ("Lukas Schneider" → "Lukas S.", "Ahmet" → "Ahmet").
     * Tam ad yalnızca panelde görünür.
     */
    public function getDisplayNameAttribute(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$parts) {
            return '';
        }
        $first = mb_strtoupper(mb_substr($parts[0], 0, 1)) . mb_substr($parts[0], 1);

        return count($parts) > 1 ? $first . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : $first;
    }

    public function activity()
    {
        return $this->belongsTo(Activity::class);
    }

    /** Sitenin geneli hakkında: bir aktiviteye ya da mağaza ürününe ait değil */
    public function scopeGeneral(Builder $query): void
    {
        $query->whereNull('activity_id')->when(\App\Support\Shop::installed(), fn ($q) => $q->whereNull('shop_product_id'));
    }

    public function scopeApproved(Builder $query): void
    {
        $query->where('approved', true);
    }
}
