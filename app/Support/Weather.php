<?php

namespace App\Support;

use App\Models\City;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Hava durumu ve iklim (ücretsiz kaynaklar, anahtar gerekmez):
 *  - Tahmin: MET Norway Locationforecast (CC BY 4.0, ticari kullanım serbest; kaynak footer'da). Saatte bir yenilenir.
 *  - Gün doğumu/batımı: PHP'nin kendi hesabı (dış istek yok).
 * Servis cevap vermezse son başarılı veri kullanılır; hiç yoksa bölüm gizlenir, sayfa bozulmaz.
 */
class Weather
{
    private const FORECAST_URL = 'https://api.met.no/weatherapi/locationforecast/2.0/complete';

    /** MET Norway kimlik ister: site adı ve adresi (kişisel e-posta değil) */
    private const USER_AGENT = 'TripSpoiler/1.0 (+https://tripspoiler.com)';

    private const FORECAST_TTL = 3600;

    /** MET sembolü → bizim durumumuz (ikon + çeviri anahtarı) */
    public static function condition(?string $symbol): string
    {
        $s = preg_replace('/_(day|night|polartwilight)$/', '', (string) $symbol);

        return match (true) {
            str_contains($s, 'thunder') => 'thunder',
            str_contains($s, 'snow') => 'snow',
            str_contains($s, 'sleet') => 'sleet',
            str_starts_with($s, 'heavyrain') => 'heavy_rain',
            str_starts_with($s, 'lightrain') => 'light_rain',
            str_starts_with($s, 'rain') => 'rain',
            $s === 'fog' => 'fog',
            $s === 'cloudy' => 'cloudy',
            $s === 'partlycloudy' => 'partly',
            $s === 'fair' => 'fair',
            default => 'clear',
        };
    }

    /** Yağışlı sayılan durumlar (öneriler ve "ne giyilir" için) */
    public const WET = ['light_rain', 'rain', 'heavy_rain', 'thunder', 'sleet', 'snow'];

    /** Şehrin saat dilimi: ülkenin saat dilimlerinden şehre en yakını */
    public static function timezone(City $city): string
    {
        // aynı sayfada 15-20 kez soruluyor (hava durumu bölümleri): istek başına bir kez önbellekten okunur
        static $memo = [];

        return $memo[$city->id . '|' . $city->country_id . '|' . $city->latitude . '|' . $city->longitude] ??= Cache::rememberForever("city_tz:{$city->id}", function () use ($city) {
            $code = $city->country?->code;
            $zones = $code ? \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, $code) : [];
            if (count($zones) <= 1 || $city->latitude === null) {
                return $zones[0] ?? 'UTC';
            }

            return collect($zones)->sortBy(function ($zone) use ($city) {
                $loc = (new \DateTimeZone($zone))->getLocation();

                return ($loc['latitude'] - $city->latitude) ** 2 + ($loc['longitude'] - $city->longitude) ** 2;
            })->first();
        });
    }

    /**
     * Bugün ve önümüzdeki 7 gün.
     *
     * @return array{now: array{temp: int, condition: string, wind: int, humidity: int}, days: list<array{date: string, min: int, max: int, rain: float, condition: string}>, tz: string, updated: int}|null
     */
    public static function forecast(City $city): ?array
    {
        if ($city->latitude === null || $city->longitude === null) {
            return null;
        }
        $key = "weather5:{$city->id}";
        $cached = Cache::get($key);
        if ($cached && $cached['fetched'] > time() - self::FORECAST_TTL) {
            return $cached;
        }

        $lock = Cache::lock("{$key}:refresh", 20);
        if (!$lock->get()) {
            return $cached ?: null;
        }
        try {
            $json = Http::timeout(5)->withUserAgent(self::USER_AGENT)->acceptJson()->get(self::FORECAST_URL, [
                'lat' => round((float) $city->latitude, 4),
                'lon' => round((float) $city->longitude, 4),
            ])->json();
            $parsed = self::parse($json, self::timezone($city));
            if ($parsed) {
                $cached = [...$parsed, 'fetched' => time()];
                Cache::forever($key, $cached);
            } elseif ($cached) {
                Cache::forever($key, [...$cached, 'fetched' => time() - self::FORECAST_TTL + 900]); // 15 dk sonra tekrar dene
            }
        } catch (\Throwable) {
            if ($cached) {
                Cache::forever($key, [...$cached, 'fetched' => time() - self::FORECAST_TTL + 900]);
            }
        } finally {
            $lock->release();
        }

        // 12 saatten eski tahmin gösterilmez
        return $cached && $cached['updated'] > time() - 12 * 3600 ? $cached : null;
    }

    private static function parse(?array $json, string $tz): ?array
    {
        $series = $json['properties']['timeseries'] ?? null;
        if (!$series) {
            return null;
        }
        $first = $series[0]['data'];
        // gece mi (güneş doğmadan / battıktan sonra): ikonlarda güneş yerine ay
        [$lon, $lat] = [(float) ($json['geometry']['coordinates'][0] ?? 0), (float) ($json['geometry']['coordinates'][1] ?? 0)];
        $sunCache = [];
        $isNight = function (Carbon $t) use ($lat, $lon, &$sunCache) {
            $key = $t->toDateString();
            $sunCache[$key] ??= date_sun_info($t->copy()->setTime(12, 0)->getTimestamp(), $lat, $lon);
            $info = $sunCache[$key];
            $ts = $t->getTimestamp();

            return is_int($info['sunrise'] ?? null) && is_int($info['sunset'] ?? null) && ($ts < $info['sunrise'] || $ts >= $info['sunset']);
        };
        $now = [
            'night' => $isNight(Carbon::now($tz)),
            'temp' => (int) round($first['instant']['details']['air_temperature'] ?? 0),
            'condition' => self::condition($first['next_1_hours']['summary']['symbol_code'] ?? $first['next_6_hours']['summary']['symbol_code'] ?? null),
            'wind' => (int) round(($first['instant']['details']['wind_speed'] ?? 0) * 3.6),
            'humidity' => (int) round($first['instant']['details']['relative_humidity'] ?? 0),
            // ayrıntılı tahminden (complete): hissedilen, UV, rüzgâr yönü, basınç, çiy noktası, bulut
            'feels' => isset($first['instant']['details']['apparent_air_temperature']) ? (int) round($first['instant']['details']['apparent_air_temperature']) : null,
            'uv' => $first['instant']['details']['ultraviolet_index_clear_sky'] ?? null,
            'dir' => $first['instant']['details']['wind_from_direction'] ?? null,
            'pressure' => isset($first['instant']['details']['air_pressure_at_sea_level']) ? (int) round($first['instant']['details']['air_pressure_at_sea_level']) : null,
            'dew' => isset($first['instant']['details']['dew_point_temperature']) ? (int) round($first['instant']['details']['dew_point_temperature']) : null,
            'cloud' => isset($first['instant']['details']['cloud_area_fraction']) ? (int) round($first['instant']['details']['cloud_area_fraction']) : null,
        ];

        $days = [];
        foreach ($series as $point) {
            $time = Carbon::parse($point['time'])->setTimezone($tz);
            $date = $time->toDateString();
            $temp = $point['data']['instant']['details']['air_temperature'] ?? null;
            if ($temp === null) {
                continue;
            }
            $wind = $point['data']['instant']['details']['wind_speed'] ?? 0;
            $day = $days[$date] ?? ['date' => $date, 'min' => $temp, 'max' => $temp, 'rain' => 0.0, 'wind' => 0, 'symbols' => [], 'all' => []];
            $day['min'] = min($day['min'], $temp);
            $day['max'] = max($day['max'], $temp);
            $day['wind'] = max($day['wind'], $wind);
            $day['uv'] = max($day['uv'] ?? 0, $point['data']['instant']['details']['ultraviolet_index_clear_sky'] ?? 0);
            // Yağış: ilk ~2,5 gün saatlik noktalar (next_1_hours), sonrası 6 saatlik noktalar (next_6_hours)
            if (isset($point['data']['next_1_hours'])) {
                $day['rain'] += $point['data']['next_1_hours']['details']['precipitation_amount'] ?? 0;
            } elseif (isset($point['data']['next_6_hours'])) {
                $day['rain'] += $point['data']['next_6_hours']['details']['precipitation_amount'] ?? 0;
            }
            // Günün havası: 6 saatlik özet (daha dengeli; yoksa saatlik). Gündüz (09–18) olanlar ayrıca tutulur;
            // gündüz saati kalmadıysa (ör. bugün akşam) günün kalan bütün saatleri kullanılır
            $symbol = $point['data']['next_6_hours']['summary']['symbol_code'] ?? $point['data']['next_1_hours']['summary']['symbol_code'] ?? null;
            if ($symbol) {
                $day['all'][] = self::condition($symbol);
                if ($time->hour >= 9 && $time->hour <= 18) {
                    $day['symbols'][] = self::condition($symbol);
                }
            }
            $days[$date] = $day;
        }

        // Saatlik: ilk ~2,5 gün kaynakta saat saat; sonrası 6 saatlik noktalar saatlere bölünür
        // (sıcaklık iki nokta arasında doğrusal, hava ve yağış o 6 saatin özetinden)
        $hours = [];
        $count = count($series);
        foreach ($series as $i => $point) {
            $details = $point['data']['instant']['details'] ?? [];
            if (!isset($details['air_temperature'])) {
                continue;
            }
            $time = Carbon::parse($point['time'])->setTimezone($tz);
            $base = [
                'wind' => (int) round(($details['wind_speed'] ?? 0) * 3.6),
                'feels' => isset($details['apparent_air_temperature']) ? (int) round($details['apparent_air_temperature']) : null,
                'uv' => $details['ultraviolet_index_clear_sky'] ?? null,
                'dir' => $details['wind_from_direction'] ?? null,
            ];
            if (isset($point['data']['next_1_hours'])) {
                $hours[] = ['time' => $time->format('Y-m-d H:i'), 'temp' => (int) round($details['air_temperature']),
                    'condition' => self::condition($point['data']['next_1_hours']['summary']['symbol_code'] ?? null), 'night' => $isNight($time),
                    'rain' => round($point['data']['next_1_hours']['details']['precipitation_amount'] ?? 0, 1), ...$base];
            } elseif (isset($point['data']['next_6_hours'])) {
                $next = $series[$i + 1] ?? null;
                $nextTemp = $next['data']['instant']['details']['air_temperature'] ?? $details['air_temperature'];
                $span = $next ? max(1, min(6, (int) round((Carbon::parse($next['time'])->getTimestamp() - $time->getTimestamp()) / 3600))) : 6;
                $rain = $point['data']['next_6_hours']['details']['precipitation_amount'] ?? 0;
                $condition = self::condition($point['data']['next_6_hours']['summary']['symbol_code'] ?? null);
                for ($k = 0; $k < $span; $k++) {
                    $t = $time->copy()->addHours($k);
                    $hours[] = ['time' => $t->format('Y-m-d H:i'), 'temp' => (int) round($details['air_temperature'] + ($nextTemp - $details['air_temperature']) * $k / $span),
                        'condition' => $condition, 'night' => $isNight($t), 'rain' => round($rain / $span, 1), ...$base];
                }
            }
        }

        $days = collect($days)->take(8)->map(function ($day, $date) use ($now, $tz) {
            $symbols = collect($day['symbols'] ?: $day['all']);
            // En sık görülen durum; saatlerin en az üçte biri yağışlıysa ya da 1 mm'den fazla yağış varsa en sık yağış türü
            $wet = $symbols->filter(fn ($c) => in_array($c, self::WET, true));
            $isWet = $wet->isNotEmpty() && ($wet->count() >= max(1, $symbols->count() / 3) || $day['rain'] >= 1);
            $condition = $isWet
                ? $wet->countBy()->sortDesc()->keys()->first()
                : ($symbols->reject(fn ($c) => in_array($c, self::WET, true))->countBy()->sortDesc()->keys()->first() ?? 'partly');
            // Bugün: şu an yağıyorsa gün de yağışlı görünür ("şu an" kutusuyla çelişmesin)
            if ($date === Carbon::now($tz)->toDateString() && !$isWet && in_array($now['condition'], self::WET, true)) {
                $condition = $now['condition'];
            }
            // Günlük toplam yağışa göre yağmurun şiddeti (25 mm altı "şiddetli" yazılmaz)
            if (in_array($condition, ['light_rain', 'rain', 'heavy_rain'], true)) {
                $condition = $day['rain'] >= 25 ? 'heavy_rain' : ($day['rain'] >= 8 || $condition === 'heavy_rain' ? 'rain' : $condition);
            }

            return [
                'date' => $day['date'],
                'min' => (int) round($day['min']),
                'max' => (int) round($day['max']),
                'rain' => round($day['rain'], 1),
                'wind' => (int) round($day['wind'] * 3.6),
                'uv' => round($day['uv'] ?? 0, 1),
                'condition' => $condition,
            ];
        })->values()->all();

        return [
            'now' => $now,
            'days' => $days,
            'hours' => $hours,
            'tz' => $tz,
            'updated' => isset($json['properties']['meta']['updated_at']) ? Carbon::parse($json['properties']['meta']['updated_at'])->getTimestamp() : time(),
        ];
    }

    /**
     * Birden çok şehrin tahmini (Hava durumu sayfası): önbellekte olmayanlar aynı anda istenir.
     *
     * @param  iterable<City>  $cities
     * @return array<int, array|null>  şehir id => forecast()
     */
    public static function many(iterable $cities): array
    {
        $cities = collect($cities)->filter(fn (City $c) => $c->latitude !== null && $c->longitude !== null);
        $stale = $cities->filter(function (City $c) {
            $cached = Cache::get("weather5:{$c->id}");

            return !$cached || $cached['fetched'] <= time() - self::FORECAST_TTL;
        });

        if ($stale->count() > 1) {
            try {
                $responses = Http::pool(fn ($pool) => $stale->map(fn (City $c) => $pool->as((string) $c->id)->timeout(6)
                    ->withUserAgent(self::USER_AGENT)->acceptJson()
                    ->get(self::FORECAST_URL, ['lat' => round((float) $c->latitude, 4), 'lon' => round((float) $c->longitude, 4)]))->all());
                foreach ($stale as $city) {
                    $response = $responses[(string) $city->id] ?? null;
                    if ($response instanceof \Illuminate\Http\Client\Response && $response->successful()
                        && ($parsed = self::parse($response->json(), self::timezone($city)))) {
                        Cache::forever("weather5:{$city->id}", [...$parsed, 'fetched' => time()]);
                    }
                }
            } catch (\Throwable) {
                // tek tek denenir (aşağıda forecast())
            }
        }

        return $cities->mapWithKeys(fn (City $c) => [$c->id => self::forecast($c)])->all();
    }

    /**
     * Gün doğumu ve batımı (şehrin saatiyle "07:12").
     *
     * @return array{sunrise: ?string, sunset: ?string, golden: ?string}
     */
    public static function sun(City $city, ?string $date = null): array
    {
        $tz = self::timezone($city);
        $today = ($date ? Carbon::parse($date, $tz) : Carbon::now($tz))->setTime(12, 0);
        $info = date_sun_info($today->getTimestamp(), (float) $city->latitude, (float) $city->longitude);
        $fmt = fn ($ts) => is_int($ts) ? Carbon::createFromTimestamp($ts, $tz)->format('H:i') : null;

        return [
            'sunrise' => $fmt($info['sunrise'] ?? null),
            'sunset' => $fmt($info['sunset'] ?? null),
            // "Altın saat": gün batımından önceki yaklaşık 1 saat
            'golden' => is_int($info['sunset'] ?? null) ? Carbon::createFromTimestamp($info['sunset'] - 3600, $tz)->format('H:i') : null,
        ];
    }

    /**
     * Önümüzdeki saatler gün parçalarına bölünmüş: sabah (06–11), öğleden sonra (12–16), akşam (17–21), gece (22–05).
     *
     * @return list<array{part: string, tomorrow: bool, temp: int, condition: string, rain: float, wind: int, from: string, to: string}>
     */
    public static function dayParts(array $forecast, int $count = 4, ?string $date = null): array
    {
        $now = Carbon::now($forecast['tz']);
        // başka bir gün seçildiyse o günün sabahından başlar ve yalnızca o günün parçaları
        $other = $date && $date !== $now->toDateString();
        $from = $other ? "{$date} 06:00" : $now->copy()->startOfHour()->format('Y-m-d H:i');
        $groups = [];
        foreach ($forecast['hours'] ?? [] as $hour) {
            if ($hour['time'] < $from) {
                continue;
            }
            $h = (int) substr($hour['time'], 11, 2);
            $hourDate = substr($hour['time'], 0, 10);
            [$part, $partDate] = match (true) {
                $h >= 6 && $h < 12 => ['morning', $hourDate],
                $h >= 12 && $h < 17 => ['afternoon', $hourDate],
                $h >= 17 && $h < 22 => ['evening', $hourDate],
                $h >= 22 => ['night', $hourDate],
                default => ['night', Carbon::parse($hourDate)->subDay()->toDateString()], // gece yarısından sonrası önceki günün gecesi
            };
            $groups[$partDate . $part] ??= ['part' => $part, 'date' => $partDate, 'hours' => []];
            $groups[$partDate . $part]['hours'][] = $hour;
        }

        return collect($groups)->when($other, fn ($c) => $c->filter(fn ($g) => $g['date'] === $date))->take($count)->map(function ($group) use ($now, $other) {
            $hours = collect($group['hours']);
            $wet = $hours->first(fn ($hour) => $hour['rain'] >= 0.2);
            $middle = $hours->get(intdiv($hours->count(), 2));

            return [
                'part' => $group['part'],
                'tomorrow' => !$other && $group['date'] > $now->toDateString(),
                'temp' => $group['part'] === 'night' ? $hours->min('temp') : $hours->max('temp'),
                'condition' => $wet['condition'] ?? $middle['condition'],
                'night' => (bool) ($middle['night'] ?? $group['part'] === 'night'),
                'rain' => round($hours->sum('rain'), 1),
                'wind' => (int) $hours->max('wind'),
                'from' => substr($hours->first()['time'], 11, 5),
                'to' => Carbon::parse($hours->last()['time'])->addHour()->format('H:i'),
            ];
        })->values()->all();
    }

    /**
     * Güneşin günü: doğuş, batış, tepe noktası, altın saatler, mavi saatler, gün uzunluğu (saniye).
     */
    public static function sunDay(City $city, ?string $date = null): array
    {
        $tz = self::timezone($city);
        $day = ($date ? Carbon::parse($date, $tz) : Carbon::now($tz))->setTime(12, 0);
        $info = date_sun_info($day->getTimestamp(), (float) $city->latitude, (float) $city->longitude);
        $ts = fn ($key) => is_int($info[$key] ?? null) ? $info[$key] : null;
        $fmt = fn (?int $t) => $t ? Carbon::createFromTimestamp($t, $tz)->format('H:i') : null;
        [$rise, $set] = [$ts('sunrise'), $ts('sunset')];

        return [
            'rise' => $rise, 'set' => $set,
            'sunrise' => $fmt($rise), 'sunset' => $fmt($set), 'noon' => $fmt($ts('transit')),
            'golden_morning' => $rise ? [$fmt($rise), $fmt($rise + 3600)] : null,
            'golden_evening' => $set ? [$fmt($set - 3600), $fmt($set)] : null,
            'blue_morning' => $ts('civil_twilight_begin') && $rise ? [$fmt($ts('civil_twilight_begin')), $fmt($rise)] : null,
            'blue_evening' => $ts('civil_twilight_end') && $set ? [$fmt($set), $fmt($ts('civil_twilight_end'))] : null,
            'length' => $rise && $set ? $set - $rise : null,
        ];
    }

    /**
     * Ayın evresi (hesapla; servis gerekmez): evre adı, 0–1 arası döngü, aydınlık yüzdesi, sonraki dolunay.
     */
    public static function moon(?Carbon $at = null): array
    {
        $at ??= Carbon::now();
        $synodic = 29.530588853;
        $age = fmod(($at->getTimestamp() - 947182440) / 86400, $synodic); // bilinen yeni ay: 6 Ocak 2000 18:14 UTC
        if ($age < 0) {
            $age += $synodic;
        }
        $fraction = $age / $synodic;
        $phase = match (true) {
            $age < 1.84 => 'new',
            $age < 5.53 => 'waxing_crescent',
            $age < 9.22 => 'first_quarter',
            $age < 12.91 => 'waxing_gibbous',
            $age < 16.61 => 'full',
            $age < 20.30 => 'waning_gibbous',
            $age < 23.99 => 'last_quarter',
            $age < 27.68 => 'waning_crescent',
            default => 'new',
        };

        return [
            'phase' => $phase,
            'fraction' => $fraction,
            'lit' => (int) round((1 - cos(2 * M_PI * $fraction)) / 2 * 100),
            'next_full' => $at->copy()->addSeconds((int) round((($fraction < 0.5 ? 0.5 : 1.5) - $fraction) * $synodic * 86400)),
        ];
    }

    public static function uvLevel(float $uv): string
    {
        return match (true) {
            $uv < 3 => 'low',
            $uv < 6 => 'moderate',
            $uv < 8 => 'high',
            $uv < 11 => 'very_high',
            default => 'extreme',
        };
    }

    /** Rüzgârın geldiği yön (derece) → 8 yön anahtarı */
    public static function direction(float $degrees): string
    {
        return ['n', 'ne', 'e', 'se', 's', 'sw', 'w', 'nw'][(int) round(fmod($degrees + 360, 360) / 45) % 8];
    }

    public static function windLevel(int $kmh): string
    {
        return match (true) {
            $kmh < 6 => 'calm',
            $kmh < 20 => 'light',
            $kmh < 39 => 'moderate',
            $kmh < 62 => 'strong',
            default => 'storm',
        };
    }

    /**
     * Günün "en iyi saatleri": fotoğraf (altın saat), spor / yürüyüş, dışarıda kahve, dışarıda akşam yemeği, yağmurun başlayacağı saat.
     * Bugünkü saat geçtiyse ertesi gün ("tomorrow"). Uygun saat bulunamayan kart çıkmaz.
     *
     * @return list<array{kind: string, time: string, tomorrow: bool, temp?: int, condition?: string, sunset?: string, rain?: float}>
     */
    public static function bestTimes(City $city, array $forecast, ?string $date = null): array
    {
        $now = Carbon::now($forecast['tz']);
        $today = $now->toDateString();
        $hours = $forecast['hours'] ?? [];
        $times = [];

        // Başka bir gün seçildiyse: o günün bütün saatleri, "yarın" etiketi yok
        if ($date && $date !== $today) {
            $hours = array_values(array_filter($hours, fn ($hour) => str_starts_with($hour['time'], $date)));
            $from = "{$date} 00:00";
            $today = $date;
            $sun = self::sun($city, $date);
            if ($sun['golden']) {
                $times[] = ['kind' => 'photo', 'time' => $sun['golden'], 'tomorrow' => false, 'now' => false, 'sunset' => $sun['sunset']];
            }
        } else {
            $from = $now->copy()->startOfHour()->format('Y-m-d H:i');
            $sun = self::sun($city);
            $photoTomorrow = $sun['sunset'] && $now->format('H:i') >= $sun['sunset'];
            if ($photoTomorrow) {
                $sun = self::sun($city, $now->copy()->addDay()->toDateString());
            }
            if ($sun['golden']) {
                // altın saat başladıysa (gün batımına kadar) "şu an"
                $times[] = ['kind' => 'photo', 'time' => $sun['golden'], 'tomorrow' => $photoTomorrow,
                    'now' => !$photoTomorrow && $now->format('H:i') >= $sun['golden'], 'sunset' => $sun['sunset']];
            }
        }
        // spor: sıcaklığı 17°'ye yakın; kahve: 22°'ye yakın, öğleden sonra; akşam yemeği: 18–22 arası
        foreach (['sport' => [17, 7, 20, 13], 'coffee' => [22, 10, 19, 15], 'dinner' => [21, 18, 22, 20]] as $kind => [$ideal, $start, $end, $mid]) {
            if ($hour = self::bestOutdoorHour($hours, $from, $ideal, $start, $end, $mid)) {
                $times[] = ['kind' => $kind, 'time' => substr($hour['time'], 11, 5), 'tomorrow' => substr($hour['time'], 0, 10) !== $today, 'now' => false,
                    'temp' => $hour['temp'], 'condition' => $hour['condition'], 'night' => $hour['night'] ?? false];
            }
        }
        // yağmur: önümüzdeki saatlerde ilk yağışlı saat (şu an yağıyorsa gösterilmez)
        $rainy = collect($hours)->filter(fn ($hour) => $hour['time'] >= $from);
        if (($rainy->first()['rain'] ?? 0) < 0.2 && $start = $rainy->first(fn ($hour) => $hour['rain'] >= 0.2)) {
            $times[] = ['kind' => 'rain', 'time' => substr($start['time'], 11, 5), 'tomorrow' => substr($start['time'], 0, 10) !== $today, 'now' => false,
                'rain' => round($rainy->filter(fn ($hour) => substr($hour['time'], 0, 10) === substr($start['time'], 0, 10))->sum('rain'), 1)];
        }

        // en fazla 4 kart: yağmur varsa akşam yemeği çıkar
        if (count($times) > 4) {
            $times = array_values(array_filter($times, fn ($item) => $item['kind'] !== 'dinner'));
        }

        return $times;
    }

    /**
     * Dışarıda bir şey yapmak için en rahat saat: gündüz, yağışsız, rüzgârı az, sıcaklığı $ideal'e en yakın.
     * Bugün uygun saat kalmadıysa ertesi gün. Uygun saat yoksa null.
     *
     * @param  list<array{time: string, temp: int, condition: string, rain: float, wind?: int}>  $hours
     * @return array{time: string, temp: int, condition: string}|null
     */
    public static function bestOutdoorHour(array $hours, string $from, int $ideal = 17, int $start = 7, int $end = 20, int $mid = 13): ?array
    {
        $good = collect($hours)->filter(function ($hour) use ($from, $start, $end) {
            $h = (int) substr($hour['time'], 11, 2);

            return $hour['time'] >= $from && $h >= $start && $h <= $end && $hour['rain'] < 0.1
                && !in_array($hour['condition'], [...self::WET, 'snow', 'sleet'], true);
        });
        if ($good->isEmpty()) {
            return null;
        }
        $date = substr($good->first()['time'], 0, 10);

        return $good->filter(fn ($hour) => str_starts_with($hour['time'], $date))
            ->sortBy(fn ($hour) => abs($hour['temp'] - $ideal) + max(0, ($hour['wind'] ?? 0) - 15) / 5 + abs((int) substr($hour['time'], 11, 2) - $mid) / 10) // eşitlikte gün ortası
            ->first();
    }

    /**
     * Önümüzdeki 3 güne göre kısa "ne giyilir" ipuçları (çeviri anahtarları).
     *
     * @param  list<array{min: int, max: int, condition: string}>  $days
     * @return list<string>
     */
    public static function tips(array $days): array
    {
        $next = array_slice($days, 0, 3);
        if (!$next) {
            return [];
        }
        $max = max(array_column($next, 'max'));
        $min = min(array_column($next, 'min'));
        $conditions = array_column($next, 'condition');
        $tips = [];
        if (array_intersect($conditions, ['snow', 'sleet'])) {
            $tips[] = 'tip_snow';
        } elseif (array_intersect($conditions, self::WET) || max(array_map(fn ($day) => $day['rain'] ?? 0, $next)) >= 1) {
            $tips[] = 'tip_umbrella';
        } else {
            $tips[] = 'tip_dry';
        }
        // rüzgâr (günün en sert saati, km/s): lodos / poyraz günleri
        $wind = max(array_map(fn ($day) => $day['wind'] ?? 0, $next));
        if ($wind >= 50) {
            $tips[] = 'tip_gale';
        } elseif ($wind >= 30) {
            $tips[] = 'tip_windy';
        }
        if ($max >= 28) {
            $tips[] = 'tip_hot';
        } elseif ($min <= 5) {
            $tips[] = 'tip_cold';
        } elseif ($min <= 14) {
            $tips[] = 'tip_jacket';
        } else {
            $tips[] = 'tip_mild';
        }

        return $tips;
    }

    /** "Ne giysem" ipuçlarının ikonları (components/weather-tips ve weather-section'daki diğer günler) */
    /** Gecesi farklı çizilen durumlar (güneş yerine ay) */
    public const NIGHT_ICONS = ['clear', 'fair', 'partly'];

    /**
     * Hava ikonunun SVG içi (components/weather-icon). Bilinmeyen durum "partly" çizilir.
     */
    public static function iconPaths(string $condition, bool $night = false): string
    {
        $sun = '<circle cx="12" cy="12" r="4.2" fill="#FBBF24" stroke="#F59E0B"/><path stroke="#F59E0B" d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/>';
        $smallSun = '<circle cx="8.5" cy="8.5" r="3.4" fill="#FBBF24" stroke="#F59E0B"/><path stroke="#F59E0B" d="M8.5 2.6v1.3M2.6 8.5h1.3M4.3 4.3l.9.9M12.7 4.3l-.9.9M4.3 12.7l.9-.9"/>';
        $cloud = '<path d="M7.5 19h9.8a3.7 3.7 0 0 0 .5-7.37A5.5 5.5 0 0 0 7.3 10.2 4.4 4.4 0 0 0 7.5 19z" fill="#E2E8F0" stroke="#94A3B8"/>';
        $cloudHigh = '<path d="M7.5 15.5h9.8a3.7 3.7 0 0 0 .5-7.37A5.5 5.5 0 0 0 7.3 6.7a4.4 4.4 0 0 0 .2 8.8z" fill="#E2E8F0" stroke="#94A3B8"/>';
        $drops = fn ($n) => collect([[8.5, 18], [12, 19.5], [15.5, 18], [10.2, 21.5], [13.8, 21.5]])->take($n)
            ->map(fn ($p) => '<path stroke="#0EA5E9" stroke-width="1.8" d="M' . $p[0] . ' ' . $p[1] . 'l-.9 2"/>')->join('');
        $flakes = '<path stroke="#7DD3FC" d="M9 18.5v3M7.7 20h2.6M15 18.5v3M13.7 20h2.6"/>';
        if ($night) {
            $sun = '<path d="M17.5 14.6A7.5 7.5 0 0 1 9.4 4.5a7.5 7.5 0 1 0 8.1 10.1Z" fill="#FDE68A" stroke="#F59E0B"/><path stroke="#FCD34D" stroke-width="1.3" d="M18 4v2M17 5h2M21 9.5v1.4M20.3 10.2h1.4"/>';
            $smallSun = '<path d="M11.8 10.6A5.2 5.2 0 0 1 6.3 3.7a5.2 5.2 0 1 0 5.5 6.9Z" fill="#FDE68A" stroke="#F59E0B"/>';
        }
        $icons = [
            'clear' => $sun,
            'fair' => $sun . '<path d="M11 20h7.2a2.6 2.6 0 0 0 .3-5.2 3.9 3.9 0 0 0-7.4.9A2.2 2.2 0 0 0 11 20z" fill="#F1F5F9" stroke="#94A3B8"/>',
            'partly' => $smallSun . '<path d="M8.5 20h9.6a3.4 3.4 0 0 0 .4-6.8 5 5 0 0 0-9.7-1.1A4 4 0 0 0 8.5 20z" fill="#E2E8F0" stroke="#94A3B8"/>',
            'cloudy' => '<path d="M5.5 15.5a3.4 3.4 0 0 1 1.9-6.3 4.7 4.7 0 0 1 8.9-1.4" fill="none" stroke="#CBD5E1"/>' . $cloud,
            'fog' => $cloudHigh . '<path stroke="#94A3B8" d="M4.5 18.5h15M6.5 21h11"/>',
            'light_rain' => $cloudHigh . $drops(2),
            'rain' => $cloudHigh . $drops(3),
            'heavy_rain' => $cloudHigh . $drops(5),
            'thunder' => $cloudHigh . '<path d="m12.8 15-2.6 4h3l-1.8 3.5" fill="none" stroke="#F59E0B" stroke-width="1.9"/>' . $drops(1),
            'sleet' => $cloudHigh . '<path stroke="#0EA5E9" stroke-width="1.8" d="M9 18l-.9 2"/>' . '<path stroke="#7DD3FC" d="M15 18.5v3M13.7 20h2.6"/>',
            'snow' => $cloudHigh . $flakes,
        ];

        return $icons[$condition] ?? $icons['partly'];
    }

    /** Sprite'taki sembolün adı (components/weather-icon-sprite): wi-rain, wi-clear-n… */
    public static function iconId(string $condition, bool $night = false): string
    {
        $known = ['clear', 'fair', 'partly', 'cloudy', 'fog', 'light_rain', 'rain', 'heavy_rain', 'thunder', 'sleet', 'snow'];
        $condition = in_array($condition, $known, true) ? $condition : 'partly';

        return 'wi-' . $condition . ($night && in_array($condition, self::NIGHT_ICONS, true) ? '-n' : '');
    }

    public const TIP_ICONS = [
        'tip_snow' => '<path d="M12 2v20M4.9 4.9l14.2 14.2M2 12h20M4.9 19.1 19.1 4.9"/><path d="m9 4 3 3 3-3M9 20l3-3 3 3"/>',
        'tip_umbrella' => '<path d="M12 3a9 9 0 0 1 9 9H3a9 9 0 0 1 9-9Z"/><path d="M12 12v7a2 2 0 0 0 4 0"/>',
        'tip_dry' => '<circle cx="6.5" cy="14" r="3.5"/><circle cx="17.5" cy="14" r="3.5"/><path d="M10 14h4M3 13l2-6h2M21 13l-2-6h-2"/>',
        'tip_windy' => '<path d="M3 8h10a3 3 0 1 0-3-3M3 12h15a3 3 0 1 1-3 3M3 16h7"/>',
        'tip_gale' => '<path d="M3 8h10a3 3 0 1 0-3-3M3 12h15a3 3 0 1 1-3 3M3 16h7"/><path d="M19 4v3M21 5.5h-3"/>',
        'tip_hot' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'tip_cold' => '<path d="M14 14.8V4.5a2 2 0 0 0-4 0v10.3a4 4 0 1 0 4 0Z"/><path d="M12 10v6"/>',
        'tip_jacket' => '<path d="M8 3 4 6v15h5v-6M16 3l4 3v15h-5v-6M8 3l4 4 4-4M12 7v14"/>',
        'tip_mild' => '<path d="M8 3 3 6l2 4 3-1v12h8V9l3 1 2-4-5-3a4 4 0 0 1-8 0Z"/>',
    ];

    /** En iyi saatler: kutu rengi + ikon (components/weather-best-times ve weather-section'daki diğer günler) */
    public const BEST_LOOK = [
        'photo' => ['from-amber-300 to-amber-500 text-slate-950', '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>'],
        'sport' => ['from-[#FF6B6E] to-[#C62E2E] text-white', '<circle cx="12" cy="14" r="7"/><path d="M12 14v-3.5M10 2.5h4M18.5 7.5 20 6"/>'],
        'coffee' => ['from-amber-300 to-amber-500 text-slate-950', '<path d="M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5V9ZM16 10h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3v2.5M12 3v2.5"/>'],
        'dinner' => ['from-[#FF6B6E] to-[#C62E2E] text-white', '<path d="M7 3v8a2 2 0 0 0 2 2v8M5 3v5M9 3v5M17 21V3c-2 1.5-3 4-3 7v3h3"/>'],
        'rain' => ['from-[#FF6B6E] to-[#C62E2E] text-white', '<path d="M7 15a4 4 0 0 1-.6-8A5.5 5.5 0 0 1 17 8a3.5 3.5 0 0 1 .5 7"/><path d="M9 18l-1 2.5M13 18l-1 2.5M17 18l-1 2.5"/>'],
    ];

    /** "Yağmur bekleniyor: şemsiye…" → [kalın başlık, açıklama] ya da tek parça [metin] (components/weather-tips) */
    public static function tipParts(string $tip): array
    {
        $parts = preg_split('/\s*[:：]\s*/u', __('weather.' . $tip), 2);

        return count($parts) === 2 ? [$parts[0], \Illuminate\Support\Str::ucfirst($parts[1])] : [$parts[0]];
    }

    /** En iyi saat kutusunun alt satırı (components/weather-best-times) */
    public static function bestNote(array $item): string
    {
        $mm = rtrim(rtrim(number_format($item['rain'] ?? 0, 1, ',', ''), '0'), ',');

        return match ($item['kind']) {
            'photo' => __('weather.best_photo_note', ['time' => $item['sunset']]),
            'rain' => __('weather.best_rain_note', ['mm' => $mm]),
            default => $item['temp'] . '° · ' . __('weather.c_' . $item['condition']),
        };
    }

    /** Önümüzdeki 3 gün çoğunlukla yağışlı mı ("bu havada ne yapılır" için) */
    public static function isWet(array $days): bool
    {
        $next = array_slice($days, 0, 3);

        return count(array_filter($next, fn ($d) => in_array($d['condition'], self::WET, true))) >= 2;
    }
}
