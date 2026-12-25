<?php

namespace App\Support;

/**
 * Yazı içi tablolar telefonda sayfayı taşırmasın: her tablo yatay kaydırılan bir kutuya alınır
 * (stil: resources/css/rich-text.css .table-scroll). Yazı içindeki <h1> başlıkları <h2> olur: sayfanın tek <h1>'i
 * sayfa başlığıdır (Bing/Google birden fazla h1'i hata sayıyor). Partner bağlantıları yeni sekmede, rel="sponsored" ile açılır.
 */
class RichTables
{
    public static function wrap(string $html): string
    {
        // partner bağlantıları: yeni sekme + rel="nofollow sponsored" (App\Support\PartnerHosts)
        $html = PartnerHosts::mark($html);

        if (stripos($html, '<h1') !== false) {
            $html = preg_replace(['~<h1\b~i', '~</h1>~i'], ['<h2', '</h2>'], $html) ?? $html;
        }

        if (!str_contains($html, '<table')) {
            return $html;
        }

        return preg_replace(['~<table\b~i', '~</table>~i'], ['<div class="table-scroll" role="region" tabindex="0"><table', '</table></div>'], $html) ?? $html;
    }
}
