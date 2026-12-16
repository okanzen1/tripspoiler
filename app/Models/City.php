<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected $fillable = [
        'country_id',
        'geoname_id',
        'name',
        'slug',
        'population',
        'latitude',
        'longitude',
        'active',
    ];

    protected $casts = [
        'active' => 'boolean',
    ];

    /**
     * Şehrin sitenin dilindeki adı (Arapça sayfada "Sevilla" değil "إشبيلية"). Adlar App\Support\WorldCities'te;
     * listede olmayan şehir veritabanındaki (İngilizce) adıyla kalır. Veritabanına bir şey yazılmaz.
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn ($value) => \App\Support\WorldCities::localized($this->attributes['slug'] ?? null) ?? $value);
    }

    /**
     * Aramada kullanılan metin: şehrin ve ülkesinin sitenin TÜM dillerindeki adları (Türk "Kapadokya", Arap "كابادوكيا"
     * yazsa da İngilizce sayfada bulunsun). Küçük harf, aksansız (Search::norm, JS norm ile aynı kural).
     */
    public function searchText(): string
    {
        static $memo = [];
        $key = $this->id . ':' . app()->getLocale();
        if (isset($memo[$key])) {
            return $memo[$key];
        }

        $names = [$this->getRawOriginal('name'), $this->name];
        $all = \App\Support\WorldCities::NAMES[$this->slug] ?? \App\Support\WorldCities::SITE_NAMES[$this->slug] ?? [];
        array_push($names, ...array_values($all));

        if ($country = $this->country) {
            $names[] = $country->getRawOriginal('name');
            $names[] = $country->name;
            $code = $country->code;
            if ($code && class_exists(\Locale::class)) {
                foreach (array_keys(config('laravellocalization.supportedLocales', [])) as $locale) {
                    $local = \Locale::getDisplayRegion('-' . $code, $locale);
                    if ($local && $local !== $code) {
                        $names[] = $local;
                    }
                }
            }
        }

        return $memo[$key] = \App\Support\Search::norm(implode(' ', array_unique(array_filter($names))), true);
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function activities()
    {
        return $this->hasMany(Activity::class);
    }

    /** Bu şehirde yayınlanan yazılar (blog_city; genel yazılar hariç, onlar Blog::forCity ile eklenir) */
    public function blogs()
    {
        return $this->belongsToMany(Blog::class, 'blog_city');
    }

    /**
     * Sitede görünen şehirler: kendisi ve ülkesi aktif olanlar.
     */
    public function scopeVisible(Builder $query): void
    {
        $query->where('active', true)->whereHas('country', fn ($q) => $q->where('active', true));
    }
}
