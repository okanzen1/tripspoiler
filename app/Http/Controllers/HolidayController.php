<?php

namespace App\Http\Controllers;

use App\Models\Activity;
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
        $activities = $cities->isEmpty() ? collect() : Activity::visible()->whereIn('city_id', $cities->pluck('id'))
            ->with(['images', 'city'])->orderByDesc('is_popular')->orderBy('sort_order')->orderByDesc('id')->limit(6)->get();

        return view('holidays.show', [
            'country' => $found,
            'name' => Holidays::name($found->code),
            'flag' => Holidays::flag($found->code),
            'year' => $year,
            'holidays' => $holidays,
            'weekends' => Holidays::longWeekends($found->code, $year),
            'next' => $next,
            'cities' => $cities,
            'activities' => $activities,
            'others' => Holidays::countries()->where('code', '!=', $found->code)
                ->filter(fn ($c) => Holidays::continent($c->code) === Holidays::continent($found->code))
                ->map(fn ($c) => (object) [...(array) $c, 'name' => Holidays::name($c->code), 'flag' => Holidays::flag($c->code)])
                ->sort(Holidays::byName())->values(),
        ]);
    }
}
