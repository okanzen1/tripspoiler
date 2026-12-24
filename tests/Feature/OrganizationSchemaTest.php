<?php

namespace Tests\Feature;

use App\Support\Schema;
use App\Support\Socials;
use Tests\TestCase;

/**
 * Marka varlığı (Google Knowledge Graph): sitenin tek Organization + WebSite düğümü geçerli JSON olmalı,
 * Google'ın beklediği alanları taşımalı ve sayfalarda çelişen ikinci bir TripSpoiler tanımı olmamalı.
 */
class OrganizationSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://tripspoiler.com']);
        \Illuminate\Support\Facades\URL::forceRootUrl('https://tripspoiler.com');
        \Illuminate\Support\Facades\URL::forceScheme('https');
    }

    private function roundTrip(array $data): array
    {
        $json = json_encode(['@context' => 'https://schema.org', '@graph' => $data], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        $this->assertNotFalse($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);

        return $decoded['@graph'];
    }

    public function test_organization_has_google_recommended_fields(): void
    {
        [$org] = $this->roundTrip([Schema::organization()]);

        $this->assertSame('Organization', $org['@type']);
        $this->assertSame('https://tripspoiler.com/#organization', $org['@id']);
        $this->assertSame('TripSpoiler', $org['name']);
        $this->assertContains('Trip Spoiler', $org['alternateName']);
        $this->assertSame('https://tripspoiler.com/', $org['url']);
        $this->assertNotEmpty($org['description']);
        $this->assertSame('info@tripspoiler.com', $org['email']);
        $this->assertSame('info@tripspoiler.com', $org['contactPoint']['email']);
        $this->assertArrayNotHasKey('foundingDate', $org);
        $this->assertArrayNotHasKey('address', $org);

        // Logo: kendi alan adımızda, en az 112px
        $this->assertSame('ImageObject', $org['logo']['@type']);
        $this->assertStringStartsWith('https://tripspoiler.com/', $org['logo']['url']);
        $this->assertGreaterThanOrEqual(112, $org['logo']['width']);
        $path = public_path(ltrim(parse_url($org['logo']['url'], PHP_URL_PATH), '/'));
        $this->assertFileExists($path);
        [$w, $h] = getimagesize($path);
        $this->assertSame([$org['logo']['width'], $org['logo']['height']], [$w, $h]);

        // sameAs: footer'daki resmî hesapların hepsi, tekrar yok, hepsi https
        $this->assertSame(array_column(Socials::all(), 1), $org['sameAs']);
        $this->assertSame($org['sameAs'], array_values(array_unique($org['sameAs'])));
        foreach ($org['sameAs'] as $url) {
            $this->assertStringStartsWith('https://', $url);
        }

        $this->assertSame('https://tripspoiler.com/en/about#editorial-team', $org['publishingPrinciples']);
        $this->assertSame($org['publishingPrinciples'], $org['correctionsPolicy']);
        $this->assertNotEmpty($org['knowsAbout']);
    }

    public function test_website_names_the_site_and_points_to_organization(): void
    {
        [$site] = $this->roundTrip([Schema::website()]);

        $this->assertSame('WebSite', $site['@type']);
        $this->assertSame('https://tripspoiler.com/#website', $site['@id']);
        $this->assertSame('TripSpoiler', $site['name']);
        $this->assertSame(Schema::ALTERNATE_NAMES, $site['alternateName']);
        $this->assertSame('https://tripspoiler.com/', $site['url']);
        $this->assertSame(['@id' => 'https://tripspoiler.com/#organization'], $site['publisher']);
    }

    public function test_editorial_team_id_is_the_same_in_every_language(): void
    {
        app()->setLocale('de');
        $de = Schema::editorialTeam();
        app()->setLocale('en');
        $en = Schema::editorialTeam();

        $this->assertSame($en['@id'], $de['@id']);
        $this->assertSame(['@id' => Schema::organizationId()], $en['parentOrganization']);
    }

    public function test_no_view_defines_its_own_tripspoiler_organization(): void
    {
        // Organization / WebSite yalnızca App\Support\Schema'da; görünümler @id ile bağlanır
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            $this->assertDoesNotMatchRegularExpression("/'@type' => 'WebSite'/", $code, $file->getPathname());
            $this->assertDoesNotMatchRegularExpression("/'@type' => 'Organization',\s*\n\s*'@id'/", $code, $file->getPathname());
        }
    }
}
