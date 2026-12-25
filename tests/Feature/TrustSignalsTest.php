<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Güven işaretleri (rakip analizi eksik 3, E-E-A-T):
 *  - /authors, /author, /author/ad 404 değil: Hakkımızda › Editör ekibi bölümüne kalıcı yönlenir
 *  - blog ve yer sayfasında künye: Editör Ekibi + anlamlı "Güncellendi" tarihi (JSON-LD dateModified ile aynı) + resmî kaynak notu
 *  - Hakkımızda › Editör ekibi içinde "Nasıl araştırıp güncelliyoruz" (fiyat yok, uydurma kişi yok)
 *  - rezervasyon kutularının yanında kısa ortaklık açıklaması (12 dil)
 * Veritabanı gerekmez.
 */
class TrustSignalsTest extends TestCase
{
    private const LOCALES = ['en', 'tr', 'de', 'es', 'fr', 'it', 'pt', 'ru', 'ar', 'ja', 'ko', 'zh'];

    public function test_author_urls_redirect_to_editorial_team(): void
    {
        // dil öneki testte boş (LaravelLocalization istekten önce açılır); rota tanımı ve dönen yönlendirme doğrudan sınanır
        $route = Route::getRoutes()->getByName('authors.redirect');
        $this->assertNotNull($route);
        $this->assertSame(['GET', 'HEAD'], $route->methods());

        foreach (['authors', 'author', 'author/tripspoiler-editorial-team', 'authors/okan'] as $path) {
            $this->assertTrue($route->matches(Request::create('/' . $path)), $path);
        }
        foreach (['authorship', 'about', 'author/a/b', 'my-authors'] as $path) {
            $this->assertFalse($route->matches(Request::create('/' . $path)), $path);
        }

        $response = $route->bind(Request::create('/authors'))->run();
        $this->assertSame(301, $response->getStatusCode());
        $this->assertStringEndsWith('/about#editorial-team', $response->headers->get('Location'));
        // BlogPosting.author.url ile aynı bölüm
        $this->assertStringEndsWith('/about#editorial-team', \App\Support\Schema::editorialTeamUrl());
    }

    public function test_trust_strings_exist_in_every_language_without_prices(): void
    {
        foreach (self::LOCALES as $locale) {
            $keys = ['blog.facts_checked', 'about-page.process_title', 'activity-show.affiliate_note'];
            foreach (range(1, 4) as $n) {
                $keys[] = 'about-page.process_' . $n;
            }
            foreach ($keys as $key) {
                $this->assertTrue(trans()->hasForLocale($key, $locale), "$locale: $key eksik");
                $text = __($key, [], $locale);
                // fiyat / indirim yok, kişi adı yok (yalnızca ekip)
                $this->assertDoesNotMatchRegularExpression('/[0-9€$£¥%]/u', $text, "$locale: $key");
            }
        }
    }

    public function test_about_editorial_section_lists_how_we_research(): void
    {
        app()->setLocale('en');
        $html = view('sections.about_editorial')->render();

        $this->assertStringContainsString('id="editorial-team"', $html);
        $this->assertStringContainsString('id="how-we-research"', $html);
        $this->assertStringContainsString(e(__('about-page.process_title')), $html);
        foreach (range(1, 4) as $n) {
            $this->assertStringContainsString(e(__('about-page.process_' . $n)), $html);
        }
        // düzeltme adresi mevcut kartta kalıyor
        $this->assertStringContainsString('info@tripspoiler.com', $html);
    }

    public function test_partner_note_component_renders_the_disclosure(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $this->assertStringContainsString(e(__('activity-show.affiliate_note')), Blade::render('<x-partner-note />'));
        }
        $this->assertStringContainsString('text-white/55', Blade::render('<x-partner-note dark />'));
    }

    public function test_pages_show_byline_date_and_disclosure_next_to_booking_buttons(): void
    {
        $attraction = File::get(resource_path('views/attractions/show.blade.php'));
        $blog = File::get(resource_path('views/blog/show.blade.php'));
        $inline = File::get(resource_path('views/blog/_inline-pick.blade.php'));

        foreach ([$attraction, $blog] as $view) {
            $this->assertStringContainsString("__('blog.facts_checked')", $view);
            $this->assertStringContainsString("#editorial-team", $view);
            $this->assertStringContainsString('<x-partner-note', $view);
        }
        $this->assertStringContainsString('<x-partner-note', $inline);

        // yer sayfası: görünen tarih = JSON-LD dateModified (updated_at), yalnızca eklendikten en az 3 gün sonra değiştiyse
        $this->assertStringContainsString('$updatedAt = $attraction->updated_at', $attraction);
        $this->assertStringContainsString('addDays(3)', $attraction);
        $this->assertStringContainsString("'dateModified' => \$attraction->updated_at?->toIso8601String()", File::get(app_path('Http/Controllers/AttractionController.php')));
        // blog: aynı $modifiedAt hem satırda hem BlogPosting.dateModified'da
        $this->assertStringContainsString("'dateModified' => \$modifiedAt->toIso8601String()", $blog);
        $this->assertStringContainsString('<time datetime="{{ $modifiedAt->toIso8601String() }}">', $blog);
    }
}
