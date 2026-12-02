<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

class Activity extends Model
{
    use HasTranslations, \App\Models\Concerns\HasLocalizedSlugs;

    protected $fillable = [
        'city_id',
        'partner_id',
        'name',
        'slug',
        'type',
        'affiliate_url',
        'partner_product_id',
        'duration',
        'audio_guide',
        'description',
        'meta_title',
        'meta_description',
        'is_popular',
        'active',
        'sort_order',
    ];

    /**
     * Translatable alanlar (slug her dilde aynı)
     */
    public $translatable = [
        'name',
        'description',
        'meta_title',
        'meta_description',
        'highlights',
        'included',
        'excluded',
        'meeting_point',
        'important_info',
        'cancellation',
    ];

    /** Çok satırlı bilgi alanı (panelde her satır bir madde) → maddeler */
    public function lines(string $field): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->getTranslation($field, app()->getLocale()))), 'strlen'));
    }

    protected $casts = [
        'active' => 'boolean',
        'is_popular' => 'boolean',
        'audio_guide' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function images()
    {
        return $this->hasMany(ActivityImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function cover()
    {
        return $this->hasOne(ActivityImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Partner linki. Bu ürüne uyan yayında bir kampanya varsa (Campaign::forActivity) link kampanya koduyla gider
     * (megapass …?discountCode=TRIPPASS); kampanya bitince kendiliğinden eski koda döner.
     */
    protected function affiliateUrl(): Attribute
    {
        return Attribute::get(function ($value) {
            $campaign = $value ? Campaign::forActivity($this, $value) : null;

            return $campaign ? preg_replace('/([?&])discountCode=[^&#]*/', '${1}discountCode=' . rawurlencode($campaign->code), $value, 1) : $value;
        });
    }

    /** Bu ürüne uyan yayındaki kampanya (indirim etiketi için): yoksa null */
    public function campaign(): ?Campaign
    {
        $url = $this->getRawOriginal('affiliate_url') ?? $this->attributes['affiliate_url'] ?? null;

        return $url ? Campaign::forActivity($this, $url) : null;
    }

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function city()
    {
        return $this->belongsTo(City::class);
    }

    public function faqs()
    {
        return $this->hasMany(Faq::class)->where('active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class)->where('approved', true)->latest();
    }

    public function blogs()
    {
        return $this->belongsToMany(Blog::class)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    /** Yayında: aktif ve en az bir resmi var (resmi olmayan ürün panelde "yayında" olsa da sitede görünmez) */
    public function scopeActive(Builder $query): void
    {
        $query->where($query->qualifyColumn('active'), true)->whereHas('images');
    }

    /**
     * Sitede görünenler: kendisi, şehri ve ülkesi aktif olanlar.
     */
    public function scopeVisible(Builder $query): void
    {
        $query->active()->whereHas('city', fn ($q) => $q->visible());
    }

    public function attractions(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Attraction::class);
    }
}
