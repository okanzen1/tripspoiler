<?php

namespace App\Http\Controllers;

use App\Support\SearchIndex;
use Illuminate\Http\Request;

/**
 * Site araması (App\Support\SearchEngine + SearchIndex): puanlı, yazım hatasına dayanıklı; şehir, gezilecek yer,
 * aktivite ve yazılar birlikte aranır.
 *  - search(): arama kutusu (JSON, türe göre ilk birkaç sonuç)
 *  - results(): tam sonuç sayfası (Enter / "Tüm sonuçlar"), türe göre sekmeler; Google'a kapalı (noindex, robots.txt)
 */
class SearchController extends Controller
{
    /** Arama kutusunda türe göre en fazla */
    private const BOX_LIMITS = ['city' => 3, 'attraction' => 4, 'activity' => 6, 'blog' => 5];

    public const TYPES = ['activity', 'attraction', 'blog', 'city'];

    public function search(Request $request)
    {
        $query = (string) $request->get('q', '');
        $found = SearchIndex::engine()->search($query);

        $counts = array_count_values(array_column($found['results'], 'type'));
        $shown = [];
        $items = [];
        foreach ($found['results'] as $doc) {
            $shown[$doc['type']] = ($shown[$doc['type']] ?? 0) + 1;
            if ($shown[$doc['type']] <= (self::BOX_LIMITS[$doc['type']] ?? 5)) {
                $items[] = self::item($doc);
            }
        }

        return response()->json([
            'search' => $items,
            'total' => count($found['results']),
            'counts' => $counts,
            'corrected' => $found['corrected'],
            'partial' => $found['partial'],
            'all_url' => route('search.results', ['q' => trim($query)]),
        ]);
    }

    public function results(Request $request)
    {
        $query = trim(mb_substr((string) $request->get('q', ''), 0, 120));
        $found = $query === '' ? ['results' => [], 'corrected' => null, 'partial' => false] : SearchIndex::engine()->search($query, 400);

        $groups = collect($found['results'])->groupBy('type');
        $type = in_array($request->get('type'), self::TYPES, true) ? $request->get('type') : null;

        return view('search.results', [
            'query' => $query,
            'type' => $type,
            'items' => collect($found['results'])->when($type, fn ($c) => $c->where('type', $type))->take(120)->map(fn ($d) => self::item($d))->values(),
            'counts' => collect(self::TYPES)->mapWithKeys(fn ($t) => [$t => $groups->get($t)?->count() ?? 0]),
            'total' => count($found['results']),
            'corrected' => $found['corrected'],
            'partial' => $found['partial'],
        ]);
    }

    private static function item(array $doc): array
    {
        return [
            'type' => $doc['type'],
            'name' => $doc['title'],
            'subtitle' => $doc['sub'],
            'image' => $doc['img'],
            'url' => $doc['url'],
        ];
    }
}
