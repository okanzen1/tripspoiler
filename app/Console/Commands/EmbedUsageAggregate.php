<?php

namespace App\Console\Commands;

use App\Support\EmbedUsage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gömülü araç kullanım tamponunu (App\Support\EmbedUsage) veritabanına işler: 10 dakikada bir (routes/console.php).
 *
 *  1. Tampon (buffer.log) işlenecek dosyaya taşınır (processing.log; yeni satırlar yeni tampona yazılmaya devam eder).
 *  2. En fazla MAX_LINES satır okunur, bellekte (gün, site, sayfa, araç, anahtar, dil, tema) başına toplanır,
 *     tek işlemde (transaction) embed_usage_daily ve embed_sites'a eklenir. Okunan yer (processing.offset) işlem bitince yazılır:
 *     komut ikinci kez çalışsa aynı satırları tekrar saymaz; yarıda kalırsa bir sonraki çalışma kaldığı yerden devam eder.
 *  3. Dosya bitince silinir.
 * Tablolar yoksa (panelde migrate yapılmadı) hiçbir şey yazılmaz, tampon saklanır (en fazla 5 MB, eskiler atılır).
 */
class EmbedUsageAggregate extends Command
{
    protected $signature = 'embeds:aggregate';

    protected $description = 'Gömülü araç kullanım tamponunu günlük toplamlara işler';

    public const MAX_LINES = 50000;

    private const CHUNK = 500;

    public function handle(): int
    {
        if (!rescue(fn () => Schema::hasTable('embed_usage_daily') && Schema::hasTable('embed_sites'), false, false)) {
            EmbedUsage::trimBuffer();
            $this->info('Tablolar yok (panelde migrate bekleniyor); tampon saklandı.');

            return self::SUCCESS;
        }

        $dir = EmbedUsage::dir();
        $processing = $dir . '/processing.log';
        $offsetFile = $dir . '/processing.offset';

        if (!is_file($processing)) {
            $buffer = EmbedUsage::bufferPath();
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

        $rows = [];
        $sites = [];
        $lines = 0;
        $skipped = 0;
        $pos = $offset;
        $done = false;
        while (true) {
            if ($lines >= self::MAX_LINES) {
                break;
            }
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
            [$at, $widget, $key, $lang, $theme, $host, $path, $bot] = $hit;
            $date = substr($at, 0, 10);
            $hash = sha1(implode("\x1F", [$host, $path, $widget, $key, $lang, $theme]));
            $id = $date . $hash;
            $row = $rows[$id] ?? ['date' => $date, 'hash' => $hash, 'host' => $host, 'path' => $path, 'widget' => $widget,
                'widget_key' => $key, 'lang' => $lang, 'theme' => $theme, 'views' => 0, 'bot_views' => 0,
                'first_seen_at' => $at, 'last_seen_at' => $at];
            $row[$bot ? 'bot_views' : 'views']++;
            $row['first_seen_at'] = min($row['first_seen_at'], $at);
            $row['last_seen_at'] = max($row['last_seen_at'], $at);
            $rows[$id] = $row;

            if (!$bot) {
                $site = $sites[$host] ?? ['host' => $host, 'first_seen_at' => $at, 'last_seen_at' => $at];
                $site['first_seen_at'] = min($site['first_seen_at'], $at);
                $site['last_seen_at'] = max($site['last_seen_at'], $at);
                $sites[$host] = $site;
            }
        }
        flock($fh, LOCK_UN);
        fclose($fh);

        DB::transaction(function () use ($rows, $sites) {
            foreach (array_chunk(array_values($rows), self::CHUNK) as $chunk) {
                DB::table('embed_usage_daily')->upsert($chunk, ['date', 'hash'], [
                    'views' => DB::raw($this->sum('views')),
                    'bot_views' => DB::raw($this->sum('bot_views')),
                    'last_seen_at' => DB::raw($this->latest('last_seen_at')),
                ]);
            }
            foreach (array_chunk(array_values($sites), self::CHUNK) as $chunk) {
                DB::table('embed_sites')->upsert($chunk, ['host'], ['last_seen_at' => DB::raw($this->latest('last_seen_at'))]);
            }
        });

        if ($done) {
            @unlink($processing);
            @unlink($offsetFile);
        } else {
            @file_put_contents($offsetFile, (string) $pos, LOCK_EX);
        }

        $this->info(sprintf('%d satır işlendi (%d geçersiz), %d günlük satır, %d site.%s', $lines, $skipped, count($rows), count($sites), $done ? '' : ' Kalanı sonraki çalışmada.'));

        return self::SUCCESS;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: string, 7: int}|null */
    private function parse(string $line): ?array
    {
        $hit = json_decode($line, true);
        if (!is_array($hit) || count($hit) !== 8 || !is_string($hit[0]) || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $hit[0])) {
            return null;
        }
        foreach ([1, 3, 4, 5, 6] as $i) {
            if (!is_string($hit[$i]) || $hit[$i] === '') {
                return null;
            }
        }

        return [$hit[0], substr($hit[1], 0, 40), substr((string) $hit[2], 0, 120), substr($hit[3], 0, 10), substr($hit[4], 0, 10),
            substr($hit[5], 0, 190), mb_strcut($hit[6], 0, 255, 'UTF-8'), (int) (bool) $hit[7]];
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
