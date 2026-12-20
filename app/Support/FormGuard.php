<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Herkese açık formların ortak korumaları (gezi planı, bülten, mağaza talebi).
 *
 * - isBot(): gizli tuzak alanı, sayfadaki program (human=1), şifreli açılış zamanı (en az 3 sn), bilinen spam içeriği.
 * - hasLink(): isim gibi kısa alanlarda link/alan adı var mı (spam mailine reklam koymasınlar).
 * - mayMail(): yazılan adrese onay maili gidebilir mi. Formlar başkasının adresiyle doldurulup site spam
 *   göndericisi gibi kullanılmasın diye: aynı adrese günde en çok 3, tüm siteden saatte en çok 60 onay maili.
 *   Sınır dolunca kayıt yine alınır (panelde görünür), sadece mail gitmez.
 */
class FormGuard
{
    public const PER_EMAIL_PER_DAY = 3;

    public const GLOBAL_PER_HOUR = 60;

    public static function isBot(Request $request, array $textFields = []): bool
    {
        if ($request->filled('website') || (string) $request->input('human') !== '1') {
            return true;
        }

        try {
            $opened = (int) decrypt((string) $request->input('ts'));
        } catch (\Throwable) {
            return true;
        }
        if (now()->timestamp - $opened < 3) {
            return true;
        }

        $text = mb_strtolower(collect($textFields)->map(fn ($f) => is_string($v = $request->input($f)) ? $v : '')->implode(' '));

        return (bool) preg_match('/telegra\.ph|\bcrypto|bitcoin|casino|viagra|\$\s?\d{1,3}(,\d{3}){2,}/', $text)
            || preg_match_all('#https?://#', $text) > 2;
    }

    /** "http", "www." ya da "ornek.com" gibi alan adı içeriyor mu. $strict: "/", "@", "<", ">" de yasak (isimler için). */
    public static function hasLink(mixed $value, bool $strict = true): bool
    {
        if (!is_string($value) || $value === '') {
            return false;
        }

        return (bool) preg_match('~https?:|www\.|\.(com|net|org|info|biz|xyz|top|site|online|link|io|ru|cn|ly|me|co|app|shop|club|live|click|tk|gl|to|cc|ws|su|pw)\b~iu', $value)
            || ($strict && preg_match('~[/@<>]~', $value));
    }

    /** Alanlardan herhangi birinde link var mı (isteğin ham değerleriyle) */
    public static function anyLink(Request $request, array $strictFields, array $looseFields = []): bool
    {
        return collect($strictFields)->contains(fn ($f) => self::hasLink($request->input($f)))
            || collect($looseFields)->contains(fn ($f) => self::hasLink($request->input($f), false));
    }

    /** Onay maili gönderme hakkı (adres başına günlük + site geneli saatlik). Hak varsa sayacı da düşer. */
    public static function mayMail(string $email): bool
    {
        $emailKey = 'form-mail:' . Privacy::hash($email);
        $globalKey = 'form-mail:all';

        if (RateLimiter::tooManyAttempts($emailKey, self::PER_EMAIL_PER_DAY)
            || RateLimiter::tooManyAttempts($globalKey, self::GLOBAL_PER_HOUR)) {
            Log::warning('Form onay maili sınırı doldu, mail gönderilmedi.', ['email_hash' => Privacy::hash($email)]);

            return false;
        }

        RateLimiter::hit($emailKey, 86400);
        RateLimiter::hit($globalKey, 3600);

        return true;
    }
}
