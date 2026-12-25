<?php

namespace App\Support;

use MaxMind\Db\Reader;

/**
 * IP → ülke ve şehir. Ücretsiz DB-IP Lite veritabanı sunucuda durur (dışarıya istek yok, ücretsiz):
 * storage/app/geoip/dbip-city-lite.mmdb — "php artisan geoip:update" indirir, her ay kendiliğinden yenilenir.
 * Lisans: CC BY 4.0, "IP Geolocation by DB-IP" (https://db-ip.com) atfı gerekir.
 */
class GeoIp
{
    public const PATH = 'app/geoip/dbip-city-lite.mmdb';

    /** IP → ağ sahibi (Amazon, Türk Telekom…); panel sunucudan gelen robotları bununla ayırır */
    public const ASN_PATH = 'app/geoip/dbip-asn-lite.mmdb';

    private static ?Reader $asnReader = null;

    private static ?Reader $reader = null;

    private static bool $missing = false;

    /** @return array{country: ?string, city: ?string} */
    public static function lookup(?string $ip): array
    {
        $empty = ['country' => null, 'city' => null];
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || !($reader = self::reader())) {
            return $empty;
        }

        try {
            $record = $reader->get($ip);
        } catch (\Throwable) {
            return $empty;
        }

        $country = strtoupper((string) ($record['country']['iso_code'] ?? ''));

        return [
            'country' => preg_match('/^[A-Z]{2}$/', $country) ? $country : null,
            'city' => isset($record['city']['names']['en']) ? mb_substr($record['city']['names']['en'], 0, 80) : null,
        ];
    }

    /**
     * @return array{asn: int, network: ?string}|null null: veritabanı yok; asn 0: ağ bilinmiyor
     */
    public static function network(?string $ip): ?array
    {
        $path = storage_path(self::ASN_PATH);
        if (!self::$asnReader && !is_file($path)) {
            return null;
        }
        $unknown = ['asn' => 0, 'network' => null];
        if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return $unknown;
        }
        self::$asnReader ??= new Reader($path);
        try {
            $record = self::$asnReader->get($ip);
        } catch (\Throwable) {
            return $unknown;
        }
        $name = trim((string) ($record['autonomous_system_organization'] ?? ''));

        return ['asn' => (int) ($record['autonomous_system_number'] ?? 0), 'network' => $name !== '' ? mb_substr($name, 0, 120) : null];
    }

    private static function reader(): ?Reader
    {
        if (self::$reader || self::$missing) {
            return self::$reader;
        }
        $path = storage_path(self::PATH);
        if (!is_file($path)) {
            self::$missing = true;

            return null;
        }

        return self::$reader = new Reader($path);
    }
}
