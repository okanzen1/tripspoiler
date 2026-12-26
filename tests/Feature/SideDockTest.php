<?php

namespace Tests\Feature;

use App\Support\SideDock;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Once;
use Tests\TestCase;

/** Yan menü (partials/side-dock) panel ayarı: aç/kapa, sıra, eklenen düğmeler */
class SideDockTest extends TestCase
{
    protected function setUp(): void
    {
        putenv('ROUTING_LOCALE=en');
        parent::setUp();
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        $table = function (string $name, array $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $column) {
                    $t->text($column)->nullable();
                }
                $t->boolean('active')->default(true);
                $t->integer('sort_order')->default(0);
                $t->timestamps();
            });
        };
        $table('campaigns', ['name', 'partner_id', 'starts_at', 'ends_at']);
        $table('partners', ['slug', 'name', 'types', 'hotel_url']);
        $table('cities', ['name', 'slug', 'country_id']);
        $table('section_texts', ['key', 'eyebrow', 'title', 'title_highlight', 'description']);
        Once::flush();
    }

    protected function tearDown(): void
    {
        putenv('ROUTING_LOCALE');
        parent::tearDown();
    }

    private function dock(mixed $config = null): string
    {
        DB::table('settings')->updateOrInsert(['key' => 'side_dock'], ['value' => is_array($config) ? json_encode($config) : $config]);
        Once::flush();

        return view('partials.side-dock')->render();
    }

    /** Düğmelerin sitedeki sırası (adlarıyla) */
    private function labels(string $html): array
    {
        preg_match("~x-data='\{ items: (\[.*?\]) \}'~s", $html, $m);

        return array_column(json_decode(html_entity_decode($m[1]), true), 'l');
    }

    public function test_missing_or_broken_setting_shows_everything_as_before(): void
    {
        $default = $this->dock();
        $this->assertContains(__('navbar.home'), $this->labels($default));
        $this->assertStringContainsString('x-for="d in items"', $default);
        $this->assertStringContainsString('x-for="l in tsLangs"', $default);
        $this->assertStringContainsString('/en/activities"', $default);
        $this->assertLessThan(strpos($default, '/en/activities"'), strpos($default, 'x-for="l in tsLangs"'));
        foreach (['', '{broken', '"text"', '[]', '{"order":"x","off":5,"custom":"y"}', '{"order":[["a"]],"off":[null],"custom":{"c-abcd":7}}'] as $broken) {
            $this->assertSame($default, $this->dock($broken), $broken);
        }
        Schema::drop('section_texts');
        $this->assertSame($default, $this->dock());
    }

    public function test_closed_menu_is_not_rendered(): void
    {
        $this->assertSame('', trim($this->dock(['active' => false])));
        $this->assertSame('', trim($this->dock(['off' => SideDock::BUILT_IN])));
    }

    public function test_passive_button_disappears_and_order_is_followed(): void
    {
        $html = $this->dock(['off' => ['weather', 'language']]);
        $this->assertNotContains(__('footer.weather'), $this->labels($html));
        $this->assertStringNotContainsString('x-for="l in tsLangs"', $html);

        // aktiviteler başta, dil ortada: sade düğmeler iki parça çizilir
        $html = $this->dock(['order' => ['activities', 'blog', 'language', 'home']]);
        $labels = $this->labels($html);
        $this->assertLessThan(array_search(__('navbar.home'), $labels), array_search(__('navbar.blog'), $labels));
        $this->assertSame(2, substr_count($html, 'items.slice('));
        $this->assertLessThan(strpos($html, 'items.slice('), strpos($html, '/en/activities"'));
        $this->assertCount(count($this->labels($this->dock())), $labels); // sırada yazmayanlar kaybolmaz
    }

    public function test_added_button_name_link_and_language_fallback(): void
    {
        DB::table('section_texts')->insert([
            ['key' => 'dock_c-aaaa1111', 'title' => json_encode(['en' => "Kids' & <b>fun</b>", 'tr' => 'Çocuklar'])],
            ['key' => 'dock_c-bbbb2222', 'title' => json_encode(['en' => 'Partner'])],
            ['key' => 'dock_c-cccc3333', 'title' => json_encode(['en' => 'Bad'])],
        ]);
        $config = ['custom' => [
            'c-aaaa1111' => ['link' => '/blog', 'icon' => 'heart', 'color' => 'pink'],
            'c-bbbb2222' => ['link' => 'https://example.com/a?b=1', 'icon' => 'yok', 'color' => 'yok'],
            'c-cccc3333' => ['link' => 'javascript:alert(1)', 'icon' => 'star', 'color' => 'red'],
            'c-dddd4444' => ['link' => '/x', 'icon' => 'star', 'color' => 'red'], // adı yok
        ]];
        $html = $this->dock($config);
        $labels = $this->labels($html);
        $this->assertContains("Kids' & <b>fun</b>", $labels);
        $this->assertContains('Partner', $labels);
        $this->assertNotContains('Bad', $labels);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringContainsString('/en/blog"', $html);
        $this->assertStringContainsString('"t":true', $html); // başka site yeni sekmede

        app()->setLocale('tr');
        $labels = $this->labels($this->dock($config));
        $this->assertContains('Çocuklar', $labels);
        $this->assertContains('Partner', $labels); // çevirisi yok: İngilizcesi
    }

    /** Telefondaki "Bölümler" düğmesi (components/section-nav) aynı ayara uyar */
    public function test_phone_button_follows_the_same_setting(): void
    {
        $phone = function (mixed $config = null): string {
            $this->dock($config);

            return trim(\Illuminate\Support\Facades\Blade::render('<x-section-nav page="home" :keys="[]" />'));
        };
        $default = $phone();
        foreach (['data-section-nav-root', '/en/weather"', '/en/blog"', '/en/contact"'] as $part) {
            $this->assertStringContainsString($part, $default);
        }
        $this->assertSame($default, $phone('{broken'));
        $this->assertSame('', $phone(['active' => false]));
        $this->assertSame('', $phone(['off' => SideDock::BUILT_IN]));

        $html = $phone(['off' => ['weather', 'blog', 'contact']]);
        foreach (['/en/weather"', '/en/blog"', '/en/contact"'] as $part) {
            $this->assertStringNotContainsString($part, $html);
        }
        $this->assertStringContainsString('/en/time"', $html);

        DB::table('section_texts')->insert(['key' => 'dock_c-aaaa1111', 'title' => json_encode(['en' => 'Holidays'])]);
        $html = $phone(['custom' => ['c-aaaa1111' => ['link' => '/holidays', 'icon' => 'heart', 'color' => 'pink']]]);
        $this->assertStringContainsString('"l":"Holidays"', $html);
        $this->assertStringContainsString('/en/holidays"', $html);
    }
}
