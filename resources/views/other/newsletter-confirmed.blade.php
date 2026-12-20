@extends('layouts.app')

@section('title', __('newsletter-subscribe.confirmed_title'))

@push('meta')
    <meta name="robots" content="noindex">
@endpush

{{-- Bülten onay linkine tıklanınca (NewsletterSubscribeController::confirm). Arama motorları görmez. --}}
@section('content')
    <section class="bg-gradient-to-b from-slate-100 to-white">
        <div class="mx-auto max-w-2xl px-4 py-20 text-center md:py-28">
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-emerald-100 text-emerald-600">
                <svg class="size-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            </span>
            <h1 class="mt-6 text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">{{ __('newsletter-subscribe.confirmed_title') }}</h1>
            <p class="mt-4 text-base leading-relaxed text-slate-600 md:text-lg">{{ __('newsletter-subscribe.confirmed_text') }}</p>
            <a href="{{ route('blog.index') }}" class="mt-8 inline-flex rounded-xl bg-[#C62E2E] px-6 py-3 text-sm font-semibold text-white transition hover:bg-[#A82424]">{{ __('newsletter-subscribe.confirmed_back') }} &rarr;</a>
        </div>
    </section>
@endsection
