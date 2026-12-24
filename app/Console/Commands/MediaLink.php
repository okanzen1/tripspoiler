<?php

namespace App\Console\Commands;

use App\Support\MainDomainMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Resimleri ana alan adından vermek için bağlantıyı kurar ve doğrular (ayrıntı: App\Support\MainDomainMedia).
 * Her çalışmada güvenli ve tekrarlanabilir: bağlantı varsa dokunmaz, hiçbir dosya/klasör silmez; doğrulama başarısızsa
 * site panel adreslerinde kalır. Zamanlayıcı: saatte bir (routes/console.php); internetten doğrulama günde bir.
 */
class MediaLink extends Command
{
    protected $signature = 'media:link {--force : Doğrulamayı süresini beklemeden şimdi yap}';

    protected $description = 'Resimleri tripspoiler.com/media adresinden vermek için panelin resim klasörüne bağlantı kurar ve doğrular';

    public function handle(): int
    {
        $wasActive = MainDomainMedia::validFlag() !== null;

        $tried = [];
        // Kurulu bağlantı geçerli bir resim klasörünü gösteriyorsa onu kullan (veritabanı anlık yanıt vermese de site bozulmasın)
        $link = MainDomainMedia::linkPath();
        $current = is_link($link) ? realpath($link) : false;
        $found = $current !== false && MainDomainMedia::validRoot($current) !== null
            ? ['path' => $current, 'source' => 'kurulu bağlantı']
            : MainDomainMedia::discover($tried);
        if ($found === null) {
            $this->error('Panelin resim klasörü bulunamadı. Denenenler:');
            foreach (array_keys($tried) as $line) {
                $this->line('  - ' . $line);
            }
            $this->line(self::notFoundHelp());

            return $this->giveUp($wasActive, 'Panelin resim klasörü bulunamadı');
        }
        $root = $found['path'];
        $this->line('Resim klasörü (' . $found['source'] . '): ' . $root);

        $root = $this->ensureLink($root);
        if ($root === null) {
            return $this->giveUp($wasActive, 'public/media bağlantısı kurulamadı');
        }

        $flag = MainDomainMedia::validFlag();
        if (!$this->option('force') && $flag !== null && $flag['root'] === $root && $flag['verified_at'] >= now()->getTimestamp() - MainDomainMedia::REVERIFY_AFTER) {
            $this->info('Resimler ana alan adından veriliyor (doğrulama taze): ' . MainDomainMedia::targetUrl());

            return self::SUCCESS;
        }

        $sample = MainDomainMedia::sample($root);
        if ($sample === null) {
            $this->error('Doğrulama için resim bulunamadı.');

            return $this->giveUp($wasActive, 'Doğrulama için resim yok');
        }

        $url = MainDomainMedia::targetUrl() . '/' . implode('/', array_map('rawurlencode', explode('/', $sample)));
        $problem = $this->verify($url, $root . '/' . $sample);
        if ($problem !== null && $wasActive && $this->transient) {
            // Daha önce doğrulanmıştı, şimdi yalnızca bağlantı sorunu / sunucu meşgul (5xx): işaret en fazla 3 gün geçerli kalır,
            // her saat yeniden denenir. Kesin yanlış cevapta (404, resim değil, farklı dosya) hemen panel adreslerine dönülür.
            $this->warn('Doğrulama şu an yapılamadı (' . $problem . '); önceki doğrulama geçerli, bir sonraki çalışmada yeniden denenir.');

            return self::SUCCESS;
        }
        if ($problem !== null) {
            $this->error('Doğrulama başarısız (' . $url . '): ' . $problem);
            $this->line('Site resimleri panel adresinden vermeye devam ediyor; bir sonraki çalışmada yeniden denenir.');

            return $this->giveUp($wasActive, 'Doğrulama başarısız: ' . $problem);
        }

        MainDomainMedia::writeFlag($root, $sample);
        if (!$wasActive) {
            $this->refreshPages();
            Log::info('media:link: resimler artık ana alan adından veriliyor', ['url' => MainDomainMedia::targetUrl()]);
        }
        $this->info('Doğrulandı: resimler ana alan adından veriliyor: ' . MainDomainMedia::targetUrl());

        return self::SUCCESS;
    }

