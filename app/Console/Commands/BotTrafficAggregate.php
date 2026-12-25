<?php

namespace App\Console\Commands;

use App\Support\BotTraffic;
use App\Support\BotVerifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Robot ziyaretleri tamponunu (App\Support\BotTraffic) veritabanına işler: 10 dakikada bir (routes/console.php).
 *
 *  1. Tampon (buffer.log) işlenecek dosyaya taşınır (processing.log; yeni satırlar yeni tampona yazılmaya devam eder).
 *  2. En fazla MAX_LINES satır okunur, bellekte toplanır, tek işlemde (transaction) yazılır:
 *       bot_hits        gün + bot + adres: istek, 2xx/3xx/4xx/5xx, toplam ms, önbellekten verilen, doğrulandı / sahte, son görülme
 *       bot_hits_hourly saat + bot: istek (panelde saat saat grafik)
 *       ai_crawler_hits yapay zekâ botlarının başarılı okumaları (panel › Analitik › Yapay zekâ; eskiden istek sırasında yazılırdı)
 *     Googlebot / Bingbot IP'leri burada DNS'ten doğrulanır (App\Support\BotVerifier); IP veritabanına yazılmaz.
 *     Okunan yer (processing.offset) işlem bitince yazılır: komut ikinci kez çalışsa aynı satırları tekrar saymaz.
 *  3. Dosya bitince silinir.
 * Tablolar yoksa (panelde migrate yapılmadı) hiçbir şey yazılmaz, tampon saklanır (en fazla 5 MB, eskiler atılır).
 */
class BotTrafficAggregate extends Command
{
    protected $signature = 'bots:aggregate';

    protected $description = 'Robot ziyaretleri tamponunu günlük / saatlik toplamlara işler';

    public const MAX_LINES = 50000;

    private const CHUNK = 500;

