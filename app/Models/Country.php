<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    protected $fillable = [
        'code',
        'name',
        'slug',
        'currency',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Ülkenin sitenin dilindeki adı (Arapça sayfada "Spain" değil "إسبانيا"): PHP intl'in ülke adları.
     * İngilizcede veritabanındaki ad kalır. Veritabanına bir şey yazılmaz.
     */
    protected function name(): Attribute
    {
        return Attribute::get(function ($value) {
            $locale = app()->getLocale();
            $code = $this->attributes['code'] ?? null;
            if ($locale === 'en' || !$code || !class_exists(\Locale::class)) {
                return $value;
            }
            $local = \Locale::getDisplayRegion('-' . $code, $locale);

            return $local && $local !== $code ? $local : $value;
        });
    }

    public function cities()
    {
        return $this->hasMany(City::class);
    }
}
