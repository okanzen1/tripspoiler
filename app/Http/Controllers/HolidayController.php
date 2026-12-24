<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Blog;
use App\Models\City;
use App\Support\Holidays;

/**
 * Tatil Takvimi: giriş sayfası (/holidays: ülke arama + kıtalara göre liste) ve ülke sayfası
 * (/holidays/{ülke}/{yıl}: resmi tatiller, uzun hafta sonları, o ülkedeki şehirlerimiz ve turlarımız).
 * Bilgi panelden gelir (App\Support\Holidays); /holidays/{ülke} öne çıkan yıla yönlenir.
 */
class HolidayController extends Controller
{
    public function index()
    {
        abort_unless(Holidays::available(), 404);
        $year = Holidays::focusYear();

        $countries = Holidays::countries()
            ->map(fn ($c) => (object) [...(array) $c, 'name' => Holidays::name($c->code), 'flag' => Holidays::flag($c->code), 'continent' => Holidays::continent($c->code)])
            ->sort(Holidays::byName())->values();

        // Sitede şehri olan ülkeler üstte "popüler" diye
        $ours = City::visible()->with('country:id,code')->get(['id', 'country_id'])->pluck('country.code')->filter()->unique();

        return view('holidays.index', [
            'year' => $year,
            'countries' => $countries,
            'popular' => $countries->whereIn('code', $ours)->values(),
            'groups' => $countries->groupBy('continent'),
        ]);
    }

    public function country(string $country)
    {
        $found = Holidays::find($country) ?? abort(404);

        return redirect()->route('holidays.show', ['country' => $found->slug, 'year' => Holidays::focusYear($found)], 302);
    }

    public function show(string $country, int $year)
    {
        $found = Holidays::find($country) ?? abort(404);
        // Geçmiş / olmayan yıl (ör. yıl dönünce silinen 2026 sayfası): kalıcı olarak ülkenin güncel yılına
        if (!in_array($year, $found->years, true)) {
            return redirect()->route('holidays.show', ['country' => $found->slug, 'year' => Holidays::focusYear($found)], 301);
        }

        $holidays = Holidays::holidays($found->code, $year);
        abort_if($holidays->isEmpty(), 404);

        $today = now()->startOfDay();
        $next = Holidays::holidays($found->code, (int) now()->year)
            ->concat(in_array((int) now()->year + 1, $found->years, true) ? Holidays::holidays($found->code, (int) now()->year + 1) : [])
            ->first(fn ($h) => $h->global && $h->day->gte($today));

        $cities = City::visible()->whereHas('country', fn ($q) => $q->where('code', $found->code))->orderBy('name')->get();
        // En fazla 12 ürün; şehirler karışık sıralanır (her şehrin en iyisi önce: hepsi İstanbul olmasın)
        $pick = fn ($cityIds) => Activity::visible()->when($cityIds !== null, fn ($q) => $q->whereIn('city_id', $cityIds))
            ->with(['cover', 'city'])->orderByDesc('is_popular')->orderBy('sort_order')->orderByDesc('id')->limit(60)->get()
            ->groupBy('city_id')->map(fn ($g) => $g->values())
            ->pipe(function ($groups) {
                $out = collect();
                for ($i = 0; $out->count() < 12 && $groups->contains(fn ($g) => isset($g[$i])); $i++) {
                    foreach ($groups as $g) {
                        if (isset($g[$i]) && $out->count() < 12) {
                            $out->push($g[$i]);
                        }
                    }
                }

                return $out;
            });

        // Ürün hiç boş kalmasın: önce bu ülke, yoksa aynı kıtadaki şehirlerimiz, o da yoksa sitenin popülerleri
        $scope = 'country';
        $activities = $cities->isEmpty() ? collect() : $pick($cities->pluck('id'));
        if ($activities->isEmpty()) {
            $continent = Holidays::continent($found->code);
            $near = City::visible()->with('country:id,code')->get(['id', 'country_id'])
                ->filter(fn ($c) => $c->country && Holidays::continent($c->country->code) === $continent)->pluck('id');
            $activities = $near->isEmpty() ? collect() : $pick($near);
            $scope = 'continent';
        }
        if ($activities->isEmpty()) {
            $activities = $pick(null);
            $scope = 'all';
        }

        // Gezi yazıları: aynı sıra (ülke → kıta → en yeniler)
        $posts = fn ($cityIds) => Blog::published()->whereNotNull('slug')
            ->when($cityIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('city_id', $cityIds)->orWhereHas('cities', fn ($q) => $q->whereIn('cities.id', $cityIds))))
            ->latest('published_at')->limit(10)->get();
        $blogScope = 'country';
        $blogs = $cities->isEmpty() ? collect() : $posts($cities->pluck('id'));
        if ($blogs->isEmpty()) {
            $near ??= City::visible()->with('country:id,code')->get(['id', 'country_id'])
                ->filter(fn ($c) => $c->country && Holidays::continent($c->country->code) === Holidays::continent($found->code))->pluck('id');
            $blogs = $near->isEmpty() ? collect() : $posts($near);
            $blogScope = 'continent';
        }
        if ($blogs->isEmpty()) {
            $blogs = $posts(null);
            $blogScope = 'all';
        }

        return view('holidays.show', [
            'country' => $found,
            'name' => Holidays::name($found->code),
            'flag' => Holidays::flag($found->code),
            'year' => $year,
            // Google'a yalnızca sitede şehri olan ülkeler (Holidays::isIndexed); diğerleri noindex, follow
            'indexed' => Holidays::isIndexed($found, $year),
            'holidays' => $holidays,
            'weekends' => Holidays::longWeekends($found->code, $year),
            'next' => $next,
            'cities' => $cities,
            'activities' => $activities,
            'activityScope' => $scope,
            'blogs' => $blogs,
            'blogScope' => $blogScope,
            'continent' => Holidays::continent($found->code),
            'others' => Holidays::countries()->where('code', '!=', $found->code)
                ->filter(fn ($c) => Holidays::continent($c->code) === Holidays::continent($found->code))
                ->map(fn ($c) => (object) [...(array) $c, 'name' => Holidays::name($c->code), 'flag' => Holidays::flag($c->code)])
                ->sort(Holidays::byName())->values(),
        ]);
    }
}
