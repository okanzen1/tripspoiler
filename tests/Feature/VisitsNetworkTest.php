<?php

namespace Tests\Feature;

use App\Support\GeoIp;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use MaxMind\Db\Reader;
use Tests\TestCase;

/** Ziyaretin ağı yazılır ve panelin yeniden bakması istenir; panel sütunları ya da veritabanı yokken hiçbir şey bozulmaz */
class VisitsNetworkTest extends TestCase
{
    protected function tearDown(): void
    {
        (new \ReflectionProperty(GeoIp::class, 'asnReader'))->setValue(null, null);
        parent::tearDown();
    }

    private function table(bool $withColumns): void
    {
        Schema::create('visits', function (Blueprint $t) use ($withColumns) {
            $t->id();
            $t->text('ip')->nullable();
            if ($withColumns) {
                $t->unsignedBigInteger('asn')->nullable();
                $t->string('network')->nullable();
                $t->timestamp('judged_at')->nullable();
            }
        });
    }

    public function test_does_nothing_before_the_panel_migration(): void
    {
        Http::fake();
        $this->table(false);
        $this->artisan('visits:network')->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_a_failed_download_is_harmless_and_not_repeated(): void
    {
        if (is_file(storage_path(GeoIp::ASN_PATH))) {
            $this->markTestSkipped('Ağ veritabanı zaten var');
        }
        Cache::flush();
        Http::fake(['*' => Http::response('', 404)]);
        $this->table(true);
        DB::table('visits')->insert(['ip' => Crypt::encryptString('35.91.219.62')]);
        $this->artisan('visits:network')->assertSuccessful();
        $this->artisan('visits:network')->assertSuccessful();
        Http::assertSentCount(2); // bu ay + geçen ay, yalnızca bir kez
        $this->assertNull(DB::table('visits')->value('asn'));
    }

    public function test_writes_network_and_asks_for_a_new_verdict(): void
    {
        $reader = $this->createMock(Reader::class);
        $reader->method('get')->willReturnCallback(fn ($ip) => $ip === '35.91.219.62'
            ? ['autonomous_system_number' => 16509, 'autonomous_system_organization' => 'Amazon.com, Inc.'] : null);
        (new \ReflectionProperty(GeoIp::class, 'asnReader'))->setValue(null, $reader);
        Http::fake();
        Cache::put('geoip:asn-download', 1, 60);
        $this->table(true);
        foreach (['35.91.219.62', '203.0.113.9'] as $ip) {
            DB::table('visits')->insert(['ip' => Crypt::encryptString($ip), 'judged_at' => now()]);
        }

        $this->artisan('visits:network')->assertSuccessful();

        [$amazon, $unknown] = DB::table('visits')->orderBy('id')->get()->all();
        $this->assertSame([16509, 'Amazon.com, Inc.', null], [(int) $amazon->asn, $amazon->network, $amazon->judged_at]);
        $this->assertSame([0, null], [(int) $unknown->asn, $unknown->network]); // bilinmeyen her seferinde yeniden denenmez
    }
}
