<?php

namespace Tests\Unit;

use App\Support\Socials;
use PHPUnit\Framework\TestCase;

/**
 * Footer ve telefon menüsündeki sosyal ikonlar resources/js/social-icons.js'teki sprite'tan gelir (<use href="#si-…">),
 * telefon menüsünün hesap listesi de oradan (tsSocials).
 * Socials.php'ye hesap eklenir ya da ikon değişirse sprite da aynı olmalı; yoksa ikon boş görünür.
 */
class SocialSpriteTest extends TestCase
{
    public function test_sprite_matches_socials(): void
    {
        $js = file_get_contents(__DIR__ . '/../../resources/js/social-icons.js');
        preg_match('/const symbols = (".*?");\n/s', $js, $m);
        $symbols = json_decode($m[1] ?? 'null');
        $this->assertIsString($symbols, 'social-icons.js: symbols dizesi okunamadı');

        $expected = '';
        foreach (Socials::all() as [$name, , , $icon]) {
            $expected .= '<symbol id="' . Socials::id($name) . '" viewBox="0 0 24 24">' . $icon . '</symbol>';
        }
        $this->assertSame($expected, $symbols, 'Socials.php ile resources/js/social-icons.js farklı: sprite\'ı güncelleyin');

        // telefon menüsünün hesap listesi (tsSocials)
        preg_match('/window\.tsSocials = (\[.*?\]);\n/s', $js, $m);
        $list = json_decode($m[1] ?? 'null', true);
        $this->assertSame(array_map(fn ($s) => ['n' => $s[0], 'u' => $s[1], 't' => $s[4], 'i' => Socials::id($s[0])], Socials::all()), $list,
            'Socials.php ile resources/js/social-icons.js (tsSocials) farklı');
    }
}
