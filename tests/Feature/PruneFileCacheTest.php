<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PruneFileCacheTest extends TestCase
{
    public function test_only_expired_file_cache_entries_are_deleted(): void
    {
        $dir = sys_get_temp_dir() . '/ts-prune-' . uniqid();
        config(['cache.stores.file.path' => $dir]);
        Cache::forgetDriver('file');
        $store = Cache::store('file');

        $store->put('fresh', 'a', 3600);
        $store->forever('forever', 'b');
        $store->put('old', 'c', 3600);
        // "old" kaydının süresi geçmiş gibi: dosyanın başındaki bitiş zamanı geçmişe çekilir
        $path = $store->getStore()->path('old');
        file_put_contents($path, (time() - 10) . substr(file_get_contents($path), 10));
        file_put_contents($dir . '/yabanci.txt', 'laravel biçimi değil');

        $this->artisan('cache:prune-files')->assertSuccessful();

        $this->assertFileDoesNotExist($path);
        $this->assertSame('a', $store->get('fresh'));
        $this->assertSame('b', $store->get('forever'));
        $this->assertFileExists($dir . '/yabanci.txt');
    }
}
