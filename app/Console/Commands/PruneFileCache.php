<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Dosya önbelleğinde (storage/framework/cache/data) süresi DOLMUŞ kayıtları siler. Laravel her dosyanın ilk 10 karakterine
 * bitiş zamanını (unix saniye) yazar; süresi dolan kayıt ancak tekrar okunduğunda silinir. Hazır sayfalar 3 gün tutulduğu için
 * hiç açılmayan adreslerin dosyaları birikiyordu (paylaşımlı sunucuda disk/inode sınırı). Süresi geçmemiş ve süresiz
 * (9999999999) kayıtlara dokunulmaz; okunamayan dosya atlanır. Kilit dosyaları da aynı biçimde yazıldığı için kural aynı.
 */
class PruneFileCache extends Command
{
    protected $signature = 'cache:prune-files {--dry-run : Silmeden sadece say}';

    protected $description = 'Dosya önbelleğinde süresi dolmuş kayıtları siler';

    public function handle(): int
    {
        $dir = (string) config('cache.stores.file.path');
        if ($dir === '' || !is_dir($dir)) {
            $this->info('Dosya önbelleği klasörü yok.');

            return self::SUCCESS;
        }

        $now = time();
        $deleted = 0;
        $bytes = 0;
        $kept = 0;
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getFilename() === '.gitignore') {
                continue;
            }
            $head = @file_get_contents($file->getPathname(), false, null, 0, 10);
            if ($head === false || strlen($head) !== 10 || !ctype_digit($head)) {
                continue; // Laravel'in biçimi değil: dokunma
            }
            if ((int) $head >= $now) {
                $kept++;

                continue;
            }
            $size = $file->getSize();
            if ($this->option('dry-run') || @unlink($file->getPathname())) {
                $deleted++;
                $bytes += $size;
            }
        }

        $this->info(sprintf('%s %d süresi dolmuş kayıt (%.1f MB); %d kayıt duruyor.',
            $this->option('dry-run') ? 'Silinecek:' : 'Silindi:', $deleted, $bytes / 1048576, $kept));

        return self::SUCCESS;
    }
}
