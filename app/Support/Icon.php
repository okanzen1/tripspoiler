<?php

namespace App\Support;

/**
 * Kartlarda yüzlerce kez tekrar eden küçük ikonlar (ok, saat, tik, konum…) sayfaya bir kez yazılır:
 * kartta yalnızca <svg><use href="#ic-ok"/></svg> durur, çizimin kendisi sayfanın sonundaki gizli listede (sprite).
 * Sayfada kullanılan ikonlar toplanır, layouts/app.blade.php </body>'den önce Icon::sprite() ile yazar.
 *
 * Çizgi ikonlarının ortak ayarı CSS'te: .is = fill:none; stroke:currentColor; uçlar ve köşeler yuvarlak
 * (resources/css/app.css). Kalınlık eskisi gibi dış <svg>'de (stroke-width="2.4"): içeriye miras geçer.
 * Eski çizimle birebir aynı görünsün diye yuvarlak köşesi olmayanlar sembolün içinde kendi ayarını taşır.
 */
class Icon
{
    /** Sembollerin içi (viewBox hepsinde 0 0 24 24) */
    private const SYMBOLS = [
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'clock' => '<g stroke-linejoin="miter"><circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/></g>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'pin2' => '<path d="M12 21s7-5.4 7-11a7 7 0 1 0-14 0c0 5.6 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'ext' => '<path d="M14 4h6v6M20 4l-9 9M18 14v4a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4"/>',
        'pin' => '<path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
        'audio' => '<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><path d="M4 15a2 2 0 0 1 2-2h1v7H6a2 2 0 0 1-2-2zM20 15a2 2 0 0 0-2-2h-1v7h1a2 2 0 0 0 2-2z"/>',
        // dolu yıldız: dış <svg> .is almaz, fill="currentColor" ile çağrılır
        'star' => '<path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3l-5.9 3.3 1.3-6.6-4.9-4.6 6.6-.8z"/>',
    ];

    /** @var array<string, true> bu sayfada kullanılanlar */
    private static array $used = [];

    /**
     * Çizgi ikonu: <svg class="is …" stroke-width="…"><use href="#ic-ad"/></svg>
     * $attrs dış <svg>'ye olduğu gibi eklenir (ör. 'stroke-width="2.4"').
     */
    public static function svg(string $name, string $class = '', string $attrs = ''): string
    {
        self::$used[$name] = true;

        return '<svg class="is' . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 24 24"' . ($attrs !== '' ? ' ' . $attrs : '') . '><use href="#ic-' . $name . '"/></svg>';
    }

    /** Dolu ikon (çizgisiz): <svg class="…" fill="currentColor"><use …/></svg> */
    public static function solid(string $name, string $class = '', string $attrs = ''): string
    {
        self::$used[$name] = true;

        return '<svg class="' . $class . '" viewBox="0 0 24 24" fill="currentColor"' . ($attrs !== '' ? ' ' . $attrs : '') . '><use href="#ic-' . $name . '"/></svg>';
    }

    /** Alpine şablonları (tarayıcıda çizilen kartlar) için: ikonu listeye ekler, <use> adresini verir */
    public static function ref(string $name): string
    {
        self::$used[$name] = true;

        return '#ic-' . $name;
    }

    /** Sayfada kullanılan ikonların gizli listesi (yoksa boş); liste sıfırlanır (aynı işlemde sonraki sayfa için) */
    public static function sprite(): string
    {
        $used = array_intersect_key(self::SYMBOLS, self::$used);
        self::$used = [];
        if (!$used) {
            return '';
        }
        $symbols = '';
        foreach ($used as $name => $body) {
            $symbols .= '<symbol id="ic-' . $name . '" viewBox="0 0 24 24">' . $body . '</symbol>';
        }

        return '<svg id="ts-icons" aria-hidden="true" focusable="false" style="position:absolute;width:0;height:0;overflow:hidden">' . $symbols . '</svg>';
    }
}
