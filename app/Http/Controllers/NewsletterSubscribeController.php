<?php

namespace App\Http\Controllers;

use App\Mail\NewBlogSubscriberNotification;
use App\Mail\NewsletterConfirm;
use App\Models\BlogSubscriber;
use App\Support\FormGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Bülten aboneliği, iki adımlı: form adrese "aboneliği onayla" maili gönderir, abone ancak linke tıklanınca
 * kaydolur. Böylece kimse başkasının adresini listeye yazamaz (spam şikâyeti / izinsiz mail olmaz).
 * Veritabanında yeni sütun yok: link imzalı ve 7 gün geçerli, adres linkin içinde şifreli taşınır.
 */
class NewsletterSubscribeController extends Controller
{
    public function store(Request $request)
    {
        // Bot: sessizce "gönderildi" (bot anlamaz, mail gitmez)
        if (FormGuard::isBot($request)) {
            return $this->checkInbox();
        }

        $validated = $request->validate([
            'email' => 'required|email:rfc,dns|max:255',
        ]);

        $email = mb_strtolower(trim($validated['email']));
        $subscriber = BlogSubscriber::where('email_hash', BlogSubscriber::hash($email))->first();

        // Zaten aboneyse de aynı cevap: kimse bir adresin listede olup olmadığını buradan öğrenemez
        if ($subscriber && !$subscriber->unsubscribed_at) {
            return $this->checkInbox();
        }

        $path = mb_substr((string) parse_url((string) $request->headers->get('referer'), PHP_URL_PATH), 0, 500) ?: null;
        if (FormGuard::mayMail($email)) {
            self::sendConfirmation($email, $path);
        }

        return $this->checkInbox();
    }

    /** Onay linki: imza doğruysa abone olur (ya da çıkmışsa geri döner) */
    public function confirm(Request $request)
    {
        $locale = (string) $request->query('l');
        if (array_key_exists($locale, config('laravellocalization.supportedLocales', []))) {
            app()->setLocale($locale);
        }

        try {
            $email = mb_strtolower(trim((string) decrypt((string) $request->query('e'))));
        } catch (\Throwable) {
            abort(404);
        }
        abort_unless(filter_var($email, FILTER_VALIDATE_EMAIL), 404);

        $subscriber = BlogSubscriber::where('email_hash', BlogSubscriber::hash($email))->first();
        $isNew = !$subscriber || $subscriber->unsubscribed_at;

        if ($isNew) {
            $subscriber ??= new BlogSubscriber(['email' => $email]);
            $source = mb_substr((string) $request->query('from', ''), 0, 500);
            $subscriber->fill([
                'unsubscribed_at' => null,
                'source_path' => str_starts_with($source, '/') ? $source : $subscriber->source_path,
            ])->save();

            if (app()->environment('production')) {
                try {
                    Mail::to('info@tripspoiler.com')->send(new NewBlogSubscriberNotification($email));
                } catch (\Throwable $e) {
                    Log::warning('Yeni abone bildirimi gönderilemedi.', ['error' => $e->getMessage()]);
                }
            }
        }

        return response()->view('other.newsletter-confirmed');
    }

    /** "Aboneliği onayla" maili (bülten kutusu ve gezi planı formundaki bülten kutucuğu kullanır) */
    public static function sendConfirmation(string $email, ?string $sourcePath = null): void
    {
        $url = URL::temporarySignedRoute('newsletter.confirm', now()->addDays(7), array_filter([
            'e' => encrypt($email),
            'from' => $sourcePath,
            'l' => app()->getLocale(),
        ]));

        try {
            Mail::to($email)->locale(app()->getLocale())->send(new NewsletterConfirm($url));
        } catch (\Throwable $e) {
            Log::warning('Bülten onay maili gönderilemedi.', ['error' => $e->getMessage()]);
        }
    }

    private function checkInbox()
    {
        return response()->json([
            'status' => 'success',
            'message' => __('newsletter-subscribe.check_inbox'),
        ]);
    }
}
