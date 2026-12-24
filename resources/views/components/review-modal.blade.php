{{--
    Yorum yazma penceresi: "open-review" olayıyla açılır. body'ye taşınır (kayan/dönüşümlü bölümlerin içinde kalmasın).
    Gönderim: reviews.store (JSON). Yorumlar onaydan sonra sitede görünür.
--}}
@php
    // Pencerenin HTML'i resources/js/review-modal.js'te (sabit, dilden bağımsız; her yorum sayfasında ~8 KB yazılmıyor).
    // Buradan yalnızca adres, güvenlik kodu, kaynak ve yazılar (t) gider.
    $reviewConfig = [
        'url' => route('reviews.store'), 'token' => csrf_token(), 'source' => $source ?? 'home', 'sourceId' => $sourceId ?? null,
        'labels' => [1 => __('reviews-section.r1'), 2 => __('reviews-section.r2'), 3 => __('reviews-section.r3'), 4 => __('reviews-section.r4'), 5 => __('reviews-section.r5')],
        'errors' => ['rating' => __('reviews.errors.rating_required'), 'min' => __('reviews-section.min_chars'), 'wrong' => __('reviews.errors.something_wrong'), 'server' => __('reviews.errors.server_error')],
        't' => [
            'logo' => asset('images/logo-mark.webp'),
            'title' => __('reviews.form.title'), 'subtitle' => __('reviews-section.modal_subtitle'), 'close' => __('reviews-section.close'),
            'thanksTitle' => __('reviews-section.thanks_title'), 'thanksText' => __('reviews-section.thanks_text'),
            'rating' => __('reviews.form.rating'), 'ratingHint' => __('reviews-section.rating_hint'),
            'name' => __('reviews.form.name'), 'namePlaceholder' => __('reviews-section.name_placeholder'),
            'email' => __('reviews.form.email'), 'emailPlaceholder' => __('reviews-section.email_placeholder'),
            'comment' => __('reviews.form.comment'), 'commentPlaceholder' => __('reviews-section.comment_placeholder'),
            'minChars' => __('reviews-section.min_chars'), 'submit' => __('reviews.form.submit'), 'submitting' => __('reviews.form.submitting'),
            'emailNote' => __('reviews-section.email_note'),
        ],
    ];
@endphp
<div x-data>
<template x-teleport="body">
{{-- tek tırnaklı öznitelik: JSON'daki çift tırnaklar kaçışsız kalır --}}
<div x-data='reviewModal({!! json_encode($reviewConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_AMP) !!})' x-on:open-review.window="show()" @keydown.escape.window="close()" x-show="open" x-cloak
    class="fixed inset-0 z-[100] flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-label="{{ __('reviews.form.title') }}" x-html="tsReviewModal"></div>
</template>
</div>

{{-- Pencerenin kodu resources/js/components.js'te (reviewModal), HTML'i resources/js/review-modal.js'te --}}

