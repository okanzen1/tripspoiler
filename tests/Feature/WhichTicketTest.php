<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Attraction;
use App\Support\WhichTicket;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Yer sayfasındaki "Hangi bileti almalıyım?" karşılaştırması (App\Support\WhichTicket + partials/which-ticket):
 *  - en az 2 seçenek yoksa blok yok
 *  - çıktıda hiçbir yerde fiyat yok (fiyat geçen madde atılır)
 *  - karar cümlesi yalnızca veriden (pass'in bağlı olduğu diğer yerler / giriş + rehberli tur)
 *  - partner düğmeleri yeni sekmede, rel="nofollow sponsored"
 *  - çoğu satırda boş olan sütun gizli
 * Veritabanı gerekmez (modeller bellekte).
 */
class WhichTicketTest extends TestCase
{
    private function place(int $id, string $name): Attraction
    {
        $place = new Attraction();
        $place->id = $id;
        $place->slug = 'place-' . $id;
        $place->name = $name;

        return $place;
    }

    private function activity(int $id, string $name, array $attrs = [], array $places = []): Activity
    {
        $a = new Activity();
        $a->id = $id;
        $a->slug = 'act-' . $id;
        $a->type = $attrs['type'] ?? 'product';
        $a->name = $name;
        $a->affiliate_url = array_key_exists('affiliate_url', $attrs) ? $attrs['affiliate_url'] : 'https://partner.example/p' . $id;
        $a->audio_guide = $attrs['audio_guide'] ?? false;
        $a->duration = $attrs['duration'] ?? null;
        foreach (['included', 'highlights', 'excluded', 'important_info', 'cancellation', 'description'] as $field) {
            if (isset($attrs[$field])) {
                $a->$field = $attrs[$field];
            }
        }
        $a->setRelation('attractions', collect($places));

        return $a;
    }

    private function render(Attraction $place, array $tickets): string
    {
        $which = WhichTicket::build($place, collect($tickets));

        return $which ? view('partials.which-ticket', [
            'which' => $which, 'attraction' => $place, 'buy' => fn ($t) => 'bg-[#C62E2E]', 'ext' => '',
        ])->render() : '';
    }

    public function test_needs_at_least_two_options(): void
    {
        $castle = $this->place(1, 'Buda Castle');

        $this->assertNull(WhichTicket::build($castle, collect()));
        $this->assertNull(WhichTicket::build($castle, collect([$this->activity(1, 'Buda Castle Entry Ticket')])));
        $this->assertNotNull(WhichTicket::build($castle, collect([$this->activity(1, 'Buda Castle Entry Ticket'), $this->activity(2, 'Buda Castle Guided Tour')])));
        // görünüm de bloğu yalnızca veri varsa çizer
        $this->assertStringContainsString("@if (\$whichTicket)", File::get(resource_path('views/attractions/show.blade.php')));
    }

    public function test_recommendation_entry_plus_pass_uses_linked_places_only(): void
    {
        $castle = $this->place(1, 'Buda Castle');
        $bridge = $this->place(2, 'Chain Bridge');
        $gallery = $this->place(3, 'National Gallery');
        $rows = [
            $this->activity(10, 'Budapest City Pass', ['type' => 'pass'], [$castle, $bridge, $gallery]),
            $this->activity(11, 'Buda Castle Entry Ticket'),
        ];

        $which = WhichTicket::build($castle, collect($rows));

        $this->assertSame('pass', $which['rows'][0]['kind']);
        $this->assertSame('entry', $which['rows'][1]['kind']);
        $this->assertSame(
            'If you only visit Buda Castle, an entry ticket is enough; if you also plan to see Chain Bridge and National Gallery, the Budapest City Pass covers them too.',
            $which['recommendation']
        );
    }

    public function test_recommendation_entry_plus_guided_tour_and_none_without_facts(): void
    {
        $castle = $this->place(1, 'Buda Castle');

        $which = WhichTicket::build($castle, collect([
            $this->activity(1, 'Buda Castle Entry Ticket'),
            $this->activity(2, 'Buda Castle Walking Tour', ['included' => "Licensed local guide\nCastle walk"]),
        ]));
        $this->assertSame('guided_tour', $which['rows'][1]['kind']);
        $this->assertStringContainsString('choose the guided tour', $which['recommendation']);

        // pass başka yere bağlı değilse ve giriş + rehberli tur yoksa cümle yazılmaz (uydurma yok)
        $none = WhichTicket::build($castle, collect([
            $this->activity(3, 'City Pass', ['type' => 'pass'], [$castle]),
            $this->activity(4, 'Danube Evening Cruise'),
        ]));
        $this->assertNull($none['recommendation']);
        $this->assertStringNotContainsString('which-ticket.rec', $this->render($castle, [
            $this->activity(3, 'City Pass', ['type' => 'pass'], [$castle]),
            $this->activity(4, 'Danube Evening Cruise'),
        ]));
    }

    public function test_guide_detection(): void
    {
        $this->assertSame('audio', WhichTicket::guide($this->activity(1, 'Castle Ticket with Audio Guide')));
        $this->assertSame('audio', WhichTicket::guide($this->activity(2, 'Castle Ticket', ['audio_guide' => true])));
        $this->assertSame('live', WhichTicket::guide($this->activity(3, 'Castle Guided Tour')));
        $this->assertSame('live_audio', WhichTicket::guide($this->activity(4, 'Castle Tour', ['included' => "Expert guide\nAudio guide app"])));
        $this->assertSame('none', WhichTicket::guide($this->activity(5, 'Castle Cruise', ['excluded' => 'Guide'])));
        $this->assertNull(WhichTicket::guide($this->activity(6, 'Castle Ticket', ['included' => 'Self-guided visit without a guide'])));
        $this->assertSame('skip_line', WhichTicket::kind($this->activity(7, 'Castle Skip-the-Line Ticket')));
        $this->assertSame('combo', WhichTicket::kind($this->activity(8, 'Castle + Cruise Combo')));
    }

    public function test_no_prices_anywhere_in_output(): void
    {
        $castle = $this->place(1, 'Buda Castle');
        $html = $this->render($castle, [
            $this->activity(1, 'Buda Castle Entry Ticket', ['included' => "Entry ticket (€18 value)\nAudio guide app\nFrom 25 EUR per person", 'duration' => '2 hours', 'cancellation' => 'Refund of $20 if cancelled']),
            $this->activity(2, 'Buda Castle Guided Tour', ['included' => "Guide\nPrice includes coffee", 'duration' => '3 hours']),
        ]);

        $this->assertStringContainsString('Audio guide app', $html);
        $this->assertDoesNotMatchRegularExpression(WhichTicket::PRICE, html_entity_decode(strip_tags($html)));
        $this->assertDoesNotMatchRegularExpression('/[€$£¥₺]/u', $html);
    }

    public function test_partner_buttons_are_sponsored_and_open_in_new_tab(): void
    {
        $castle = $this->place(1, 'Buda Castle');
        $html = $this->render($castle, [
            $this->activity(1, 'Buda Castle Entry Ticket'),
            $this->activity(2, 'Buda Castle Guided Tour'),
            $this->activity(3, 'Buda Castle Night Tour', ['affiliate_url' => null]),
        ]);

        preg_match_all('#<a href="https://partner\.example/[^"]+"([^>]*)>#', $html, $m);
        $this->assertCount(2, $m[0]);
        foreach ($m[1] as $attrs) {
            $this->assertStringContainsString('target="_blank"', $attrs);
            $this->assertMatchesRegularExpression('/rel="[^"]*nofollow[^"]*sponsored/', $attrs);
        }
        // her satırda bizim sayfamız
        $this->assertSame(6, substr_count($html, '/activities/act-'));
    }

    public function test_mostly_empty_columns_are_hidden(): void
    {
        $castle = $this->place(1, 'Buda Castle');
        $which = WhichTicket::build($castle, collect([
            $this->activity(1, 'Buda Castle Entry Ticket', ['included' => 'Entry ticket', 'duration' => '2 hours']),
            $this->activity(2, 'Buda Castle Walking Tour', ['included' => 'Licensed guide']),
            $this->activity(3, 'Danube Cruise'),
        ]));

        $this->assertTrue($which['columns']['included']);
        $this->assertFalse($which['columns']['duration']);
        $this->assertFalse($which['columns']['cancellation']);
        $this->assertFalse($which['columns']['languages']);

        $html = $this->render($castle, [
            $this->activity(1, 'Buda Castle Entry Ticket', ['included' => 'Entry ticket', 'duration' => '2 hours']),
            $this->activity(2, 'Buda Castle Walking Tour', ['included' => 'Licensed guide']),
            $this->activity(3, 'Danube Cruise'),
        ]);
        $this->assertStringContainsString(e(__('which-ticket.col_included')), $html);
        $this->assertStringNotContainsString(__('which-ticket.col_duration'), $html);
        $this->assertStringNotContainsString('2 hours', $html);
    }

    public function test_included_falls_back_to_description_section_in_visitor_language(): void
    {
        $a = $this->activity(1, 'Topkapi Palace Ticket', ['description' => '<p>Intro</p><h3>Highlights</h3><p>• See the Harem</p><h3>What&#39;s Included</h3><p>• Palace entry ticket</p><p>• Audio guide</p><h3>Audio Guide Languages</h3><p>English, German and French.</p>']);
        $a->setTranslation('description', 'tr', '<p>Giriş</p><h3>Öne çıkanlar</h3><p>• Harem</p><h3>Neler dahil</h3><p>• Saray giriş bileti</p><p>• Sesli rehber</p><h3>Sesli rehber dilleri</h3><p>İngilizce, Almanca ve Fransızca.</p>');
        $castle = $this->place(9, 'Topkapi Palace');

        $en = WhichTicket::build($castle, collect([$a, $this->activity(2, 'Topkapi Guided Tour')]));
        $this->assertSame(['Palace entry ticket', 'Audio guide'], $en['rows'][0]['included']);
        $this->assertSame('English, German and French.', $en['rows'][0]['languages']);

        app()->setLocale('tr');
        $tr = WhichTicket::build($castle, collect([$a, $this->activity(2, 'Topkapi Guided Tour')]));
        $this->assertSame(['Saray giriş bileti', 'Sesli rehber'], $tr['rows'][0]['included']);
        $this->assertSame('İngilizce, Almanca ve Fransızca.', $tr['rows'][0]['languages']);
        app()->setLocale('en');
    }

    public function test_every_locale_has_the_same_keys(): void
    {
        $keys = array_keys(require lang_path('en/which-ticket.php'));
        foreach (File::directories(lang_path()) as $dir) {
            $this->assertSame($keys, array_keys(require $dir . '/which-ticket.php'), basename($dir));
        }
    }
}
