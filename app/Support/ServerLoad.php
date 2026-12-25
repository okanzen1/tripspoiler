<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sunucu yükü koruması (panelde de aynısı: tripspoiler-admin/app/Support/ServerLoad.php). Hostinger hesabının işlemci
 * sınırı dolunca (2026-12-25: %92–100) LiteSpeed sitedeki HERKESE "Bot Verification" sayfası gösteriyor. Ağır arka plan
 * işleri (sayfa hazırlama, site haritası, eski sayfanın arkada yenilenmesi) sunucu yoğunken o tur çalışmaz, sonraya kalır.
 *
 * Ölçü: sys_getloadavg() 1 dakikalık yük ortalaması (yoksa koruma devre dışı). Sınır config app.load_limit
 * (SERVER_LOAD_LIMIT, varsayılan 45 — paylaşımlı sunucunun genel yükü bizden bağımsız hep 17–35 civarı; 0 = kapalı). Bir iş en fazla app.load_max_skip_minutes (varsayılan 30) dakika üst
 * üste atlanır, sonra bir kez çalışır. Atlanan tur panelin günlük raporunda sebebiyle görünür (ortak cron_runs tablosu).
 */
class ServerLoad
{
    /** Testler için sahte yük (null = gerçek ölçüm) */
    public static ?float $fake = null;

    public static function load(): ?float
    {
        if (self::$fake !== null) {
            return self::$fake;
        }
        if (!function_exists('sys_getloadavg')) {
            return null;
        }
        $load = @sys_getloadavg();

        return is_array($load) && isset($load[0]) ? (float) $load[0] : null;
    }

    public static function limit(): float
    {
        return (float) config('app.load_limit', 45);
    }

    /** Sunucu şu an yoğun mu (yalnızca ölçüm, kayıt yok) */
    public static function high(): bool
    {
        $load = self::load();

        return $load !== null && self::limit() > 0 && $load > self::limit();
    }

    /** Zamanlayıcı için: bu görev bu tur atlansın mı (sebebi rapora yazılır; çok uzun atlanan bir kez çalışır) */
    public static function busy(string $task): bool
    {
        $key = 'server-load:skipping:' . $task;
        $store = Cache::store('file');
        if (!self::high()) {
            rescue(fn () => $store->forget($key), null, false);

            return false;
        }
        $since = (int) rescue(fn () => $store->get($key, 0), 0, false);
        $max = max(1, (int) config('app.load_max_skip_minutes', 30)) * 60;
        if ($since && now()->getTimestamp() - $since >= $max) {
            rescue(fn () => $store->forget($key), null, false);

            return false;
        }
        if (!$since) {
            rescue(fn () => $store->put($key, now()->getTimestamp(), 86400), null, false);
        }
        self::note($task);

        return true;
    }

    private static function note(string $task): void
    {
        try {
            if (!Schema::hasTable('cron_runs')) {
                return;
            }
            $now = now();
            $text = Str::limit(sprintf('Sunucu yoğundu (yük %.1f > %s), bu tur atlandı · %s', self::load(), rtrim(rtrim(number_format(self::limit(), 1, '.', ''), '0'), '.'), $now->format('H:i')), 490);
            // panelin raporunda sitenin görevleri "site:" önekiyle
            DB::table('cron_runs')->upsert(
                [['date' => $now->toDateString(), 'task' => 'site:' . $task, 'runs' => 0, 'skipped' => 1, 'failed' => 0, 'first_at' => $now, 'last_at' => $now, 'last_output' => $text]],
                ['date', 'task'],
                ['skipped' => DB::raw('skipped + 1'), 'last_at' => $now, 'last_output' => $text],
            );
        } catch (Throwable) {
            // rapor yazılamadı: atlama yine geçerli
        }
    }
}
