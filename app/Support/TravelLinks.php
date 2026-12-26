<?php

namespace App\Support;

use App\Models\ActivityImage;
use App\Models\Blog;
use App\Models\City;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;

/**
 * Seyahat ortaklıkları (şimdilik otel; araba, eSIM, transfer aynı yapıya eklenir): şehir şehir bağlantı tutulmaz, her
 * firmanın tek adres kalıbı vardır (panel: Yönetim › Partnerler, Otel / Araç kiralama etiketi), şehrin adı buraya yerleşir. Kapalıysa ya da açık
 * firma yoksa sitede hiçbir yerde görünmez.
 *
 * Ayar: travel_{tür}_active (1/0). Firmalar: aktif partnerler (types içinde tür, {tür}_url adresi, hotel_key şifreli; sıra panelle aynı).
 */
class TravelLinks
{
    public const HOTEL = 'hotel';

    /** Araba kiralama: panelde açılana kadar hiçbir yerde görünmez */
    public const CAR = 'car';

    public const TYPES = [self::HOTEL, self::CAR];

    /** Türün sitedeki şehir sayfası (route adı); sayfası olmayan tür burada yok */
    private const PAGES = [self::HOTEL => 'hotels.city'];

    public static function available(string $type): bool
    {
        return Setting::many(["travel_{$type}_active"])["travel_{$type}_active"] === '1' && self::firms($type) !== [];
    }

    /** @return list<array{code: string, name: string, url: string, key: ?string, activities: bool}> bu türü satan açık partnerler (activities: aktivite de satıyor) */
    public static function firms(string $type): array
    {
        $firms = [];
        foreach (self::partners()->filter(fn ($partner) => $partner->active ?? false) as $partner) {
            // panelde migrate henüz çalışmadıysa sütunlar yok: firma da yok
            $types = json_decode((string) ($partner->types ?? ''), true) ?: [];
            $url = (string) ($partner->{"{$type}_url"} ?? '');
            if (in_array($type, $types, true) && preg_match('~^https://~i', $url) === 1) {
                $firms[] = ['code' => $partner->slug, 'name' => $partner->name, 'url' => $url, 'key' => $partner->{"{$type}_key"} ?? null, 'activities' => in_array('activity', $types, true)];
            }
        }

        return $firms;
    }

    /** Partnerin linkine tıklanınca yazılacak tür: aktivite satıyorsa aktivite, tek tür satıyorsa o; belli değilse boş */
    public static function clickType(string $slug): ?string
    {
        $types = json_decode((string) (self::partners()->firstWhere('slug', $slug)->types ?? ''), true) ?: ['activity'];

        return in_array('activity', $types, true) ? 'activity' : (count($types) === 1 ? $types[0] : null);
    }

    /** Partnerler, istek başına tek sorgu */
    private static function partners(): \Illuminate\Support\Collection
    {
        return once(fn () => rescue(fn () => DB::table('partners')->orderBy('sort_order')->orderBy('name')->get(), collect(), false));
    }

    /** Şehrin bizim sayfamız (/hotels/city/{şehir}); tür kapalıysa, sayfası yoksa ya da şehir gizliyse null (bağlantı yazılmaz) */
    public static function page(string $type, ?City $city): ?string
    {
        if (!isset(self::PAGES[$type]) || !$city || !self::available($type)) {
            return null;
        }
        $id = $city->id;

        return once(fn () => City::visible()->whereKey($id)->exists()) ? route(self::PAGES[$type], ['city' => $city->slug]) : null;
    }

    /** Şehrin bağlantısı (firma verilmezse ilk firma): {city} {country} {campaign} {lang} kalıptaki yerine yazılır */
    public static function url(string $type, City $city, ?array $firm = null): string
    {
        return strtr((string) ($firm ?? self::firms($type)[0] ?? ['url' => ''])['url'], array_map(fn ($value) => rawurlencode((string) $value), [
            // firma şehri İngilizce adıyla arar: çevrilmiş ad değil, kayıttaki ad
            '{city}' => $city->getRawOriginal('name'),
            '{country}' => $city->country?->getRawOriginal('name'),
            '{campaign}' => self::campaign($city, $type),
            '{lang}' => app()->getLocale(),
        ]));
    }

    /** Stay22'nin otel siteleri (adresteki ad => sitede görünen ad): şehir sayfasında her birine ayrı kart */
    private const SITES = ['booking' => 'Booking.com', 'expedia' => 'Expedia', 'hotelscom' => 'Hotels.com', 'agoda' => 'Agoda', 'airbnb' => 'Airbnb', 'vrbo' => 'Vrbo'];

