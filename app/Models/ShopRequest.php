<?php

namespace App\Models;

use App\Support\Privacy;
use Illuminate\Database\Eloquent\Model;

/**
 * Mağaza talebi (ürün sayfasındaki form). Ad, e-posta, telefon ve cevaplar şifreli (site ve panel aynı APP_KEY);
 * email_hash ile şifre açılmadan eşleşir. Panel okur ve yönetir (tripspoiler-admin/app/Models/ShopRequest.php).
 * Misafirin e-postası ve telefonu satıcıya verilmez.
 */
class ShopRequest extends Model
{
    protected $fillable = ['reference', 'shop_product_id', 'shop_seller_id', 'product_name', 'name', 'email', 'phone', 'details', 'locale', 'status', 'consented_at'];

    protected $casts = [
        'name' => 'encrypted',
        'email' => 'encrypted',
        'phone' => 'encrypted',
        'details' => 'encrypted:array',
        'consented_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $request) {
            $request->email_hash = Privacy::hash($request->email);
            $request->reference ??= self::newReference();
        });
    }

    /** Tekil talep numarası: SR- + 5 rakam (panelde de aynı biçim) */
    public static function newReference(): string
    {
        do {
            $ref = 'SR-' . random_int(10000, 99999);
        } while (static::where('reference', $ref)->exists());

        return $ref;
    }

    /** "SR-48217", "sr48217", "48217" → "SR-48217" */
    public static function normalizeReference(string $value): string
    {
        return 'SR-' . preg_replace('/\D/', '', $value);
    }
}
