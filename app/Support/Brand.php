<?php

namespace App\Support;

/**
 * Marka adı çeviride bozulmasın: başlığın sonundaki " | …" eki makine çevirisiyle "Reisespoiler", "Спойлер поездки",
 * "رحلة المفسد", "여행 스포일러", "TripSpoiler'ı" gibi olabiliyor (panelde çevrilen Sayfa SEO başlıkları, 2026-12).
 * Son ek marka adının bozuk hâliyse "TripSpoiler" yazılır; panelde yeniden çeviri yapılsa da başlık bozulmaz.
 */
class Brand
{
    public const NAME = 'TripSpoiler';

    /** Bozuk marka eki: "spoiler" çevirileri ya da TripSpoiler + Türkçe ek ('ı, 'ın, &#039;ı…) */
    private const BROKEN = '/(spoiler|спойлер|المفسد|스포일러|スポイラー|剧透|劇透|ネタバレ)/iu';

    public static function fixTitle(string $title): string
    {
        $sep = ' | ';
        $pos = mb_strrpos($title, '|');
        if ($pos === false) {
            return $title;
        }
        $tail = trim(mb_substr($title, $pos + 1));
        if ($tail === self::NAME || !preg_match(self::BROKEN, $tail) || mb_strlen($tail) > 30) {
            return $title;
        }

        return rtrim(mb_substr($title, 0, $pos)) . $sep . self::NAME;
    }
}
