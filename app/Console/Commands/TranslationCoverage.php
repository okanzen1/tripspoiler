<?php

namespace App\Console\Commands;

use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\CityGuide;
use App\Models\CityGuideSection;
use App\Models\ShopProduct;
use App\Support\Translated;
use Illuminate\Console\Command;

/**
 * Çeviri kapsamı (yalnızca veritabanından, istek atmaz): her dilde ve türde sitede görünen kaç kayıt TAM çevrilmiş
 * (App\Support\Translated: sayfası dizine girer, hreflang ve o dilin haritasında durur), kaçı eksik (noindex + canonical
 * İngilizce). Hangi dillerin site haritası dizinine (SitemapController::INDEX_LOCALES) eklenebileceğine bakmak için.
 *
 *   php artisan seo:translation-coverage
 *   php artisan seo:translation-coverage --type=blog --locale=de --details   (eksiklerin sebebi)
 */
class TranslationCoverage extends Command
{
    protected $signature = 'seo:translation-coverage
        {--type=* : yalnızca bu türler (blog, activity, attraction, city, shop)}
        {--locale=* : yalnızca bu diller}
        {--details : eksik kayıtları sebebiyle listele (dil başına en fazla 20)}';

    protected $description = 'Dil ve türe göre tam / eksik çevrilmiş kayıt sayıları (SEO: eksik sayfa noindex)';

    public function handle(): int
    {
        $locales = array_values(array_diff($this->option('locale') ?: Translated::supported(), ['en']));
        $types = $this->option('type') ?: ['blog', 'activity', 'attraction', 'city', 'shop'];

        $rows = [];
        $totals = array_fill_keys($locales, [0, 0]);
        $details = [];

        foreach ($types as $type) {
            $records = $this->records($type);
            if ($records === null) {
                $this->warn("Bilinmeyen tür: {$type}");

                continue;
            }
            $row = [$type, count($records)];
            foreach ($locales as $locale) {
                $complete = 0;
                foreach ($records as [$label, $reason]) {
                    $why = $reason($locale);
                    if ($why === null) {
                        $complete++;
                    } elseif ($this->option('details') && count($details[$type][$locale] ?? []) < 20) {
                        $details[$type][$locale][] = "{$label}: {$why}";
                    }
                }
                $row[] = $records ? $complete . ' (' . round($complete * 100 / count($records)) . '%)' : '-';
                $totals[$locale][0] += $complete;
                $totals[$locale][1] += count($records);
            }
            $rows[] = $row;
        }

        $rows[] = ['TOTAL', array_sum(array_column($rows, 1)), ...array_map(
            fn ($locale) => $totals[$locale][1] ? $totals[$locale][0] . ' (' . round($totals[$locale][0] * 100 / $totals[$locale][1]) . '%)' : '-',
            $locales
        )];

        $this->info('Tam çevrilmiş kayıtlar (sitede görünenler; İngilizce her zaman tam):');
        $this->table(['type', 'visible', ...$locales], $rows);

        $this->line('Dil dosyasından gelen sayfalar: privacy-page → ' . implode(', ', Translated::langFileLocales('privacy-page'))
            . ' | terms-page → ' . implode(', ', Translated::langFileLocales('terms-page')));

        foreach ($details as $type => $byLocale) {
            foreach ($byLocale as $locale => $lines) {
                $this->line("\n<comment>{$type} / {$locale}</comment> eksik:");
                foreach ($lines as $line) {
                    $this->line('  - ' . $line);
                }
            }
        }

        return self::SUCCESS;
    }

    /**
     * Sitede görünen kayıtlar: [etiket, dil → sebep|null].
     *
     * @return list<array{0: string, 1: \Closure(string): ?string}>|null
     */
    private function records(string $type): ?array
    {
        $wrap = fn ($model, string $label) => [$label, fn (string $locale) => Translated::reason($model, $locale)];

        return match ($type) {
            'blog' => Blog::published()->whereNotNull('slug')->get()->map(fn ($m) => $wrap($m, "#{$m->id} {$m->slug}"))->all(),
            'activity' => Activity::visible()->whereNotNull('slug')->get()->map(fn ($m) => $wrap($m, "#{$m->id} {$m->slug}"))->all(),
            'attraction' => Attraction::visible()->get()->map(fn ($m) => $wrap($m, "#{$m->id} {$m->slug}"))->all(),
            'shop' => ShopProduct::visible()->get()->map(fn ($m) => $wrap($m, "#{$m->id} {$m->slug}"))->all(),
            'city' => $this->cities(),
            default => null,
        };
    }

    /** @return list<array{0: string, 1: \Closure(string): ?string}> */
    private function cities(): array
    {
        $guides = CityGuide::all()->keyBy('city_id');
        $written = Translated::writtenSections(CityGuideSection::where('active', true)->with('topic')->get())->groupBy('city_id');

        return City::visible()->whereNotNull('slug')->get()->map(function (City $city) use ($guides, $written) {
            $guide = $guides->get($city->id);
            $sections = $written->get($city->id, collect());

            return ["#{$city->id} {$city->slug}", fn (string $locale) => Translated::cityReason($guide, $sections, $locale)];
        })->all();
    }
}