    /**
     * public/media bağlantısını kurar (yoksa). Bağlantının gösterdiği gerçek klasörü ya da (kurulamazsa) null döndürür.
     * Asla gerçek dosya/klasör silinmez; yalnızca hedefi yok olmuş bir bağlantı (içinde veri olmayan) yenilenir.
     */
    private function ensureLink(string $root): ?string
    {
        $link = MainDomainMedia::linkPath();

        if (is_link($link)) {
            $current = realpath($link);
            if ($current === $root) {
                $this->line('Bağlantı zaten var: public/media → ' . $root);

                return $root;
            }
            if ($current !== false) {
                // Başka bir klasöre bağlı: elle kurulmuş olabilir. Geçerli bir resim klasörüyse onu kullan, değilse dokunma
                if (MainDomainMedia::validRoot($current) !== null) {
                    $this->warn('public/media başka bir resim klasörüne bağlı, dokunulmadı: ' . $current);

                    return $current;
                }
                $this->error('public/media beklenmeyen bir klasöre bağlı, dokunulmadı: ' . $current);

                return null;
            }
            // Hedefi yok olmuş bağlantı (ör. panel taşındı): yalnızca bağlantının kendisi kaldırılır, veri silinmez
            if (!function_exists('unlink') || !@unlink($link)) {
                $this->error('Kırık public/media bağlantısı kaldırılamadı.');

                return null;
            }
            $this->warn('Kırık public/media bağlantısı yenileniyor.');
        } elseif (file_exists($link)) {
            $this->error('public/media zaten gerçek bir dosya/klasör; güvenlik için dokunulmadı. Bağlantı kurulmadı.');

            return null;
        }

        // Hostinger gibi paylaşımlı sunucularda symlink() PHP'de kapalı olabilir (disable_functions): çağırmak
        // "undefined function" hatasıyla komutu çökertir; kapalıysa elle kurma adımı yazılır, resimler panel adresinde kalır
        if (!function_exists('symlink') || !@symlink($root, $link) || realpath($link) !== $root) {
            $this->error('public/media bağlantısı kurulamadı (sunucu izin vermedi).');
            $this->line(self::symlinkHelp($root, $link));

            return null;
        }
        $this->info('Bağlantı kuruldu: public/media → ' . $root);

        return $root;
    }

    /** Son doğrulamadaki sorun geçici miydi (bağlantı hatası, 5xx) */
    private bool $transient = false;

    /** Resim gerçekten ana alan adından iniyor mu? Sorun yoksa null, varsa kısa açıklama */
    private function verify(string $url, string $localFile): ?string
    {
        $this->transient = true;
        try {
            $response = Http::timeout(20)->connectTimeout(10)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(['User-Agent' => 'TripSpoiler media check'])
                ->get($url);
        } catch (\Throwable $e) {
            return 'bağlantı hatası: ' . $e->getMessage();
        }
        if ($response->serverError()) {
            return 'HTTP ' . $response->status();
        }
        $this->transient = false;
        if ($response->status() !== 200) {
            return 'HTTP ' . $response->status();
        }
        $type = strtolower((string) $response->header('Content-Type'));
        if (!str_starts_with($type, 'image/')) {
            return 'resim değil (Content-Type: ' . ($type ?: 'yok') . ')';
        }
        if (sha1($response->body()) !== sha1_file($localFile)) {
            return 'inen dosya klasördekiyle aynı değil';
        }

        return null;
    }

    private function giveUp(bool $wasActive, string $reason): int
    {
        if (MainDomainMedia::removeFlag() || $wasActive) {
            // Az önce ana alan adı kullanılıyordu: hazır sayfalar panel adresleriyle yeniden hazırlansın
            $this->refreshPages();
            Log::warning('media:link: resimler panel adresine döndü', ['reason' => $reason]);
        }

        return self::FAILURE;
    }

    /** Sitenin hazır sayfalarını eskit (PageCache, page_cache_version): resim adresleri hemen değişsin */
    private function refreshPages(): void
    {
        MainDomainMedia::touchPageCache();
    }

    /** Klasör bulunamayınca sahibine verilecek tek adımlık talimat */
    public static function notFoundHelp(): string
    {
        $admin = MainDomainMedia::adminHosts()[0] ?? 'admin.tripspoiler.com';

        return "\nNE YAPMALI (tek adım):\n"
            . "1) Önce panelin ({$admin}) son güncellemesi sunucuya çekilmiş mi bakın; çekildiyse en geç 1-2 saat içinde kendiliğinden bulunur.\n"
            . "2) Hâlâ bulunamıyorsa: hPanel › Dosya Yöneticisi'nde {$admin} sitesinin klasörünü açın, storage › app › public › media\n"
            . "   klasörüne girin, üstte görünen tam yolu kopyalayın ve SİTENİN (tripspoiler.com) .env dosyasının sonuna şu satırı ekleyin:\n"
            . "   MEDIA_ROOT=<kopyaladığınız yol>    (örnek: MEDIA_ROOT=/home/u123456789/domains/{$admin}/public_html/storage/app/public/media)\n"
            . "Bu satır yalnızca klasörün yerini söyler; resimler yine panel adresinden çalışmaya devam eder, doğrulanınca ana adrese geçer.";
    }

    /** Sunucu PHP'nin bağlantı kurmasına izin vermezse: hPanel'de bir kerelik zamanlanmış görev */
    public static function symlinkHelp(string $root, string $link): string
    {
        // escapeshellarg da sunucuda kapalı olabilir: tırnaklama elle
        $q = fn (string $s) => "'" . str_replace("'", "'\\''", $s) . "'";

        return "\nNE YAPMALI (tek adım): SSH'de ya da hPanel › Gelişmiş › Cron Jobs › \"Özel\" ile (her dakika; bir saat sonra silin) şu komutu çalıştırın\n"
            . "(bağlantı varsa hiçbir şey yapmaz):\n"
            . '   [ -e ' . $q($link) . ' ] || [ -L ' . $q($link) . ' ] || ln -s ' . $q($root) . ' ' . $q($link);
    }

}
