<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessageMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    public function submit(Request $request)
    {
        // Bot ise sessizce at: bot "gönderildi" sanır, mail gelmez
        if ($this->isSpam($request)) {
            return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('contact_sent', true);
        }

        // Validation
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:180',
            'message' => 'required|string|max:3000',
            'topic' => 'nullable|in:general,booking,partner,bug',
        ]);

        // Alıcı mail — .env üzerinden
        $toEmail = config('mail.contact_to') ?? env('MAIL_CONTACT_TO');

        if (!$toEmail) {
            abort(500, 'Contact email not configured.');
        }

        // Mail gönder
        Mail::to($toEmail)->send(
            new ContactMessageMail(
                $data['name'],
                $data['email'],
                // konu mesajın başına (panelde e-postada görünür)
                ($data['topic'] ?? null ? '[' . __('contact-page.topic_' . $data['topic'], [], 'en') . "]\n\n" : '') . $data['message']
            )
        );

        // Sayfa yenilenmeden gönderim (fetch) JSON alır; JS kapalıysa eski yöntem
        return $request->expectsJson() ? response()->json(['ok' => true]) : back()->with('contact_sent', true);
    }

    private function isSpam(Request $request): bool
    {
        // gizli tuzak alanı doldurulmuş
        if ($request->filled('website')) {
            return true;
        }

        // sayfadaki program çalışmamış (gerçek tarayıcı bu alanı doldurur)
        if ($request->input('human') !== '1') {
            return true;
        }

        // sayfa açılış zamanı yok/bozuk ya da 3 saniyeden kısa sürede gönderilmiş
        try {
            $opened = (int) decrypt((string) $request->input('ts'));
        } catch (\Throwable) {
            return true;
        }
        if (now()->timestamp - $opened < 3) {
            return true;
        }

        // bilinen spam içerikleri / çok link
        $text = mb_strtolower($request->input('name', '') . ' ' . $request->input('message', ''));
        if (preg_match('/telegra\.ph|\bcrypto|bitcoin|casino|viagra|\$\s?\d{1,3}(,\d{3}){2,}/', $text)) {
            return true;
        }
        if (preg_match_all('#https?://#', $text) > 2) {
            return true;
        }

        return false;
    }
}
