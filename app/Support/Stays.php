<?php

namespace App\Support;

use App\Models\ActivityImage;
use App\Models\City;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Şehrin otelleri: ortağın (Stay22) canlı listesi. Şartları gereği HİÇBİR ŞEY saklanmaz (veritabanı, önbellek, resim kopyası);
 * her açılışta sorulur. Resim ile bağlantı aynı satıcıdan alınır. Fiyat istenmez.
 * Anahtar panelde (Yönetim › Partnerler, Otel etiketi) şifreli durur. Anahtar yoksa ya da ortak cevap vermezse liste boş döner.
 *
 * Panelde otel otel seçim (hotel_choices; yalnızca ortağın otel numarası durur): gizlenen otel çıkmaz, öne çıkarılan başa
 * gelir, bizim yüklediğimiz resim ortağınkinin yerine geçer. Bağlantı ve puan hep ortağındır. Tablo yoksa düz liste.
 */
class Stays
{
    private const API = 'https://api.stay22.com/v3/accommodations';

    private const SUPPLIERS = ['booking' => 'Booking.com', 'expedia' => 'Expedia', 'hotelscom' => 'Hotels.com', 'vrbo' => 'Vrbo', 'agoda' => 'Agoda', 'kayak' => 'KAYAK'];

    /** Canlı liste istenebilir mi (panelde Stay22 anahtarı var); yoksa sayfa listeyi hiç sormaz */
    public static function configured(): bool
    {
        return self::key() !== null;
    }

    /** @return list<array{id: string, type: string, name: string, url: string, image: string, supplier: string, rating: ?float, reviews: ?int}> */
    public static function forCity(City $city): array
    {
        $key = self::key();
        if (!$key) {
            return [];
        }
        $query = [
            'address' => implode(', ', array_filter([$city->getRawOriginal('name'), $city->country?->getRawOriginal('name')])),
            'campaign' => TravelLinks::campaign($city),
            'minguestrating' => 8,
        ];
        $choices = self::choices($city);
        $featured = $choices->where('featured', true)->where('hidden', false)->pluck('hotel_id')->values();
        $requests = [
            'hotel' => $query + ['type' => 'hotel', 'pageSize' => 24, 'minratingcount' => 100],
            'home' => $query + ['type' => 'rental', 'pageSize' => 12, 'minratingcount' => 20],
        ];
        if ($featured->isNotEmpty()) {
            // öne çıkarılan otel olağan listede olmayabilir: hepsi tek ek istekle, ötekilerle aynı anda sorulur
            $requests['featured'] = ['hotelids' => $featured->take(100)->implode(','), 'pageSize' => 100, 'campaign' => $query['campaign']];
        }
        $responses = rescue(fn () => Http::pool(fn (Pool $pool) => array_map(
            fn ($name) => $pool->as($name)->withHeaders(['X-API-KEY' => $key])->acceptJson()->connectTimeout(3)->timeout(8)->get(self::API, $requests[$name]),
            array_keys($requests),
        )), [], false);

        $stays = [];
        foreach (array_keys($requests) as $type) {
            $response = $responses[$type] ?? null;
            if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
                continue;
            }
            foreach ((array) $response->json('results') as $row) {
                $row = (array) $row;
                $choice = $choices->get((string) ($row['id'] ?? ''));
                if ($choice?->hidden) {
                    continue;
                }
                if ($type === 'featured') {
                    $kind = preg_match('~apart|home|house|condo|villa|chalet|cottage|cabin|bungalow|residence~i', (string) ($row['type'] ?? '')) ? 'home' : 'hotel';
                } else {
                    $kind = $type;
                }
                if ($stay = self::card($kind, $row, ActivityImage::mediaUrl($choice?->image))) {
                    $stays[$stay['id'] !== '' ? $stay['id'] : $stay['url']] ??= $stay;
                }
            }
        }

        // öne çıkarılanlar panelde seçildikleri sırayla başta, gerisi ortağın sırasıyla
        $order = $featured->flip();

        return collect($stays)->values()->sortBy(fn ($stay) => $order[$stay['id']] ?? PHP_INT_MAX)->values()->all();
    }

    /** Panelde bu şehrin otelleri için yapılan seçimler (otel numarası → satır); tablo henüz yoksa boş */
    private static function choices(City $city): Collection
    {
        return rescue(fn () => DB::table('hotel_choices')->where('city_id', $city->id)->orderBy('id')->get(['hotel_id', 'hidden', 'featured', 'image'])
            ->each(function ($row) {
                $row->hidden = (bool) $row->hidden;
                $row->featured = (bool) $row->featured;
            })->keyBy('hotel_id'), collect(), false);
    }

    /** "1,200" / "1.200" / "1 200": sayı sayfanın dilindeki gibi */
    public static function count(int $count): string
    {
        return number_format($count, 0, '', match (app()->getLocale()) {
            'tr', 'de', 'es', 'it', 'pt' => '.',
            'fr', 'ru' => "\u{00A0}",
            default => ',',
        });
    }

    /** Bağlantısı ve resmi olan ilk satıcı (ikisi de https, aynı satıcıdan); $own: bizim yüklediğimiz resim */
    private static function card(string $type, array $row, ?string $own = null): ?array
    {
        $name = trim((string) ($row['name'] ?? ''));
        foreach ((array) ($row['suppliers'] ?? []) as $supplier => $offer) {
            $url = (string) ($offer['link'] ?? '');
            $image = $own ?? (string) ($offer['media']['thumbnail'] ?? '');
            if ($name === '' || !str_starts_with($url, 'https://') || (!$own && !str_starts_with($image, 'https://'))) {
                continue;
            }
            $rating = $offer['rating']['value'] ?? null;

            return [
                'id' => (string) ($row['id'] ?? ''), 'type' => $type, 'name' => $name, 'url' => $url, 'image' => $image,
                'supplier' => self::SUPPLIERS[strtolower((string) $supplier)] ?? ucfirst((string) $supplier),
                'rating' => is_numeric($rating) ? (float) $rating : null,
                'reviews' => is_numeric($offer['rating']['count'] ?? null) ? (int) $offer['rating']['count'] : null,
            ];
        }

        return null;
    }

    private static function key(): ?string
    {
        $firm = collect(TravelLinks::firms(TravelLinks::HOTEL))->first(fn ($firm) => filled($firm['key'] ?? null)
            && preg_match('~(^|\.)stay22\.com$~i', (string) parse_url($firm['url'], PHP_URL_HOST)));

        return $firm ? rescue(fn () => Crypt::decryptString($firm['key']), null, false) : null;
    }
}
