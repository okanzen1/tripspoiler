<?php

namespace Tests\Unit;

use App\Support\WorldCities;
use PHPUnit\Framework\TestCase;

/**
 * Yayındaki her şehrin adı sitenin bütün dillerinde olmalı ("Cairo otelleri" değil "Kahire otelleri").
 * Yeni şehir açılınca adları WorldCities::SITE_NAMES'e, adresi buradaki listeye eklenir.
 */
class CityNamesTest extends TestCase
{
    private const LOCALES = ['en', 'tr', 'de', 'fr', 'es', 'it', 'pt', 'ru', 'ar', 'ja', 'ko', 'zh'];

    /** Latin harfi kullanmayan diller: adda o dilin yazısı bulunmalı */
    private const SCRIPTS = [
        'ru' => '/\p{Cyrillic}/u',
        'ar' => '/\p{Arabic}/u',
        'ja' => '/[\p{Han}\p{Hiragana}\p{Katakana}]/u',
        'ko' => '/\p{Hangul}/u',
        'zh' => '/\p{Han}/u',
    ];

    /** Yayındaki şehirler (2026-12-26, site haritası) */
    private const ACTIVE = <<<'SLUGS'
        abu-dhabi agra alanya amsterdam antalya athens auckland bali bangkok barcelona beijing bergen berlin bled
        bodrum boston bruges brussels bucharest budapest buenos-aires cabo-san-lucas cairns cairo cancun cape-town
        cappadocia cartagena catania chiang-mai chicago colombo copenhagen corfu crete cusco da-nang delhi doha dubai
        dublin dubrovnik edinburgh fes fethiye florence funchal granada hamburg hanoi hiroshima ho-chi-minh-city
        hong-kong honolulu hurghada interlaken istanbul izmir koh-samui kotor krabi krakow kuala-lumpur kusadasi kyoto
        las-vegas lima lisbon london los-angeles lucerne luxor lyon madrid malaga male marmaris marrakesh marseille
        melbourne mexico-city miami milan montreal munich muscat mykonos nairobi naples new-orleans new-york nice
        orlando osaka oslo palermo palma pamukkale paris petra phuket porto prague punta-cana queenstown reykjavik
        rhodes rio-de-janeiro rome rovaniemi salzburg san-diego san-francisco santorini seoul sevilla shanghai
        sharm-el-sheikh siem-reap singapore sorrento split stockholm sydney taipei tallinn tenerife tokyo toronto
        tromso valencia-es valletta vancouver venice vienna warsaw washington zanzibar zurich
        SLUGS;

    public function test_every_active_city_has_a_name_in_all_languages(): void
    {
        $slugs = preg_split('/\s+/', trim(self::ACTIVE));
        $this->assertCount(139, $slugs);

        foreach ($slugs as $slug) {
            $names = WorldCities::NAMES[$slug] ?? WorldCities::SITE_NAMES[$slug] ?? [];
            foreach (self::LOCALES as $locale) {
                $this->assertNotSame('', trim($names[$locale] ?? ''), "{$slug}: {$locale} adı yok");
            }
        }
    }

    public function test_names_use_the_script_of_the_language(): void
    {
        foreach (WorldCities::NAMES + WorldCities::SITE_NAMES as $slug => $names) {
            foreach (self::SCRIPTS as $locale => $pattern) {
                $this->assertMatchesRegularExpression($pattern, $names[$locale] ?? '', "{$slug}: {$locale} adı Latin harfli");
            }
        }
    }

    public function test_localized_name_and_unknown_city(): void
    {
        $this->assertSame('Kahire', WorldCities::localized('cairo', 'tr'));
        $this->assertSame('القاهرة', WorldCities::localized('cairo', 'ar'));
        $this->assertSame('Cairo', WorldCities::localized('cairo', 'en'));
        $this->assertNull(WorldCities::localized('no-such-city', 'tr'));
    }
}