    public function handle(BotVerifier $verifier): int
    {
        if (!rescue(fn () => Schema::hasTable('bot_hits') && Schema::hasTable('bot_hits_hourly') && Schema::hasTable('ai_crawler_hits'), false, false)) {
            BotTraffic::trimBuffer();
            $this->info('Tablolar yok (panelde migrate bekleniyor); tampon saklandı.');

            return self::SUCCESS;
        }

        $dir = BotTraffic::dir();
        $processing = $dir . '/processing.log';
        $offsetFile = $dir . '/processing.offset';

        if (!is_file($processing)) {
            $buffer = BotTraffic::bufferPath();
            if (!is_file($buffer) || (int) @filesize($buffer) === 0) {
                $this->info('İşlenecek satır yok.');

                return self::SUCCESS;
            }
            if (!@rename($buffer, $processing)) {
                $this->error('Tampon taşınamadı.');

                return self::FAILURE;
            }
            @unlink($offsetFile);
            // Taşımadan hemen önce dosyayı açmış bir istek satırını bitirsin
            usleep(200_000);
        }

        $fh = @fopen($processing, 'r');
        if (!$fh) {
            $this->error('İşlenecek dosya açılamadı.');

            return self::FAILURE;
        }
        flock($fh, LOCK_SH);
        $offset = max(0, (int) @file_get_contents($offsetFile));
        fseek($fh, $offset);

        $daily = [];
        $hourly = [];
        $ai = [];
        $lines = 0;
        $skipped = 0;
        $pos = $offset;
        $done = false;
        while ($lines < self::MAX_LINES) {
            $line = fgets($fh);
            if ($line === false) {
                $done = true;

                break;
            }
            $pos += strlen($line);
            $lines++;
            $hit = $this->parse($line);
            if ($hit === null) {
                $skipped++;

                continue;
            }
            [$at, $bot, $family, $path, $status, $ms, $cache, $aiName, $page, $ip] = $hit;
            $date = substr($at, 0, 10);

            if ($page) {
                $id = $date . "\x1F" . $bot . "\x1F" . $path;
                $row = $daily[$id] ?? ['date' => $date, 'bot' => $bot, 'family' => $family, 'path' => $path, 'hits' => 0,
                    's2xx' => 0, 's3xx' => 0, 's4xx' => 0, 's5xx' => 0, 'ms_sum' => 0, 'cache_hits' => 0,
                    'verified' => 0, 'fake' => 0, 'last_at' => $at];
                $row['hits']++;
                $row['s' . min(5, max(2, intdiv($status, 100))) . 'xx']++;
                $row['ms_sum'] += $ms;
                $row['cache_hits'] += $cache === 'hit' ? 1 : 0;
                if (isset(BotTraffic::VERIFY[$bot]) && ($check = $verifier->check(BotTraffic::VERIFY[$bot], $ip)) !== null) {
                    $row[$check]++;
                }
                $row['last_at'] = max($row['last_at'], $at);
                $daily[$id] = $row;

                $hour = substr($at, 0, 13) . ':00:00';
                $hid = $hour . "\x1F" . $bot;
                $hourly[$hid] ??= ['hour' => $hour, 'bot' => $bot, 'family' => $family, 'hits' => 0];
                $hourly[$hid]['hits']++;
            }

            if ($aiName !== null && $status < 400) {
                $aid = $date . "\x1F" . $aiName . "\x1F" . $path;
                $ai[$aid] ??= ['date' => $date, 'bot' => $aiName, 'path' => $path, 'hits' => 0, 'last_at' => $at];
                $ai[$aid]['hits']++;
                $ai[$aid]['last_at'] = max($ai[$aid]['last_at'], $at);
            }
        }
        flock($fh, LOCK_UN);
        fclose($fh);

        DB::transaction(function () use ($daily, $hourly, $ai) {
            $sum = fn (array $columns) => collect($columns)->mapWithKeys(fn ($c) => [$c => DB::raw($this->sum($c))])->all();
            foreach (array_chunk(array_values($daily), self::CHUNK) as $chunk) {
                DB::table('bot_hits')->upsert($chunk, ['date', 'bot', 'path'],
                    $sum(['hits', 's2xx', 's3xx', 's4xx', 's5xx', 'ms_sum', 'cache_hits', 'verified', 'fake']) + ['last_at' => DB::raw($this->latest('last_at'))]);
            }
            foreach (array_chunk(array_values($hourly), self::CHUNK) as $chunk) {
                DB::table('bot_hits_hourly')->upsert($chunk, ['hour', 'bot'], $sum(['hits']));
            }
            foreach (array_chunk(array_values($ai), self::CHUNK) as $chunk) {
                DB::table('ai_crawler_hits')->upsert($chunk, ['date', 'bot', 'path'], $sum(['hits']) + ['last_at' => DB::raw($this->latest('last_at'))]);
            }
        });

        if ($done) {
            @unlink($processing);
            @unlink($offsetFile);
        } else {
            @file_put_contents($offsetFile, (string) $pos, LOCK_EX);
        }

        $this->info(sprintf('%d satır işlendi (%d geçersiz), %d günlük satır, %d yapay zekâ satırı.%s', $lines, $skipped, count($daily), count($ai), $done ? '' : ' Kalanı sonraki çalışmada.'));

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string, 4: int, 5: int, 6: string, 7: ?string, 8: bool, 9: ?string}|null */
    private function parse(string $line): ?array
    {
        $hit = json_decode($line, true);
        if (!is_array($hit) || count($hit) !== 10 || !is_string($hit[0]) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $hit[0])) {
            return null;
        }
        if (!is_string($hit[1]) || $hit[1] === '' || !is_string($hit[3]) || $hit[3] === '' || !is_int($hit[4]) || !is_int($hit[5])) {
            return null;
        }
        $family = in_array($hit[2], BotTraffic::FAMILIES, true) ? $hit[2] : 'other';

        return [$hit[0], mb_substr($hit[1], 0, 40), $family, mb_strcut($hit[3], 0, 255, 'UTF-8'), $hit[4], max(0, $hit[5]),
            in_array($hit[6], ['hit', 'miss'], true) ? $hit[6] : '-', is_string($hit[7]) && $hit[7] !== '' ? mb_substr($hit[7], 0, 40) : null,
            (bool) $hit[8], is_string($hit[9]) ? $hit[9] : null];
    }

    private function sum(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "{$column} + excluded.{$column}" : "{$column} + VALUES({$column})";
    }

    private function latest(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "max({$column}, excluded.{$column})" : "GREATEST({$column}, VALUES({$column}))";
    }
}
