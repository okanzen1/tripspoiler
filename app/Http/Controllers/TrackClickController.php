<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\AffiliateClick;
use App\Support\Tracker;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Dış bağlantıya tıklama (tarayıcı arka planda bildirir: navigator.sendBeacon). Yalnızca partner bağlantıları
 * kaydedilir: bir aktivitenin affiliate linki ya da bir partnerin sitesi. Sosyal medya gibi diğer dış linkler sayılmaz.
 */
class TrackClickController extends Controller
{
    public function store(Request $request)
    {
        if (Tracker::isBot($request) || !Tracker::sameOrigin($request)) {
            return response()->noContent();
        }

        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000'],
            'path' => ['nullable', 'string', 'max:500'],
        ]);
        $url = $data['url'];
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!$host || !preg_match('#^https?://#i', $url)) {
            return response()->noContent();
        }

        $path = '/' . ltrim((string) parse_url((string) ($data['path'] ?? '/'), PHP_URL_PATH), '/');
        $locale = explode('/', trim($path, '/'))[0] ?? null;

        // 1) Aktivitenin kendi partner linki  2) Partnerin sitesi (alan adı eşleşmesi)
        $activity = Activity::query()->with('partner')->where('affiliate_url', $url)->first()
            // kampanya süresince link başka indirim koduyla gider (Activity::affiliateUrl): kodsuz kısmıyla eşleştir
            ?? (str_contains($url, 'discountCode=') ? Activity::query()->with('partner')
                ->where('affiliate_url', 'like', str_replace(['%', '_'], ['\\%', '\\_'], strtok($url, '?')) . '?%discountCode=%')->first() : null);
        // "Aradığını bulamadın mı?" kartı (partner bağlantısı): partneri ve şehri bağlantıdan
        $link = $activity ? null : rescue(fn () => \App\Models\PartnerLink::query()->with('partner')->where('url', $url)->first(), null, false);
        // Otel vb. seyahat ortaklığı (App\Support\TravelLinks): partneri ve şehri adresten
        $travel = $activity || $link ? null : rescue(fn () => \App\Support\TravelLinks::match($url, array_key_exists((string) $locale, config('laravellocalization.supportedLocales', [])) ? $locale : null), null, false);
        $partner = $activity?->partner?->slug ?? $link?->partner?->slug ?? $travel['partner'] ?? \App\Support\PartnerHosts::partnerFor($host);
        if (!$partner) {
            return response()->noContent();
        }

        [$visitor, $session] = Tracker::ids($request);

        AffiliateClick::query()->insert([
            'visitor_id' => $visitor,
            'session_id' => $session,
            'partner' => Str::limit($partner, 50, ''),
            'activity_id' => $activity?->id,
            // ürün türü: otel / araba (TravelLinks), ürünün kendi linki aktivite, gerisi partnerin sattığı
            ...(Tracker::clickTypeReady() ? ['type' => $travel ? $travel['type'] : ($activity || $link ? 'activity' : \App\Support\TravelLinks::clickType($partner))] : []),
            'city_id' => $activity?->city_id ?? $link?->city_id ?? $travel['city_id'] ?? null,
            'path' => Str::limit($path, 500, ''),
            'page_type' => Tracker::pageTypeFromPath($path),
            'target_url' => $url,
            ...Tracker::context($request, in_array($locale, array_keys(config('laravellocalization.supportedLocales', [])), true) ? $locale : null),
            'created_at' => Tracker::now(),
        ]);

        return response()->noContent();
    }
}
