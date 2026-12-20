{{--
    Misafire: "Talebin satıcıya iletildi" (kendi dilinde). Talep numarası, özet, "satıcı biz değiliz" notu ve
    "eklemek istediğin bir şey varsa bu e-postayı yanıtla" (aracı mail satıcıya iletir; adres gizli kalır).
--}}
@php
    $t = fn (string $key, array $r = []) => __('shop-page.' . $key, $r);
    $d = (array) $item->details;
    $first = explode(' ', trim($item->name))[0];
    $seller = $product?->seller?->name ?? '';
    $rows = array_filter([
        $t('form_country') => $d['country'] ?? null,
        $t('form_quantity') => $d['quantity'] ?? null,
        $t('form_size') => $d['size'] ?? null,
        $t('form_color') => $d['color'] ?? null,
        $t('form_measurements') => $d['measurements'] ?? null,
        // serbest mesaj bu maile konmaz: adres doğrulanmadığı için başkasına reklam taşınabilirdi (satıcıya yine gider)
    ], fn ($v) => filled($v));
    $red = '#C62E2E';
    $url = $product ? route('shop.show', $product->localSlug()) : route('shop.index');
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $t('form_sent_title') }}</title></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:Arial,Helvetica,sans-serif;color:#0F172A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:24px;overflow:hidden;">
    <tr><td style="background:#0F1420;padding:32px 32px 28px;">
        <p style="margin:0;font-size:20px;font-weight:800;color:#FFFFFF;letter-spacing:-0.3px;">Trip<span style="color:#FF6B6E;">Spoiler</span></p>
        <p style="margin:18px 0 0;font-size:26px;line-height:1.2;font-weight:800;color:#FFFFFF;">{{ $t('mail_hi', ['name' => $first]) }}</p>
        <p style="margin:10px 0 0;font-size:15px;line-height:1.6;color:#CBD5E1;">{{ $t('mail_intro', ['seller' => $seller, 'product' => $productName]) }}</p>
    </td></tr>

    <tr><td style="padding:28px 32px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFF4F4;border:1px solid #FBCACA;border-radius:16px;">
            <tr><td align="center" style="padding:18px 16px;">
                <p style="margin:0;font-size:11px;font-weight:700;letter-spacing:2px;text-transform:uppercase;color:{{ $red }};">{{ $t('form_reference') }}</p>
                <p style="margin:6px 0 0;font-family:Menlo,Consolas,monospace;font-size:28px;font-weight:800;letter-spacing:2px;color:#0F172A;">{{ $item->reference }}</p>
                <p style="margin:6px 0 0;font-size:12px;color:#7F1D1D;">{{ $t('mail_ref_keep') }}</p>
            </td></tr>
        </table>
    </td></tr>

    <tr><td style="padding:28px 32px 8px;">
        <p style="margin:0 0 12px;font-size:12px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;color:{{ $red }};">{{ $t('mail_summary') }}</p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F8FAFC;border-radius:16px;">
            <tr>
                <td colspan="2" style="padding:14px 16px;font-size:16px;font-weight:800;color:#0F172A;border-bottom:1px solid #EEF2F7;"><a href="{{ $url }}" style="color:#0F172A;text-decoration:none;">{{ $productName }}</a></td>
            </tr>
            <tr>
                <td style="padding:12px 16px;font-size:13px;color:#64748B;width:38%;border-bottom:1px solid #EEF2F7;">{{ $t('sold_by') }}</td>
                <td style="padding:12px 16px;font-size:14px;font-weight:700;color:#0F172A;border-bottom:1px solid #EEF2F7;">{{ $seller }}</td>
            </tr>
            @foreach ($rows as $label => $value)
                <tr>
                    <td style="padding:12px 16px;font-size:13px;color:#64748B;width:38%;border-bottom:1px solid #EEF2F7;vertical-align:top;">{{ $label }}</td>
                    <td style="padding:12px 16px;font-size:14px;font-weight:700;color:#0F172A;border-bottom:1px solid #EEF2F7;white-space:pre-line;">{{ $value }}</td>
                </tr>
            @endforeach
        </table>
    </td></tr>

    <tr><td style="padding:20px 32px 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFFBEB;border:1px solid #FDE68A;border-radius:16px;">
            <tr><td style="padding:16px 18px;font-size:13px;line-height:1.6;color:#78350F;">
                <strong>{{ $t('not_seller_title') }}</strong> {{ $t('not_seller_text', ['seller' => $seller]) }}
            </td></tr>
        </table>
    </td></tr>

    <tr><td style="padding:20px 32px 0;font-size:14px;line-height:1.65;color:#334155;">
        <p style="margin:0;">{{ $t('mail_reply_hint') }}</p>
    </td></tr>

    <tr><td style="padding:24px 32px 32px;">
        <a href="{{ route('shop.index') }}#status" style="display:inline-block;background:{{ $red }};color:#FFFFFF;font-size:14px;font-weight:700;text-decoration:none;padding:13px 22px;border-radius:12px;">{{ $t('status_title') }} &rarr;</a>
    </td></tr>

    <tr><td style="background:#F8FAFC;padding:18px 32px;font-size:12px;line-height:1.6;color:#64748B;">
        {{ $t('mail_footer') }}
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
