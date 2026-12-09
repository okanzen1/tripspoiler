{{-- Sayfa numaraları. Telefonda sığması için düğmeler küçük; yine sığmazsa alt satıra geçer (ekrandan taşmaz). --}}
@if ($paginator->hasPages())
    @php
        $base = 'grid h-9 min-w-9 place-items-center rounded-lg px-2 text-sm sm:h-10 sm:min-w-10 sm:px-3 sm:text-base';
    @endphp
    <nav class="flex flex-wrap items-center justify-center gap-1 sm:gap-2">

        {{-- Previous --}}
        @if ($paginator->onFirstPage())
            <span class="{{ $base }} text-slate-300">‹</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $base }} border border-slate-200 hover:bg-slate-100">‹</a>
        @endif

        {{-- Pages --}}
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="{{ $base }} text-slate-400">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page" class="{{ $base }} bg-[#c62e2e] font-semibold text-white">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="{{ $base }} border border-slate-200 hover:bg-slate-100">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        {{-- Next --}}
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $base }} border border-slate-200 hover:bg-slate-100">›</a>
        @else
            <span class="{{ $base }} text-slate-300">›</span>
        @endif

    </nav>
@endif
