{{-- Bülten onay maili (dil: Mail::locale). İçinde ziyaretçinin yazdığı hiçbir metin yok, sadece imzalı link. --}}
@php $t = fn (string $key) => __('newsletter-subscribe.' . $key); $red = '#C62E2E'; @endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $t('confirm_subject') }}</title></head>
<body style="margin:0;padding:0;background:#F1F5F9;font-family:Arial,Helvetica,sans-serif;color:#0F172A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#FFFFFF;border-radius:24px;overflow:hidden;">
    <tr><td style="background:#0F1420;padding:32px 32px 28px;">
        <p style="margin:0;font-size:20px;font-weight:800;color:#FFFFFF;letter-spacing:-0.3px;">Trip<span style="color:#FF6B6E;">Spoiler</span></p>
        <p style="margin:18px 0 0;font-size:26px;line-height:1.2;font-weight:800;color:#FFFFFF;">{{ $t('confirm_title') }}</p>
    </td></tr>
    <tr><td style="padding:28px 32px 0;font-size:15px;line-height:1.65;color:#334155;">
        <p style="margin:0;">{{ $t('confirm_text') }}</p>
    </td></tr>
    <tr><td style="padding:24px 32px 8px;">
        <a href="{{ $url }}" style="display:inline-block;background:{{ $red }};color:#FFFFFF;font-size:15px;font-weight:700;text-decoration:none;padding:14px 24px;border-radius:12px;">{{ $t('confirm_button') }}</a>
    </td></tr>
    <tr><td style="padding:16px 32px 32px;font-size:13px;line-height:1.6;color:#64748B;">
        <p style="margin:0;">{{ $t('confirm_ignore') }}</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
