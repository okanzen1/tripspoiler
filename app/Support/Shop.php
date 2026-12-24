<?php

namespace App\Support;

use App\Models\ShopProduct;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Mağaza (Shop) sitede görünsün mü: yayında, resmi olan ve satıcısı aktif en az bir ürün varsa evet.
 * Hiç ürün yoksa menüde, alt kısımda, site haritasında hiçbir yerde görünmez; /shop adresi anasayfaya döner.
 * Panelde ürün değişince sayfa önbelleği tazelenir (panel: SiteCache), menü de kendiliğinden güncellenir.
 */
class Shop
{
    private static ?bool $available = null;

    public static function available(): bool
    {
        return self::$available ??= self::check();
    }

    /** Testler için: istek içindeki hazır cevabı sil */
    public static function forget(): void
    {
        self::$available = null;
    }

    /**
     * Mağaza tabloları kurulmuş mu (panelin migrate'i). Kurulmadan site açılırsa Mağaza yok sayılır ve
     * SSS / yorum sorguları yeni sütuna (shop_product_id) dokunmaz.
     */
    public static function installed(): bool
    {
        // sayfa başına birkaç kez soruluyor: tablolar bir kez kurulunca hep var (işlem içinde hatırlanır)
        static $has = false;
        if ($has || Cache::get('schema:shop_products')) {
            return $has = true;
        }
        try {
            $has = Schema::hasTable('shop_products') && Schema::hasColumn('faqs', 'shop_product_id') && Schema::hasColumn('reviews', 'shop_product_id');
        } catch (Throwable) {
            return false;
        }
        $has ? Cache::forever('schema:shop_products', true) : Cache::put('schema:shop_products', false, now()->addMinutes(5));

        return $has;
    }

    private static function check(): bool
    {
        try {
            return self::installed() && ShopProduct::visible()->exists();
        } catch (Throwable) {
            return false;
        }
    }
}
