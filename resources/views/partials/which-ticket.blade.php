{{-- "Hangi bileti almalıyım?" (App\Support\WhichTicket): yalnızca kendi ürün verimiz, FİYAT YOK. Masaüstünde tablo,
     telefonda her satır bir kart. Boş sütunlar gizli (satırların yarısından azında doluysa). Her satırda bizim sayfamız +
     partner düğmesi (yeni sekme, rel="nofollow sponsored noopener"; tıklama track.js ile sayılır) --}}
@php
    $cols = $which['columns'];
    $labels = [
        'kind' => __('which-ticket.col_type'),
        'included' => __('which-ticket.col_included'),
        'duration' => __('which-ticket.col_duration'),
        'guide' => __('which-ticket.col_guide'),
        'languages' => __('which-ticket.col_languages'),
        'cancellation' => __('which-ticket.col_cancellation'),
        'best_for' => __('which-ticket.col_best_for'),
    ];
@endphp
<div id="which-ticket" class="mb-12 scroll-mt-24 md:mb-16">
    <h2 class="text-2xl font-extrabold tracking-[-0.02em] text-slate-900 sm:text-3xl">{{ __('which-ticket.title', ['name' => $attraction->name]) }}</h2>
    @if ($which['recommendation'])
        <p class="mt-3 flex max-w-3xl items-start gap-3 rounded-2xl bg-amber-50 px-4 py-3 text-[15px] leading-relaxed text-slate-800 ring-1 ring-amber-100">
            <span class="mt-0.5 grid size-6 shrink-0 place-items-center rounded-lg bg-amber-400 text-white">{!! \App\Support\FeatureIcons::svg('info', 'size-3.5') !!}</span>
            <span>{{ $which['recommendation'] }}</span>
        </p>
    @else
        <p class="mt-2 max-w-2xl text-slate-500">{{ __('which-ticket.intro') }}</p>
    @endif
    <div class="mt-6 md:overflow-hidden md:rounded-3xl md:bg-slate-50 md:ring-1 md:ring-slate-200/70">
        <table class="wt-table">
            <caption class="sr-only">{{ __('which-ticket.title', ['name' => $attraction->name]) }}</caption>
            <thead class="max-md:hidden">
                <tr>
                    <th scope="col" class="wt-th">{{ __('which-ticket.col_option') }}</th>
                    <th scope="col" class="wt-th">{{ $labels['kind'] }}</th>
                    @foreach (['included', 'duration', 'guide', 'languages', 'cancellation'] as $col)
                        @if ($cols[$col])<th scope="col" class="wt-th">{{ $labels[$col] }}</th>@endif
                    @endforeach
                    <th scope="col" class="wt-th">{{ $labels['best_for'] }}</th>
                    <th scope="col" class="wt-th"><span class="sr-only">{{ __('which-ticket.col_book') }}</span></th>
                </tr>
            </thead>
            <tbody class="max-md:grid max-md:gap-3">
                @foreach ($which['rows'] as $row)
                    @php($a = $row['activity'])
                    <tr class="wt-tr">
                        <th scope="row" class="px-4 py-3.5 text-start align-top font-bold leading-snug text-slate-900 max-md:block max-md:px-0 max-md:pt-0 md:max-w-[15rem]">
                            <a href="{{ route('activities.show', $a->localSlug()) }}" class="hover:text-[#C62E2E]">{{ $a->name }}</a>
                        </th>
                        <td class="wt-td" data-label="{{ $labels['kind'] }}"><span @class(['wt-kind', '!bg-[#C62E2E] !text-white' => $row['kind'] === 'pass'])>{{ $row['kind_label'] }}</span></td>
                        @if ($cols['included'])
                            <td class="wt-td" data-label="{{ $labels['included'] }}">
                                @if ($row['included'])
                                    <ul class="space-y-1">@foreach ($row['included'] as $item)<li dir="auto">{{ $item }}</li>@endforeach</ul>
                                @else
                                    <span aria-hidden="true">—</span>
                                @endif
                            </td>
                        @endif
                        @if ($cols['duration'])<td class="wt-td md:whitespace-nowrap" data-label="{{ $labels['duration'] }}"><span dir="auto">{{ $row['duration'] ?: '—' }}</span></td>@endif
                        @if ($cols['guide'])<td class="wt-td md:whitespace-nowrap" data-label="{{ $labels['guide'] }}">{{ $row['guide_label'] ?? '—' }}</td>@endif
                        @if ($cols['languages'])<td class="wt-td" data-label="{{ $labels['languages'] }}"><span dir="auto">{{ $row['languages'] ?? '—' }}</span></td>@endif
                        @if ($cols['cancellation'])<td class="wt-td" data-label="{{ $labels['cancellation'] }}"><span dir="auto">{{ $row['cancellation'] ?? '—' }}</span></td>@endif
                        <td class="wt-td font-semibold text-slate-800" data-label="{{ $labels['best_for'] }}">{{ $row['best_for'] }}</td>
                        <td class="px-4 py-3.5 align-top max-md:px-0 max-md:pb-0 max-md:pt-3">
                            <div class="flex gap-2 md:w-40 md:flex-col">
                                @if ($a->affiliate_url)
                                    <a href="{{ $a->affiliate_url }}" target="_blank" rel="nofollow sponsored noopener" class="wt-btn flex-[1.4] text-white {{ $buy($a) }}">{{ __('activity-show.cta') }} {!! $ext !!}</a>
                                @endif
                                <a href="{{ route('activities.show', $a->localSlug()) }}" class="wt-btn flex-1 bg-white text-slate-800 ring-1 ring-slate-200 hover:bg-slate-50">{{ __('attraction-page.compare_view') }}</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-slate-500">{{ __('which-ticket.note') }}</p>
</div>
