<?php

namespace App\Support;

use App\Models\City;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Şehir karşılaştırma (/distance/{şehir}/{şehir}): kuş uçuşu mesafe, yaklaşık uçuş süresi, saat farkı, aramak için uygun saatler.
 * Dış servis yok: mesafe şehirlerin kayıtlı konumundan (haversine), saat farkı PHP'nin saat dilimi listesinden (yaz saati dahil).
 * Bütün çiftler açılır (arama kutusu), ama Google'a yalnızca seçilmiş çiftler verilir; diğerleri "noindex, follow" ve site
 * haritasında yok. 2026-12-25'e kadar her şehrin en yakın 10 şehri + her şehir × 15 merkez veriliyordu (139 şehirde 2.685 çift):
 * Google yeni siteye günde birkaç düzine sayfa ayırıyor, bu sayfalar asıl sayfaların (şehir, yer, ürün, blog) sırasını yiyordu.
 * Şimdi yalnızca gerçekten aranan çiftler (139 şehirde ~455):
 *  - her şehrin en yakın 3 şehri ("Roma Floransa arası kaç km" gibi: komşu şehirler en çok aranan çiftler),
 *  - her şehrin kendisine en yakın büyük merkezi (çoğu yolculuk oradan başlar),
 *  - büyük merkezlerin kendi aralarındaki çiftler (Londra–New York gibi).
 */
class CityPairs
{
    /** Herkesin aradığı büyük merkezler: her şehir bunlarla da eşleşir */
    public const HUBS = ['istanbul', 'london', 'new-york', 'dubai', 'paris', 'rome', 'barcelona', 'amsterdam', 'tokyo', 'singapore', 'bangkok', 'los-angeles', 'berlin', 'madrid', 'hong-kong'];

    /** Her şehrin Google'a verilen en yakın komşu sayısı */
    public const NEAREST = 3;

    /** Her şehrin Google'a verilen en yakın merkez sayısı */
    public const NEAREST_HUBS = 1;

    /** @return Collection<int, City> konumu olan, sitede görünen şehirler (adları sitenin dilinde) */
    public static function cities(): Collection
    {
        return City::visible()->with('country')->whereNotNull('latitude')->whereNotNull('longitude')->whereNotNull('slug')
            ->orderBy('name')->get();
    }

    /** İki konum arası kuş uçuşu mesafe (km) */
    public static function km(City $a, City $b): float
    {
        $r = 6371.0088;
        $lat1 = deg2rad((float) $a->latitude);
        $lat2 = deg2rad((float) $b->latitude);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $b->longitude - (float) $a->longitude);
        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /**
     * Yaklaşık direkt uçuş süresi (dakika): kalkış-iniş için 30 dk + ortalama 800 km/sa. Gerçek tarife değil; çok yakın
     * şehirlerde (300 km altı) uçuş anlamsız olduğundan null.
     */
    public static function flightMinutes(float $km): ?int
    {
        return $km < 300 ? null : (int) (round((30 + $km / 800 * 60) / 5) * 5);
    }

    /** Şu anki saat farkı (dakika, b - a; b ileride ise artı) */
    public static function offsetDiff(string $tzA, string $tzB, ?Carbon $at = null): int
    {
        $at ??= Carbon::now();

        return intdiv((new \DateTimeZone($tzB))->getOffset($at) - (new \DateTimeZone($tzA))->getOffset($at), 60);
    }

    /**
     * Aramak için uygun saatler: iki şehirde de 09:00–21:00 olan saatler, A şehrinin saatiyle [başlangıç, bitiş] ya da null.
     *
     * @return array{0:string, 1:string}|null
     */
    public static function callWindow(int $diffMinutes): ?array
    {
        // A'nın saati h iken B'nin saati h + diff
        $start = max(9 * 60, 9 * 60 - $diffMinutes);
        $end = min(21 * 60, 21 * 60 - $diffMinutes);
        if ($end - $start < 60) {
            return null;
        }
        $fmt = fn ($m) => sprintf('%02d:%02d', intdiv((($m % 1440) + 1440) % 1440, 60), (($m % 60) + 60) % 60);

        return [$fmt($start), $fmt($end)];
    }

    /**
     * Google'a verilen çiftler: ["istanbul|london" => true, …] (anahtar alfabetik sırada). Bir saat önbellekte.
     *
     * @return array<string, true>
     */
    public static function indexed(): array
    {
        // v2: kural 2026-12-25'te daraldı; eski (geniş) liste önbellekten okunmasın
        return Cache::remember('city-pairs:indexed:v2', now()->addHour(), fn () => self::pairsFor(self::cities()));
    }

    /**
     * Kuralın kendisi (önbelleksiz; testler de bunu kullanır): en yakın komşular + en yakın merkez + merkezler arası.
     *
     * @param  Collection<int, City>  $cities
     * @return array<string, true>
     */
    public static function pairsFor(Collection $cities): array
    {
        $hubs = $cities->whereIn('slug', self::HUBS);
        $pairs = [];
        foreach ($cities as $city) {
            $others = $cities->where('id', '!=', $city->id);
            $near = $others->sortBy(fn ($other) => self::km($city, $other))->take(self::NEAREST);
            $hub = $hubs->where('id', '!=', $city->id)->sortBy(fn ($other) => self::km($city, $other))->take(self::NEAREST_HUBS);
            foreach ($near->concat($hub) as $other) {
                $pairs[self::key($city->slug, $other->slug)] = true;
            }
        }
        foreach ($hubs as $a) {
            foreach ($hubs as $b) {
                if ($a->id !== $b->id) {
                    $pairs[self::key($a->slug, $b->slug)] = true;
                }
            }
        }
        ksort($pairs);

        return $pairs;
    }

    public static function key(string $a, string $b): string
    {
        return strcmp($a, $b) <= 0 ? "{$a}|{$b}" : "{$b}|{$a}";
    }

    public static function isIndexed(string $a, string $b): bool
    {
        return isset(self::indexed()[self::key($a, $b)]);
    }

    /** Bir şehrin Google'a verilen çiftleri (yakından uzağa): iç bağlantılar için */
    public static function partners(City $city, Collection $cities): Collection
    {
        return $cities->where('id', '!=', $city->id)->filter(fn ($o) => self::isIndexed($city->slug, $o->slug))
            ->sortBy(fn ($o) => self::km($city, $o))->values();
    }
}
