<?php

namespace Tests\Feature;

use App\Support\Tracker;
use Tests\TestCase;

/** Meta'nın bağlantı kontrol robotları (Chrome kimliğiyle, Meta ağından) ziyaretçi sayılmaz; diğer IP'ler etkilenmez */
class TrackerMetaNetworkTest extends TestCase
{
    public function test_meta_network_is_recognised(): void
    {
        $this->assertTrue(Tracker::isMetaNetwork('2a03:2880:ff:4c::'));
        $this->assertTrue(Tracker::isMetaNetwork('2a03:2880:31ff:47::'));
        $this->assertTrue(Tracker::isMetaNetwork('69.171.250.10'));
        $this->assertFalse(Tracker::isMetaNetwork('2604:6000:4fc0:6:59e0:9a25:9bf0:5c08'));
        $this->assertFalse(Tracker::isMetaNetwork('185.5.147.113'));
        $this->assertFalse(Tracker::isMetaNetwork(null));
    }
}
