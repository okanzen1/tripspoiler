<?php

namespace App\Http\Controllers;

use App\Models\ShopProduct;
use App\Models\ShopRequest;
use App\Support\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Mağaza talebi: misafir ürün sayfasındaki formu doldurur, talep şifreli kaydedilir ve numara (MG-12345) döner.
 * Satış yapmayız; talep satıcıya TripSpoiler'ın aracı adresinden iletilir, misafirin e-postası ve telefonu
 * satıcıya verilmez. "Talebimi sorgula": numara + e-posta birlikte doğruysa yalnızca durum ve tarih görünür.
 */
class ShopRequestController extends Controller
{
    public function store(Request $request, string $slug)
    {
        abort_unless(self::available(), 404);

        $product = ShopProduct::visible()->with('seller')->where('slug', $slug)->firstOrFail();

        // Bot ise sessizce at (bot "gönderildi" sanır, kayıt olmaz)
        if ($this->isSpam($request)) {
            return response()->json(['ok' => true, 'reference' => 'MG-' . random_int(10000, 99999)]);
        }

        $fields = $product->requestFields();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email:rfc', 'max:180'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\s.\-]{5,40}$/'],
            'country' => ['required', 'string', 'max:60'],
            'quantity' => [in_array('quantity', $fields, true) ? 'required' : 'nullable', 'integer', 'min:1', 'max:999'],
            'size' => ['nullable', 'string', 'max:40'],
            'color' => ['nullable', 'string', 'max:40'],
            'measurements' => ['nullable', 'string', 'max:400'],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
        ], [
            'consent.accepted' => __('shop-page.form_consent_required'),
            'phone.regex' => __('shop-page.form_phone_invalid'),
        ]);

        // Sadece bu ürünün formunda sorulan alanlar kaydedilir
        $details = collect($data)->only(['country', 'message', ...$fields])
            ->map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : $v)
            ->filter(fn ($v) => $v !== null && $v !== '')->all();

        $item = ShopRequest::create([
            'shop_product_id' => $product->id,
            'shop_seller_id' => $product->shop_seller_id,
            'product_name' => (string) $product->getTranslation('name', 'en'),
            'name' => trim(strip_tags($data['name'])),
            'email' => mb_strtolower(trim($data['email'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'details' => $details,
            'locale' => app()->getLocale(),
            'status' => 'new',
            'consented_at' => now(),
        ]);

        // Misafire onay (kendi dilinde). Satıcıya ve bize panelin aracı mail sistemi gönderir (dakikada bir).
        // E-posta talebi düşürmesin: kayıt zaten panelde
        try {
            \Illuminate\Support\Facades\Mail::to($item->email)->locale(app()->getLocale())->send(new \App\Mail\ShopRequestReceived($item, $product));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Mağaza talebi onay e-postası gönderilemedi.', ['id' => $item->id, 'error' => $e->getMessage()]);
        }

        return response()->json(['ok' => true, 'reference' => $item->reference]);
    }

    /**
     * Talebin durumu: numara + e-posta birlikte doğruysa durum, tarih ve ürün adı. Biri yanlışsa hep aynı
     * "bulunamadı" cevabı (başkasının talebi öğrenilemez); yazışmanın içeriği hiç gösterilmez.
     */
    public function status(Request $request)
    {
        abort_unless(self::available(), 404);

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:20'],
            'email' => ['required', 'email:rfc', 'max:180'],
        ]);

        $item = ShopRequest::where('reference', ShopRequest::normalizeReference($data['reference']))
            ->where('email_hash', \App\Support\Privacy::hash($data['email']))
            ->first();

        if (!$item) {
            return response()->json(['found' => false, 'message' => __('shop-page.status_not_found')]);
        }

        $product = ShopProduct::find($item->shop_product_id);

        return response()->json([
            'found' => true,
            'reference' => $item->reference,
            'status' => $item->status,
            'label' => __('shop-page.status_' . $item->status),
            'text' => __('shop-page.status_' . $item->status . '_d'),
            'product' => $product?->getTranslation('name', app()->getLocale()) ?: $item->product_name,
            'date' => $item->created_at->locale(app()->getLocale())->isoFormat('D MMMM YYYY'),
        ]);
    }

    /** Talep tablosu kurulmuş mu (panelin migrate'i gelmeden form çalışmaz) */
    public static function available(): bool
    {
        return Shop::installed() && rescue(fn () => Schema::hasTable('shop_requests'), false, false);
    }

    /** İletişim formundaki gibi: gizli tuzak alanı, sayfadaki program, en az 3 sn, bilinen spam içeriği */
    private function isSpam(Request $request): bool
    {
        if ($request->filled('website') || $request->input('human') !== '1') {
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
        $text = mb_strtolower($request->input('name', '') . ' ' . $request->input('message', ''));

        return (bool) preg_match('/telegra\.ph|\bcrypto|bitcoin|casino|viagra/', $text) || preg_match_all('#https?://#', $text) > 2;
    }
}
