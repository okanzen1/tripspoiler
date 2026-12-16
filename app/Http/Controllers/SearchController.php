<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

class SearchController extends Controller
{
    public function search(Request $request)
    {
        $locale = LaravelLocalization::getCurrentLocale();
        $words = $this->words((string) $request->get('q', ''));

        if (empty($words)) {
            return response()->json(['search' => []]);
        }

        /*
        |--------------------------------------------------------------------------
        | Cities
        |--------------------------------------------------------------------------
        */

        // Şehir adları her dilde aranır (Türk "kapadokya", Arap "كابادوكيا" yazsa da Cappadocia bulunur).
        // Yayındaki şehirler az: hepsi alınıp PHP'de süzülür.
        $allCities = City::with('country')->visible()->get();
        $hit = fn (City $c, string $w) => str_contains($c->searchText(), Search::norm($w));

        // Bir kelime bir şehrin (başka dildeki) adıysa, aktivite/blog aramasında o şehrin İngilizce ve bu dildeki adı da denenir
        $alternatives = array_map(fn ($w) => array_values(array_unique(array_merge([$w], $allCities
            ->filter(fn ($c) => (mb_strlen($w) >= 3 || !preg_match('/\p{Latin}/u', $w)) && $hit($c, $w))
            ->flatMap(fn ($c) => [Search::norm($c->getRawOriginal('name')), Search::norm($c->name)])
            ->map(fn ($n) => explode(' ', $n)[0])
            ->all()))), $words);

        // Sadece rehberi olan şehirler (boş şehir sayfasına götürmesin)
        $guideIds = CityController::guideCityIds();
        $cities = $allCities
            ->filter(fn ($c) => in_array($c->id, $guideIds) && collect($words)->every(fn ($w) => $hit($c, $w)))
            ->take(10)
            ->map(fn ($city) => [
                'type' => 'city',
                'name' => $city->name,
                'subtitle' => $city->country?->name,
                'image' => null,
                'url' => route('cities.show', ['slug' => $city->slug]),
            ])
            ->values();

        /*
        |--------------------------------------------------------------------------
        | Activities
        |--------------------------------------------------------------------------
        */

        $activities = Activity::with(['city.country', 'cover'])
            ->visible()
            ->where(fn ($q) => $this->matchAll($q, 'name', $locale, $alternatives))
            ->orderByDesc('is_popular')
            ->orderBy('sort_order')
            ->limit(10)
            ->get()
            ->map(fn ($activity) => [
                'type' => 'activity',
                'name' => $activity->name,
                'subtitle' => collect([$activity->city?->name, $activity->city?->country?->name])->filter()->join(', '),
                'image' => $activity->cover?->url('sm'),
                'url' => route('activities.show', $activity->localSlug()),
            ]);

        /*
        |--------------------------------------------------------------------------
        | Blogs
        |--------------------------------------------------------------------------
        */

        $blogs = Blog::with('city.country')
            ->published()
            ->where(fn ($q) => $this->matchAll($q, 'title', $locale, $alternatives))
            ->latest('published_at')
            ->limit(10)
            ->get()
            ->map(fn ($blog) => [
                'type' => 'blog',
                'name' => $blog->title,
                'subtitle' => __('home-hero.guide_minutes', ['count' => $blog->readingMinutes()]) . ' · ' . __('home-hero.guide_unit'),
                'image' => $blog->coverUrl('sm'),
                'url' => route('blog.show', $blog->localSlug()),
            ]);

        return response()->json([
            'search' => collect()
                ->merge($cities)
                ->merge($activities)
                ->merge($blogs)
                ->values(),
        ]);
    }

    /**
     * Arama kelimeleri: küçük harf, noktalama yok, en az 2 harf. "ı" → "i" (Topkapı = topkapi).
     *
     * @return list<string>
     */
    private function words(string $query): array
    {
        // Çok uzun / çok kelimeli aramalar veritabanını yormasın: en fazla 100 karakter, 6 kelime
        $query = str_replace('ı', 'i', mb_strtolower(trim(mb_substr($query, 0, 100))));
        $query = preg_replace('/[^\p{L}\p{N}\s]/u', '', $query);

        return array_slice(array_values(array_filter(
            preg_split('/\s+/', $query),
            fn ($word) => mb_strlen($word) >= 2
        )), 0, 6);
    }

    /**
     * Her kelime (ya da o kelimenin şehir adı karşılıklarından biri) alanda geçmeli. Büyük/küçük harf ve aksan duyarsız (Boğaz = bogaz, Dolmabahçe = dolmabahce).
     * $locale verilirse JSON alanın o dildeki ve İngilizce hali aranır; null ise düz sütun.
     */
    private function matchAll(Builder $query, string $column, ?string $locale, array $alternatives): void
    {
        $fields = $locale === null
            ? [$column]
            : array_unique([
                "JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.\"{$locale}\"'))",
                "JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.\"en\"'))",
            ]);

        foreach ($alternatives as $options) {
            $query->where(function ($sub) use ($fields, $options) {
                foreach ((array) $options as $word) {
                    foreach ($fields as $field) {
                        $sub->orWhereRaw(
                            "REPLACE(LOWER({$field}), 'ı', 'i') COLLATE utf8mb4_0900_ai_ci LIKE ?",
                            ["%{$word}%"]
                        );
                    }
                }
            });
        }
    }
}
