<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

/** Mağaza kategorisi (panel: Mağaza › Kategoriler): Mağaza sayfasındaki düğmeler. */
class ShopCategory extends Model
{
    use HasTranslations;

    public $translatable = ['name'];

    protected $casts = ['active' => 'boolean'];

    public function products()
    {
        return $this->hasMany(ShopProduct::class);
    }
}
