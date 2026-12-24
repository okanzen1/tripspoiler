{{-- Gömme adresi bulunamadı (ülke / şehir artık yok ya da yanlış yazılmış): iframe içinde kısa not + sitenin bağlantısı --}}
@extends('embed.layout', ['link' => \App\Support\Embed::site($lang)])

@section('title', __('embed.missing'))

@section('style')
main{display:flex;align-items:center;justify-content:center;text-align:center}
@endsection

@section('content')
<p class="mut">{{ __('embed.missing') }}</p>
@endsection