    /**
     * Şehrin bütün otellerini açan kartlar. Stay22 adresinde (…/allez/roam?…) otel sitesi seçilebildiği için site site
     * ayrı kart olur; başka firmada tek kart, kendi adıyla. Resim: her şehirde aynı genel resim, panelde
     * Oteller › Genel otel resimleri (hotel_choices, "kart-booking"…, şehri boş satır).
     *
     * @return list<array{name: string, url: string, image: ?string, logo: ?string}>
     */
    public static function hotelCards(City $city): array
    {
        $cards = [];
        $images = rescue(fn () => DB::table('hotel_choices')->whereNull('city_id')->whereNotNull('image')->where('hotel_id', 'like', 'kart-%')
            ->pluck('image', 'hotel_id'), collect(), false);
        foreach (self::firms(self::HOTEL) as $firm) {
            $url = self::url(self::HOTEL, $city, $firm);
            if (preg_match('~^(https://www\.stay22\.com/allez/)[a-z0-9]+(\?.*)$~i', $url, $parts) !== 1) {
                $cards[] = ['name' => $firm['name'], 'url' => $url, 'image' => null, 'logo' => null];
                continue;
            }
            foreach (self::SITES as $code => $name) {
                $cards[] = ['name' => $name, 'url' => $parts[1] . $code . $parts[2], 'image' => ActivityImage::mediaUrl($images["kart-$code"] ?? null, 'sm'), 'logo' => asset('images/partners/' . ($code === 'vrbo' ? 'vrbo-white' : "$code-light") . '.svg')];
            }
        }

        return $cards;
    }

    /** Tıklamanın hangi şehir ve dilden geldiği; tire firmada etiketi böldüğü için alt çizgi (ör. la_spezia_tr). Otel dışındaki tür sona yazılır (la_spezia_tr_car) */
    public static function campaign(City $city, string $type = self::HOTEL): string
    {
        return str_replace('-', '_', $city->slug) . '_' . app()->getLocale() . ($type === self::HOTEL ? '' : '_' . $type);
    }

    /**
     * Tıklanan adres bir seyahat bağlantısı mı: ürün türü, firma kodu ve (bulunursa) şehir. Aynı adresi üreten şehir aranır;
     * tek otelin bağlantısında (Stays) şehir etiketten (campaign=la_spezia_tr) bulunur. Aynı firma hem otel hem araba
     * satıyorsa (aynı alan adı) türü adresin kendisi ya da etiketi belirler; ikisi de belirlemiyorsa tür boş kalır.
     *
     * @return array{type: ?string, partner: string, city_id: ?int}|null
     */
    public static function match(string $url, ?string $locale = null): ?array
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $candidates = [];
        foreach ($host === '' ? [] : self::TYPES as $type) {
            foreach (self::available($type) ? self::firms($type) : [] as $firm) {
                if ($host === strtolower((string) parse_url($firm['url'], PHP_URL_HOST))) {
                    $candidates[] = [$type, $firm];
                }
            }
        }
        if (!$candidates) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $cities = City::visible()->with('country')->get();
        $before = app()->getLocale();
        $locale && app()->setLocale($locale);
        try {
            foreach ([
                fn (City $city, string $type, array $firm) => self::url($type, $city, $firm) === $url,
                fn (City $city, string $type) => self::campaign($city, $type) === ($query['campaign'] ?? null),
            ] as $same) {
                foreach ($candidates as [$type, $firm]) {
                    if ($city = $cities->first(fn (City $city) => $same($city, $type, $firm))) {
                        return ['type' => $type, 'partner' => $firm['code'], 'city_id' => $city->id];
                    }
                }
            }
        } finally {
            app()->setLocale($before);
        }
        // Aktivite de satan firmanın şehre bağlanamayan adresi (ör. yazıdaki tur linki) otel sayılmaz: partner linki olarak sayılır
        if ($candidates[0][1]['activities']) {
            return null;
        }
        $types = array_unique(array_column($candidates, 0));

        // firmanın kendi ana sayfası (partner logosu) otel tıklaması değildir: tür boş
        return ['type' => count($types) === 1 && trim((string) parse_url($url, PHP_URL_PATH), '/') !== '' ? $types[0] : null, 'partner' => $candidates[0][1]['code'], 'city_id' => null];
    }

    /**
     * Yazı "nerede kalınır" yazısı mı (İngilizce başlığa bakılır): otel kutusu yalnızca bunlarda çıkar. "How Long to Stay in
     * Rome" (kaç gün) ya da "Airport to Hotel" (ulaşım) konaklama yazısı değildir.
     */
    public static function isStayPost(Blog $blog): bool
    {
        $title = (string) $blog->getTranslation('title', 'en', false);

        return preg_match('~\b(where (to|should (you|i|we)) (stay|sleep)|(places|areas?|neighbou?rhoods?|districts?) to stay|hotels|hostels|accommodations?)\b~i', $title) === 1
            || (preg_match('~\bstay(ing)? in\b~i', $title) === 1 && preg_match('~\b(how (long|many)|days?)\b~i', $title) !== 1);
    }
}
