<?php

namespace Tests\Feature;

use App\Models\ActivityImage;
use App\Support\MainDomainMedia;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Resimler ana alan adından (App\Support\MainDomainMedia, php artisan media:link): sahte Hostinger klasör düzenleriyle
 * klasör bulma, bağlantının güvenli/tekrarlanabilir kurulması, internetten doğrulama ve resim adreslerinin geçişi.
 */
class MainDomainMediaTest extends TestCase
{
    private const IMAGE = 'activities/2026/12/hagia-sophia-istanbul-k3x9p2ab.webp';

    public string $tmp;

    /** Sahte sunucu: …/domains/tripspoiler.com/public_html (site) */
    private string $site;

    /** Sahte panel resim klasörü: …/domains/admin.tripspoiler.com/public_html/storage/app/public/media */
    private string $adminMedia;

    protected function setUp(): void
    {
        parent::setUp();
        MainDomainMedia::forget();

        $this->tmp = realpath(sys_get_temp_dir()) . '/ts-media-' . uniqid();
        $this->site = $this->tmp . '/home/u1/domains/tripspoiler.com/public_html';
        $this->adminMedia = $this->tmp . '/home/u1/domains/admin.tripspoiler.com/public_html/storage/app/public/media';
        File::ensureDirectoryExists($this->site . '/public');
        File::ensureDirectoryExists($this->site . '/storage/app/public/media');
        $this->putImage($this->adminMedia);

        $this->app->setBasePath($this->site);
        config([
            'app.url' => 'https://tripspoiler.com',
            'app.admin_url' => 'https://admin.tripspoiler.com',
            'filesystems.disks.media.root' => $this->site . '/storage/app/public/media', // .env'de MEDIA_ROOT yok: sitenin kendi boş klasörü
            'filesystems.disks.media.url' => 'https://admin.tripspoiler.com/storage/media',
        ]);
        app('filesystem')->forgetDisk('media');

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('activity_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('activity_id')->nullable();
            $t->string('path')->nullable();
        });
        DB::table('activity_images')->insert(['activity_id' => 1, 'path' => self::IMAGE]);
    }

    protected function tearDown(): void
    {
        MainDomainMedia::forget();
        File::deleteDirectory($this->tmp);
        parent::tearDown();
    }

    private function putImage(string $media, string $bytes = 'RIFF-fake-webp'): void
    {
        File::ensureDirectoryExists(dirname($media . '/' . self::IMAGE));
        file_put_contents($media . '/' . self::IMAGE, $bytes);
    }

    private function fakeOk(): void
    {
        Http::fake(['https://tripspoiler.com/media/*' => Http::response('RIFF-fake-webp', 200, ['Content-Type' => 'image/webp'])]);
    }

    public function link(): string
    {
        return $this->site . '/public/media';
    }

    // ---- Klasörü bulma ----

    public function test_discovers_hostinger_subdomain_folder_next_to_site(): void
    {
        $found = MainDomainMedia::discover();

        $this->assertSame(['path' => $this->adminMedia, 'source' => 'bilinen klasör düzeni'], $found);
    }

    public function test_discovers_subdomain_folder_inside_site_folder(): void
    {
        File::deleteDirectory($this->tmp . '/home/u1/domains/admin.tripspoiler.com');
        $nested = $this->site . '/admin/storage/app/public/media';
        $this->putImage($nested);

        $this->assertSame($nested, MainDomainMedia::discover()['path']);
    }

    public function test_panel_reported_path_wins_over_probing(): void
    {
        $custom = $this->tmp . '/elsewhere/media';
        $this->putImage($custom);
        DB::table('settings')->insert(['key' => 'media_disk_root', 'value' => $custom]);

        $this->assertSame(['path' => $custom, 'source' => 'panelin bildirdiği yol'], MainDomainMedia::discover());
    }

    public function test_env_media_root_wins_when_valid(): void
    {
        $custom = $this->tmp . '/env/media';
        $this->putImage($custom);
        config(['filesystems.disks.media.root' => $custom]);

        $this->assertSame(['path' => $custom, 'source' => '.env MEDIA_ROOT'], MainDomainMedia::discover());
    }

    public function test_rejects_unexpected_folders(): void
    {
        // Yıl klasörü yok
        File::ensureDirectoryExists($this->tmp . '/empty/media/activities');
        $this->assertNull(MainDomainMedia::validRoot($this->tmp . '/empty/media'));

        // Başka bir sitenin resim klasörü: yapısı aynı ama veritabanındaki resimler yok
        File::ensureDirectoryExists($this->tmp . '/other/media/activities/2026');
        file_put_contents($this->tmp . '/other/media/activities/2026/x.webp', 'x');
        $this->assertNull(MainDomainMedia::validRoot($this->tmp . '/other/media'));

        // Sitenin kendi storage klasörü (dolu olsa bile) ve sitenin üst klasörü
        $this->putImage($this->site . '/storage/app/public/media');
        $this->assertNull(MainDomainMedia::validRoot($this->site . '/storage/app/public/media'));
        $this->putImage($this->tmp . '/home/u1/domains');
        $this->assertNull(MainDomainMedia::validRoot($this->tmp . '/home/u1/domains'));

        // Olmayan yol, kök
        $this->assertNull(MainDomainMedia::validRoot($this->tmp . '/yok'));
        $this->assertNull(MainDomainMedia::validRoot('/'));

        // Doğrusu kabul edilir
        $this->assertSame($this->adminMedia, MainDomainMedia::validRoot($this->adminMedia));
    }

    public function test_not_found_prints_owner_instruction_and_changes_nothing(): void
    {
        File::deleteDirectory($this->tmp . '/home/u1/domains/admin.tripspoiler.com');
        Http::fake();

        $this->artisan('media:link')
            ->expectsOutputToContain('Panelin resim klasörü bulunamadı')
            ->expectsOutputToContain('MEDIA_ROOT=')
            ->assertFailed();

        $this->assertFalse(is_link($this->link()) || file_exists($this->link()));
        $this->assertFileDoesNotExist(MainDomainMedia::flagPath());
        Http::assertNothingSent();
    }

    // ---- Bağlantı (symlink) ----

    public function test_creates_link_once_and_is_idempotent(): void
    {
        $this->fakeOk();

        $this->artisan('media:link')->assertSuccessful();
        $this->assertTrue(is_link($this->link()));
        $this->assertSame($this->adminMedia, readlink($this->link()));
        $this->assertFileExists($this->link() . '/' . self::IMAGE);

        $this->artisan('media:link')->expectsOutputToContain('Bağlantı zaten var')->assertSuccessful();
        $this->artisan('media:link', ['--force' => true])->assertSuccessful();
        $this->assertSame($this->adminMedia, readlink($this->link()));
        $this->assertFileExists($this->adminMedia . '/' . self::IMAGE); // hiçbir şey silinmedi
    }

    public function test_never_touches_a_real_media_folder(): void
    {
        File::ensureDirectoryExists($this->link());
        file_put_contents($this->link() . '/keep.txt', 'veri');
        Http::fake();

        $this->artisan('media:link')->assertFailed();

        $this->assertFalse(is_link($this->link()));
        $this->assertFileExists($this->link() . '/keep.txt');
        $this->assertFileDoesNotExist(MainDomainMedia::flagPath());
        Http::assertNothingSent();
    }

    public function test_keeps_existing_link_to_another_valid_folder_and_refuses_unexpected_one(): void
    {
        $manual = $this->tmp . '/manual/media';
        $this->putImage($manual);
        symlink($manual, $this->link());
        $this->fakeOk();

        $this->artisan('media:link')->assertSuccessful();
        $this->assertSame($manual, readlink($this->link()));

        // Resim klasörü olmayan bir yere bağlı: dokunulmaz, ana alan adı kullanılmaz
        unlink($this->link());
        File::ensureDirectoryExists($this->tmp . '/random');
        symlink($this->tmp . '/random', $this->link());
        $this->artisan('media:link')->expectsOutputToContain('beklenmeyen')->assertFailed();
        $this->assertSame($this->tmp . '/random', readlink($this->link()));
        $this->assertNull(MainDomainMedia::baseUrl());
    }

    public function test_replaces_only_a_broken_link(): void
    {
        symlink($this->tmp . '/gone', $this->link());
        $this->fakeOk();

        $this->artisan('media:link')->assertSuccessful();

        $this->assertSame($this->adminMedia, readlink($this->link()));
    }

    // ---- Doğrulama ve adreslerin geçişi ----

    public function test_verified_link_switches_all_image_urls_to_main_domain(): void
    {
        $this->fakeOk();
        $this->assertSame('https://admin.tripspoiler.com/storage/media/' . self::IMAGE, ActivityImage::mediaUrl(self::IMAGE));

        $this->artisan('media:link')->expectsOutputToContain('Doğrulandı')->assertSuccessful();

        Http::assertSent(fn ($request) => $request->url() === 'https://tripspoiler.com/media/' . self::IMAGE);
        MainDomainMedia::apply(); // yeni istekte AppServiceProvider bunu yapar
        $this->assertSame('https://tripspoiler.com/media/' . self::IMAGE, ActivityImage::mediaUrl(self::IMAGE));
        $this->assertSame('https://tripspoiler.com/media/activities/2026/12/a-sm.webp', ActivityImage::mediaUrl('activities/2026/12/a.webp', 'sm'));
        $this->assertSame('https://tripspoiler.com/media/social/x.webp', Storage::disk('media')->url('social/x.webp'));
        $this->assertNotNull(DB::table('settings')->where('key', 'page_cache_version')->value('value')); // hazır sayfalar yenilenir
    }

    /** @return array<string, array{int, string, string}> */
    public static function failingResponses(): array
    {
        return [
            '404' => [404, 'Not found', 'text/html'],
            'html sayfası' => [200, '<html>', 'text/html; charset=utf-8'],
            'başka dosya' => [200, 'baska-resim', 'image/webp'],
            'yönlendirme' => [301, '', 'text/html'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failingResponses')]
    public function test_failed_verification_keeps_admin_urls(int $status, string $body, string $type): void
    {
        Http::fake(['*' => Http::response($body, $status, ['Content-Type' => $type])]);

        $this->artisan('media:link')->expectsOutputToContain('Doğrulama başarısız')->assertFailed();

        $this->assertTrue(is_link($this->link())); // bağlantı kalır (zararsız), adresler değişmez
        $this->assertFileDoesNotExist(MainDomainMedia::flagPath());
        MainDomainMedia::apply();
        $this->assertSame('https://admin.tripspoiler.com/storage/media/' . self::IMAGE, ActivityImage::mediaUrl(self::IMAGE));
    }

    public function test_connection_error_keeps_admin_urls(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));

        $this->artisan('media:link')->assertFailed();

        $this->assertNull(MainDomainMedia::baseUrl());
    }

    public function test_reverifies_daily_and_falls_back_when_it_breaks(): void
    {
        $ok = true; // sunucunun o anki cevabı
        Http::fake(function () use (&$ok) {
            return $ok ? Http::response('RIFF-fake-webp', 200, ['Content-Type' => 'image/webp']) : Http::response('', 404);
        });
        $this->artisan('media:link')->assertSuccessful();
        $this->assertSame('https://tripspoiler.com/media', MainDomainMedia::baseUrl());
        Http::assertSentCount(1);

        // Saatlik çalışma: doğrulama tazeyse internete gidilmez
        $this->travel(5)->hours();
        $this->artisan('media:link')->expectsOutputToContain('doğrulama taze')->assertSuccessful();
        Http::assertSentCount(1);

        // 21 saat sonra yeniden doğrulanır; artık 404 dönüyorsa işaret kalkar, panel adreslerine dönülür
        DB::table('settings')->where('key', 'page_cache_version')->delete();
        $this->travel(16)->hours();
        $ok = false;
        $this->artisan('media:link')->assertFailed();
        Http::assertSentCount(2);
        $this->assertFileDoesNotExist(MainDomainMedia::flagPath());
        $this->assertNull(MainDomainMedia::baseUrl());
        $this->assertNotNull(DB::table('settings')->where('key', 'page_cache_version')->value('value')); // hazır sayfalar yenilenir

        // Sunucu düzelince bir sonraki saatte yeniden ana alan adına geçilir
        $ok = true;
        $this->artisan('media:link')->assertSuccessful();
        $this->assertSame('https://tripspoiler.com/media', MainDomainMedia::baseUrl());
    }

    public function test_temporary_outage_on_reverify_keeps_verified_flag_until_it_expires(): void
    {
        $this->fakeOk();
        $this->artisan('media:link')->assertSuccessful();

        $this->travel(21)->hours();
        Http::swap(new \Illuminate\Http\Client\Factory); // önceki sahte cevapları unut
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        $this->artisan('media:link')->expectsOutputToContain('yeniden denenir')->assertSuccessful();
        MainDomainMedia::forget();
        $this->assertSame('https://tripspoiler.com/media', MainDomainMedia::baseUrl());

        // İlk kurulumda (önceden doğrulanmamış) aynı hata ana alan adına geçirmez
        MainDomainMedia::removeFlag();
        $this->artisan('media:link')->assertFailed();
        $this->assertNull(MainDomainMedia::baseUrl());
    }

    /** @return array<string, array{\Closure}> */
    public static function staleFlags(): array
    {
        return [
            'sitenin adresi değişti' => [fn () => config(['app.url' => 'http://localhost:8002'])],
            '3 günden uzun doğrulanmadı' => [fn (self $t) => $t->travel(4)->days()],
            'bağlantı silindi' => [fn (self $t) => unlink($t->link())],
            'bağlantı başka klasöre çevrildi' => [function (self $t) {
                unlink($t->link());
                symlink($t->tmp, $t->link());
            }],
            'bozuk işaret dosyası' => [fn () => file_put_contents(MainDomainMedia::flagPath(), '{bozuk')],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('staleFlags')]
    public function test_stale_flag_falls_back_to_admin_urls_at_once(\Closure $break): void
    {
        $this->fakeOk();
        $this->artisan('media:link')->assertSuccessful();
        $this->assertStringStartsWith($this->site . '/storage/', MainDomainMedia::flagPath()); // test sahte klasörde çalışıyor
        MainDomainMedia::forget();
        $this->assertSame('https://tripspoiler.com/media', MainDomainMedia::baseUrl());
        DB::table('settings')->where('key', 'page_cache_version')->delete();

        $break($this);

        // Bir sonraki istek (komutun saatlik çalışmasını beklemeden): panel adresleri, hazır sayfalar yenilenir
        MainDomainMedia::forget();
        $this->assertNull(MainDomainMedia::baseUrl());
        $this->assertFileDoesNotExist(MainDomainMedia::flagPath());
        $this->assertNotNull(DB::table('settings')->where('key', 'page_cache_version')->value('value'));
        config(['filesystems.disks.media.url' => 'https://admin.tripspoiler.com/storage/media']);
        MainDomainMedia::apply();
        app('filesystem')->forgetDisk('media');
        $this->assertSame('https://admin.tripspoiler.com/storage/media/' . self::IMAGE, ActivityImage::mediaUrl(self::IMAGE));
    }
}
