<?php

namespace App\Http\Controllers;

use App\Support\SearchIndex;
use App\Support\TravelSearch;
use Illuminate\Http\Request;

/**
 * Site araması (App\Support\SearchEngine + SearchIndex): puanlı, yazım hatasına dayanıklı; şehir, gezilecek yer,
 * aktivite ve yazılar birlikte aranır. Otel aramasında şehrin otel sayfası en başa eklenir (App\Support\TravelSearch).
 *  - search(): arama kutusu (JSON, türe göre ilk birkaç sonuç)
 *  - results(): tam sonuç sayfası (Enter / "Tüm sonuçlar"), türe göre sekmeler; Google'a kapalı (noindex, robots.txt)
 */
class SearchController extends Controller
{
    /** Arama kutusunda türe göre en fazla */
    private const BOX_LIMITS = ['hotel' => 3, 'city' => 3, 'attraction' => 4, 'activity' => 6, 'blog' => 5];

    /** Sonuç sayfasının sekmeleri (sonucu olmayan sekme görünmez) */
    public const TYPES = ['hotel', 'activity', 'attraction', 'blog', 'city'];

    public function search(Request $request)
    {
        $query = self::query($request);
        $found = self::find($query);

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
        ])->header('Cache-Control', 'public, max-age=300'); // herkese aynı cevap (oturumsuz): tarayıcı aynı aramayı yeniden sormasın
    }

    public function results(Request $request)
    {
        $query = trim(mb_substr(self::query($request), 0, 120));
        $found = $query === '' ? ['results' => [], 'corrected' => null, 'partial' => false] : self::find($query, 400);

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

    /** ?q[]=… gibi bozuk adresler boş arama sayılır */
    private static function query(Request $request): string
    {
        $query = $request->query('q');

        return is_string($query) ? $query : '';
    }

    /** Otel aramasında otel sonuçları önde; yalnızca şehir adı yazılınca otel sayfası şehrin altında. Diğer sonuçların sırası değişmez */
    private static function find(string $query, int $limit = 200): array
    {
        $found = SearchIndex::engine()->search($query, $limit);
        $travel = TravelSearch::find($query);
        if ($travel !== []) {
            // aranan sayfa bulundu: "bütün kelimeleri içeren sonuç yok" ve yazım düzeltmesi notu yanıltır
            $found = ['results' => [...$travel, ...$found['results']], 'corrected' => null, 'partial' => false];
        } elseif ($pages = TravelSearch::forCityName($query)) {
            // yalnızca şehir adı: şehrin hemen altında oteli
            $at = array_search('city', array_column($found['results'], 'type'), true);
            array_splice($found['results'], $at === false ? min(1, count($found['results'])) : $at + 1, 0, $pages);
        }

        return $found;
    }

    private static function item(array $doc): array
    {
        return [
            'type' => $doc['type'],
            'name' => $doc['title'],
            'subtitle' => $doc['sub'],
            'image' => $doc['img'],
            'url' => route($doc['url'][0], $doc['url'][1]),
        ];
    }
}
