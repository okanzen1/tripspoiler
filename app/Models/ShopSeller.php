<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/**
 * Mağaza satıcısı. Sitede yalnızca adı ("Sold by …") ve kısa tanıtımı görünür. Gerçek e-postası şifreli; sitede ve
 * misafire hiç gösterilmez, sadece talep aracı mail sistemiyle satıcıya iletilirken kullanılır.
 */
class ShopSeller extends Model
{
    use HasTranslations;

    public $translatable = ['about'];

    protected $hidden = ['contact_email'];

    protected $casts = [
        'contact_email' => 'encrypted',
        'active' => 'boolean',
    ];
}
