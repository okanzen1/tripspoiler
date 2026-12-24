<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\City;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Araç sayfalarındaki kısa ürün şeridi (components/activity-strip): en fazla 3 ürün, bizim ürün sayfalarımıza bağlanır
 * (partnere doğrudan değil), ürün yoksa hiçbir şey basılmaz. Veritabanı gerekmez (modeller bellekte).
 */
class ActivityStripTest extends TestCase
{
    private function activities(int $count)
    {
        $city = new City(['slug' => 'istanbul']);
        $city->name = 'Istanbul';

        return collect(range(1, $count))->map(function ($i) use ($city) {
            $activity = new Activity();
            $activity->id = $i;
            $activity->slug = 'tour-' . $i;
            $activity->name = 'Tour ' . $i;
            $activity->affiliate_url = 'https://partner.example/tour-' . $i;
            $activity->setRelation('city', $city);
            $activity->setRelation('cover', null);

            return $activity;
        });
    }

    public function test_shows_at_most_three_and_links_to_our_pages(): void
    {
        $html = Blade::render('<x-activity-strip :activities="$a" title="Top things" />', ['a' => $this->activities(5)]);

        $this->assertStringContainsString('Top things', $html);
        $this->assertSame(3, substr_count($html, '/activities/tour-'));
        $this->assertStringNotContainsString('Tour 4', $html);
        $this->assertStringNotContainsString('partner.example', $html);
    }

    public function test_renders_nothing_without_activities(): void
    {
        $html = Blade::render('<x-activity-strip :activities="$a" title="Top things" />', ['a' => collect()]);

        $this->assertSame('', trim($html));
    }
}
