<?php

namespace App\Console\Commands;

use App\Support\GeoIp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ziyaretlerin hangi ağdan geldiğini yazar (visits.asn, visits.network): ev interneti mi, Amazon sunucusu mu.
 * Panel buna bakıp robotları ayırır (panel: App\Services\VisitJudge). İstek sırasında değil, 5 dakikada bir toplu yapılır.
 * Sütunlar panelin migration'ı ile gelir; yoksa hiçbir şey yapmaz.
 */
class VisitsNetwork extends Command
{
    protected $signature = 'visits:network {--limit=1000}';

    protected $description = 'Ziyaretlerin geldiği ağı (ASN) yazar; panel robotları bununla ayırır';

    public function handle(): int
    {
        if (!Schema::hasColumn('visits', 'judged_at')) {
            return self::SUCCESS;
        }
        // Ağ veritabanı yoksa bir kez indir (olmazsa ertesi gün yeniden dener)
        if (!is_file(storage_path(GeoIp::ASN_PATH)) && Cache::add('geoip:asn-download', 1, now()->addDay())) {
            $this->call('geoip:update', ['--asn' => true]);
        }

        $done = 0;
        foreach (DB::table('visits')->whereNull('asn')->whereNotNull('ip')->orderByDesc('id')->limit((int) $this->option('limit'))->get(['id', 'ip']) as $visit) {
            $network = GeoIp::network(rescue(fn () => Crypt::decryptString($visit->ip), null, false));
            if ($network === null) {
                return self::SUCCESS; // veritabanı yok
            }
            // judged_at boşalır: panel bu ziyarete yeniden bakar
            DB::table('visits')->where('id', $visit->id)->update($network + ['judged_at' => null]);
            $done++;
        }
        $this->info("{$done} ziyaretin ağı yazıldı.");

        return self::SUCCESS;
    }
}
