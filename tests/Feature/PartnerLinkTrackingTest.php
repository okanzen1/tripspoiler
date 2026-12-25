<?php

namespace Tests\Feature;

use App\Support\PartnerHosts;
use App\Support\RichTables;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Partner (affiliate) tıklamaları eksiksiz sayılsın:
 *  - sayfalardaki bütün partner düğmeleri yeni sekmede, rel="sponsored" ile açılır (görünüm dosyaları taranır)
 *  - track.js tıklamayı belge düzeyinde yakalar: Alpine / x-for ile sonradan çizilen bağlantılar da sayılır
 *  - partnerin sitesi panelde boş olsa da partner alan adına giden her bağlantı sayılır (yazı içi, kampanya, linki değişmiş ürün)
 */
class PartnerLinkTrackingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        Schema::create('settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Schema::create('partners', function (Blueprint $t) {
            $t->id();
            $t->string('slug');
            $t->string('name')->nullable();
            $t->string('website')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id')->nullable();
            $t->foreignId('city_id')->nullable();
            $t->string('slug')->nullable();
            $t->text('name')->nullable();
            $t->text('affiliate_url')->nullable();
            $t->timestamps();
        });
        Schema::create('partner_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('partner_id');
            $t->foreignId('city_id')->nullable();
            $t->text('url')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('affiliate_clicks', function (Blueprint $t) {
            $t->id();
            foreach (['visitor_id', 'session_id', 'partner', 'path', 'page_type', 'target_url', 'ip', 'ip_hash', 'country', 'city', 'device', 'browser', 'os', 'locale'] as $column) {
                $t->text($column)->nullable();
            }
            $t->foreignId('activity_id')->nullable();
            $t->foreignId('city_id')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        // canlıdaki gibi: Megapass'in sitesi panelde boş, yalnızca ürün linkleri var
        DB::table('partners')->insert(['id' => 1, 'slug' => 'megapass', 'website' => null]);
        DB::table('partners')->insert(['id' => 2, 'slug' => 'getyourguide', 'website' => 'https://www.getyourguide.com']);
        DB::table('activities')->insert(['id' => 7, 'partner_id' => 1, 'city_id' => 3, 'slug' => 'prague-72', 'affiliate_url' => 'https://www.megapass.com/en/prague/72-hour?discountCode=TRIP']);
    }

    private function click(string $url): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders([
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36',
            'Accept-Language' => 'en-US,en;q=0.9',
            'Origin' => config('app.url'),
            'Sec-Fetch-Site' => 'same-origin',
        ])->post('/t/click', ['url' => $url, 'path' => '/en/blog/prague-guide']);
    }

    public function test_exact_activity_link_is_counted_with_activity(): void
    {
        $this->click('https://www.megapass.com/en/prague/72-hour?discountCode=TRIP')->assertNoContent();

        $row = DB::table('affiliate_clicks')->first();
        $this->assertSame('megapass', $row->partner);
        $this->assertEquals(7, $row->activity_id);
        $this->assertSame('blog', $row->page_type);
    }

    public function test_partner_link_without_exact_match_is_counted_even_if_partner_website_is_empty(): void
    {
        // yazı içindeki elle yazılmış partner linki: önceden partner sitesi boş olduğu için hiç sayılmıyordu
        $this->click('https://megapass.com/en/prague-card?ref=blog')->assertNoContent();
        $this->click('https://tickets.megapass.com/x')->assertNoContent();
        $this->click('https://www.getyourguide.com/prague-l10/?partner_id=XYJR9YZ')->assertNoContent();

        $this->assertSame(['megapass', 'megapass', 'getyourguide'], DB::table('affiliate_clicks')->orderBy('id')->pluck('partner')->all());
    }

    public function test_non_partner_links_are_not_counted(): void
    {
        $this->click('https://www.instagram.com/tripspoiler')->assertNoContent();
        $this->click('https://notmegapass.com/x')->assertNoContent();

        $this->assertSame(0, DB::table('affiliate_clicks')->count());
    }

    public function test_partner_links_in_rich_content_open_in_new_tab_as_sponsored(): void
    {
        $html = RichTables::wrap('<p><a href="https://www.megapass.com/en/prague-card" target="_self" rel="noopener">Prague card</a> and '
            . '<a class="x" href="https://en.wikipedia.org/wiki/Prague">Wikipedia</a> and <a href="/en/cities/prague">city</a></p>');

        $this->assertStringContainsString('<a href="https://www.megapass.com/en/prague-card" target="_blank" rel="nofollow sponsored noopener">', $html);
        $this->assertStringNotContainsString('target="_self"', $html);
        $this->assertStringContainsString('<a class="x" href="https://en.wikipedia.org/wiki/Prague">', $html);
        $this->assertStringContainsString('<a href="/en/cities/prague">', $html);
        $this->assertSame('megapass', PartnerHosts::partnerFor('www.megapass.com'));
        $this->assertNull(PartnerHosts::partnerFor('example.com'));
    }

    public function test_every_partner_button_in_views_opens_in_new_tab_as_sponsored(): void
    {
        $pattern = '~href="\{\{\s*\$[\w\->?]*?(affiliate_url|targetUrl\(\)|website)\s*\}\}"~';
        $found = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            if (str_starts_with($file->getRelativePathname(), 'emails')) {
                continue;
            }
            foreach (explode("\n", $file->getContents()) as $n => $line) {
                if (!preg_match($pattern, $line)) {
                    continue;
                }
                $found++;
                $where = $file->getRelativePathname() . ':' . ($n + 1);
                $this->assertMatchesRegularExpression('~rel="[^"]*\bsponsored\b~', $line, "rel=\"sponsored\" yok: $where");
                $this->assertStringContainsString('target="_blank"', $line, "yeni sekme yok: $where");
            }
        }
        // aktivite sayfası, blog (seçim kutusu, kartlar, sabit çubuklar), yer sayfası, liste sonu kartı, partner şeridi
        $this->assertGreaterThanOrEqual(13, $found);
    }

    public function test_click_tracking_covers_links_rendered_later_by_javascript(): void
    {
        $js = File::get(resource_path('js/track.js'));

        // belge düzeyinde, yakalama aşamasında: Alpine / x-for ile sonradan çizilen ya da stopPropagation yapan bağlantılar da sayılır
        $this->assertStringContainsString("document.addEventListener('click', click, true)", $js);
        $this->assertStringContainsString("document.addEventListener('auxclick', click, true)", $js);
        $this->assertStringContainsString("closest?.('a[href]')", $js);
        $this->assertStringContainsString("import './track'", File::get(resource_path('js/app.js')));

        // tarayıcıda partner linki kuran başka kod yok (olursa bu test güncellenip kapsanmalı)
        foreach (File::allFiles(resource_path('js')) as $file) {
            $this->assertStringNotContainsString('affiliate', strtolower($file->getContents()), $file->getRelativePathname());
        }
    }
}
