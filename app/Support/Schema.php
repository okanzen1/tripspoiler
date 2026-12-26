<?php

namespace App\Support;

/**
 * schema.org yapısal verisinin ortak parçaları. Organization ve WebSite layout'ta bir kez tanımlanır
 * (layouts/app), diğer sayfalar onlara bu @id'lerle bağlanır; böylece Google tek bir varlık görür.
 */
class Schema
{
    public static function home(): string
    {
        return rtrim((string) config('app.url'), '/') . '/';
    }

    public static function organizationId(): string
    {
        return self::home() . '#organization';
    }

    public static function websiteId(): string
    {
        return self::home() . '#website';
    }

    public static function logoUrl(): string
    {
        return asset('android-chrome-512x512.png');
    }

    /** Organization'a bağlantı (author / publisher / provider için) */
    public static function organizationRef(): array
    {
        return ['@id' => self::organizationId()];
    }

    /** Markanın diğer yazılışları (Google site adı ve Knowledge Graph eşleştirmesi için) */
    public const ALTERNATE_NAMES = ['Trip Spoiler', 'TripSpoiler.com'];

    public const EMAIL = 'info@tripspoiler.com';

    /**
     * Editör ekibi bölümü (Hakkımızda › #editorial-team). Adres her dilde aynı (İngilizce sayfa): @id sabit kalsın,
     * Google tek bir varlık görsün. Sayfadaki görünür bağlantılar ziyaretçinin kendi dilindeki sayfaya gider.
     */
    public static function editorialTeamUrl(): string
    {
        return \Mcamara\LaravelLocalization\Facades\LaravelLocalization::getLocalizedURL('en', '/about', [], true) . '#editorial-team';
    }

    /**
     * Blog yazılarının yazarı: TripSpoiler Editör Ekibi (uydurma kişi yok), şirketin bir parçası.
     * Hakkımızda ve blog yazısı aynı düğümü basar (çelişen tanım olmasın).
     *
     * @param  array<string, mixed>  $extra
     */
    public static function editorialTeam(array $extra = []): array
    {
        return [
            '@type' => 'Organization',
            '@id' => self::editorialTeamUrl(),
            'name' => __('blog.editorial_team'),
            'url' => self::editorialTeamUrl(),
            'parentOrganization' => self::organizationRef(),
            ...$extra,
        ];
    }

    /**
     * Sitenin tek Organization düğümü (layouts/app her sayfada bir kez basar; diğer sayfalar @id ile bağlanır).
     * Google Organization yapısal verisi: name, alternateName, url, logo (≥112px, kendi alan adımız), description,
     * iletişim, sameAs. Adres yok (fiziksel ofis yok); kuruluş tarihi kesin bilinmediği için yazılmaz.
     */
    public static function organization(): array
    {
        $languages = array_values(array_map(
            fn ($p) => $p['name'],
            \Mcamara\LaravelLocalization\Facades\LaravelLocalization::getSupportedLocales()
        ));

        return [
            '@type' => 'Organization',
            '@id' => self::organizationId(),
            'name' => 'TripSpoiler',
            'alternateName' => self::ALTERNATE_NAMES,
            'url' => self::home(),
            'logo' => [
                '@type' => 'ImageObject',
                '@id' => self::home() . '#logo',
                'url' => self::logoUrl(),
                'contentUrl' => self::logoUrl(),
                'width' => 512,
                'height' => 512,
                'caption' => 'TripSpoiler',
            ],
            'image' => ['@id' => self::home() . '#logo'],
            'description' => 'TripSpoiler is an independent travel guide website with city guides, attraction guides, hotel pages by city with advice on where to stay, and honest comparisons of tours, tickets and city passes from trusted booking partners, published in ' . count($languages) . ' languages.',
            'email' => self::EMAIL,
            'contactPoint' => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer support',
                'email' => self::EMAIL,
                'url' => route('contact'),
                'availableLanguage' => $languages,
            ],
            // Resmî sosyal hesaplar: footer'daki listenin aynısı (App\Support\Socials)
            'sameAs' => array_values(array_column(Socials::all(), 1)),
            // Nasıl araştırıyoruz / düzeltmeler: Hakkımızda › Editör ekibi bölümü
            'publishingPrinciples' => self::editorialTeamUrl(),
            'correctionsPolicy' => self::editorialTeamUrl(),
            'knowsAbout' => [
                'Travel', 'City travel guides', 'Tourist attractions', 'Museums', 'Sightseeing tours',
                'Attraction tickets', 'City passes', 'Day trips', 'Travel planning', 'Public holidays',
                'Hotels by city', 'Where to stay',
            ],
        ];
    }

    /** WebSite düğümü: name + alternateName Google sonuçlarındaki site adını belirler */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => self::websiteId(),
            'url' => self::home(),
            'name' => 'TripSpoiler',
            'alternateName' => self::ALTERNATE_NAMES,
            'publisher' => self::organizationRef(),
            'inLanguage' => array_keys(\Mcamara\LaravelLocalization\Facades\LaravelLocalization::getSupportedLocales()),
        ];
    }

    /** Sayfanın kanonik adresi: dil ön ekli, izleme parametreleri (utm_*, gclid…) olmadan */
    public static function canonical(?string $locale = null): string
    {
        $url = \App\Support\LocalUrl::to($locale ?? app()->getLocale());

        return self::stripTracking((string) $url);
    }

    public static function stripTracking(string $url): string
    {
        $parts = parse_url($url);
        if (empty($parts['query'])) {
            return $url;
        }

        parse_str($parts['query'], $query);
        $query = array_filter(
            $query,
            fn ($key) => !preg_match('/^(utm_\w+|gclid|fbclid|msclkid|yclid|ttclid|mc_\w+|ref|rating)$/i', (string) $key),
            ARRAY_FILTER_USE_KEY
        );
        // ?page=1 ile sayfanın kendisi aynı
        if (($query['page'] ?? null) === '1') {
            unset($query['page']);
        }

        $base = strtok($url, '?');

        return $query ? $base . '?' . http_build_query($query) : $base;
    }

    /**
     * Sayfanın kendisi (WebPage ve alt türleri: AboutPage, ContactPage, CollectionPage…), siteye ve şirkete bağlı.
     *
     * @param  array<string, mixed>  $extra  ek alanlar (about, mainEntity, primaryImageOfPage…)
     */
    public static function webPage(string $type, string $name, ?string $description = null, array $extra = []): array
    {
        $url = self::canonical();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => $type,
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $name,
            'description' => $description ? \Illuminate\Support\Str::limit(trim(strip_tags($description)), 300) : null,
            'inLanguage' => app()->getLocale(),
            'isPartOf' => ['@id' => self::websiteId()],
            'publisher' => self::organizationRef(),
            ...$extra,
        ], fn ($value) => $value !== null && $value !== []);
    }

    /**
     * Sıralı liste (ItemList): [ [ad, adres, ek alanlar?], … ]
     *
     * @param  iterable<array{0: string, 1: string, 2?: array}>  $items
     */
    public static function itemList(iterable $items): array
    {
        $list = [];
        foreach ($items as $i => [$name, $url]) {
            $list[] = ['@type' => 'ListItem', 'position' => count($list) + 1, 'name' => $name, 'url' => $url];
        }

        return ['@type' => 'ItemList', 'numberOfItems' => count($list), 'itemListElement' => $list];
    }
}
