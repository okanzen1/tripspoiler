<?php

namespace App\Console\Commands;

use App\Http\Controllers\BlogController;
use App\Http\Controllers\CityController;
use App\Models\Activity;
use App\Models\Attraction;
use App\Models\Blog;
use App\Models\City;
use App\Models\CityGuideSection;
use App\Support\HomeSections;
use App\Support\InternalLinks;
use App\Support\PageSections;
use App\Support\Popularity;
use App\Support\RelatedPosts;
use App\Support\SiteSections;
use App\View\Components\MostPopularActivities;
use App\View\Components\MostPopularBlog;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * İç bağlantı haritası: her dizine girecek sayfanın kaç sayfadan bağlantı aldığı ve ana sayfadan kaç tıkta ulaşıldığı.
 * Siteye istek atılmaz (canlıda da güvenle çalışır): bağlantılar sayfaların kullandığı aynı sorgulardan / yardımcılardan
 * (InternalLinks, RelatedPosts, MostPopularBlog, PageSections…) İngilizce sayfalar için hesaplanır.
 *
 * Kurallar (Google'ın gördüğü, JavaScript'siz HTML):
 * - Şehir seçicileri (city-select) ve ana sayfanın "Şu an popüler" kartları tarayıcıda çizilir: sayılmaz.
 * - Ana sayfanın popüler aktiviteleri her 30 dk karışır (şehir sırası rastgele): sayılmaz (sonuç alt sınırdır).
 * - Hava durumu bölümündeki aktivite önerileri havaya göre değişir: sayılmaz.
 * - Üst menü + alt bilgi (her sayfada) derinliğe sayılır, "bağlantı alan" sayısına sayılmaz.
 * - /cities bütün şehirleri listeler (App\Support\CityDirectory; eskiden tek şehre yönleniyordu).
 *
 *   php artisan seo:link-graph                 özet + storage/app/link-graph.csv
 *   php artisan seo:link-graph --show=20       en zayıf 20 sayfayı da yaz
 */
class LinkGraph extends Command
{
    protected $signature = 'seo:link-graph
        {--max-depth=3 : bundan derin sayfalar işaretlenir}
        {--show=10 : en az bağlantı alan / en derin kaç sayfa listelensin}
        {--csv=link-graph.csv : storage/app altındaki dosya adı}
        {--edges : bağlantıları da yaz (storage/app/link-graph-edges.csv: kaynak → hedef)}';

    protected $description = 'İç bağlantı haritası: her sayfanın bağlantı aldığı sayfa sayısı ve ana sayfadan tık derinliği (veritabanından, istek atmadan)';

    /** @var array<string, array{type: string, id: ?int, path: string, sitemap: bool, label: string}> */
    private array $nodes = [];

    /** @var array<string, array<string, true>> kaynak → hedefler (içerik bağlantıları) */
    private array $edges = [];

    /** @var array<string, int> yönlendirme: kaynak → hedef (tık sayılmaz) */
    private array $redirects = [];

    /** Her sayfadaki üst menü / alt bilgi bağlantıları */
    private const NAV = ['page:home', 'page:activities', 'page:cities', 'page:blog'];

    /** @var array<string, string> yol (dil öneksiz) → düğüm */
    private array $byPath = [];

    public function handle(): int
    {
        app()->setLocale('en');
        $started = microtime(true);

        $this->collectNodes();
        $this->info('Sayfalar: ' . count($this->nodes) . ' — bağlantılar hesaplanıyor…');
        $this->collectEdges();

        [$inlinks, $depth] = $this->measure();
        $this->report($inlinks, $depth);

        $this->line(sprintf('Süre: %.1f sn', microtime(true) - $started));

        return self::SUCCESS;
    }

    // ---- Düğümler ---------------------------------------------------------------------------------------------

    private function add(string $key, string $type, ?int $id, string $path, bool $sitemap, string $label): void
    {
        $path = '/' . trim($path, '/');
        $this->nodes[$key] = ['type' => $type, 'id' => $id, 'path' => $path, 'sitemap' => $sitemap, 'label' => $label];
        $this->byPath[$path] = $key;
    }

    /** route() konsolda dil öneksiz adres üretir: yalnızca yolu al */
    private static function path(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return '/' . trim($path, '/') . ($query !== '' ? '?' . $query : '');
    }

    private function collectNodes(): void
    {
        $this->add('page:home', 'hub', null, self::path(route('home')), true, 'Home');
        $this->add('page:blog', 'hub', null, self::path(route('blog.index')), true, 'Blog');
        $this->add('page:news', 'hub', null, self::path(route('blog.news')), true, 'Travel News');
        $this->add('page:activities', 'hub', null, self::path(route('activities.index')), true, 'Activities');
        $this->add('page:cities', 'hub', null, self::path(route('cities.index')), true, 'Cities');

        $blogCities = InternalLinks::blogCities()->pluck('id')->flip();
        foreach (City::visible()->whereNotNull('slug')->get() as $city) {
            $this->add("city:{$city->id}", 'city', $city->id, self::path(route('cities.show', ['slug' => $city->slug])), true, $city->name);
            $this->add("bloglist:{$city->id}", 'blog-list', $city->id, self::path(route('blog.city', ['city' => $city->slug])), $blogCities->has($city->id), $city->name . ' blog');
            $this->add("actlist:{$city->id}", 'activity-list', $city->id, self::path(InternalLinks::activitiesUrl($city)), false, $city->name . ' things to do');
            // eski ?city= adresi de aynı listeye gider (temiz adres gelince yönlenir)
            $this->byPath[self::path(route('activities.index', ['city' => $city->slug]))] = "actlist:{$city->id}";
        }
        foreach (Attraction::visible()->get(['id', 'slug', 'name']) as $place) {
            $this->add("place:{$place->id}", 'attraction', $place->id, self::path(route('attractions.show', ['slug' => $place->slug])), true, (string) $place->name);
        }
        foreach (Blog::published()->whereNotNull('slug')->get(['id', 'slug', 'slugs', 'title']) as $post) {
            $this->add("post:{$post->id}", 'blog', $post->id, self::path(route('blog.show', ['slug' => $post->localSlug('en')])), true, (string) $post->getTranslation('title', 'en'));
            foreach ((array) $post->slugs as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $this->byPath[self::path(route('blog.show', ['slug' => $slug]))] ??= "post:{$post->id}";
                }
            }
            $this->byPath[self::path(route('blog.show', ['slug' => $post->slug]))] ??= "post:{$post->id}";
        }
        foreach (Activity::visible()->whereNotNull('slug')->get(['id', 'slug', 'slugs', 'name']) as $activity) {
            $this->add("act:{$activity->id}", 'activity', $activity->id, self::path(route('activities.show', ['slug' => $activity->localSlug('en')])), true, (string) $activity->getTranslation('name', 'en'));
            foreach ([...array_values((array) $activity->slugs), $activity->slug] as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $this->byPath[self::path(route('activities.show', ['slug' => $slug]))] ??= "act:{$activity->id}";
                }
            }
        }
    }

    // ---- Bağlantılar ------------------------------------------------------------------------------------------

    private function link(string $from, ?string $to): void
    {
        if ($to !== null && isset($this->nodes[$to]) && $to !== $from) {
            $this->edges[$from][$to] = true;
        }
    }

    /** @param  iterable<string|null>  $targets */
    private function links(string $from, iterable $targets): void
    {
        foreach ($targets as $to) {
            $this->link($from, $to);
        }
    }

    /** Adres → düğüm (dil öneki, alan adı ve #parça atılır) */
    private function resolve(string $href): ?string
    {
        $host = parse_url($href, PHP_URL_HOST);
        if ($host && !in_array(preg_replace('/^www\./', '', $host), array_unique([preg_replace('/^www\./', '', (string) parse_url(config('app.url'), PHP_URL_HOST)), 'tripspoiler.com']), true)) {
            return null;
        }
        $path = '/' . trim((string) parse_url($href, PHP_URL_PATH), '/');
        $locales = array_keys(LaravelLocalization::getSupportedLocales());
        $path = preg_replace('#^/(' . implode('|', array_map('preg_quote', $locales)) . ')(?=/|$)#', '', $path) ?: '/';
        $query = (string) parse_url($href, PHP_URL_QUERY);
        parse_str($query, $params);
        if ($path === '/activities' && !empty($params['city'])) {
            $path .= '?city=' . $params['city'];
        }

        return $this->byPath['/' . trim($path, '/')] ?? $this->byPath[$path] ?? null;
    }

    /** HTML içindeki <a href> bağlantıları (yazı metni, rehber alanı, yer / aktivite anlatımı) */
    private function htmlLinks(string $from, ?string $html): void
    {
        if (!$html || !preg_match_all('/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\']/i', $html, $m)) {
            return;
        }
        foreach ($m[1] as $href) {
            $this->link($from, $this->resolve(html_entity_decode($href)));
        }
    }

    private function cityKey(?City $city, string $prefix = 'city'): ?string
    {
        return $city ? "{$prefix}:{$city->id}" : null;
    }

    /** @param  Collection<int, Blog>|iterable  $posts */
    private static function postKeys(iterable $posts): array
    {
        return collect($posts)->map(fn ($post) => "post:{$post->id}")->all();
    }

    private static function actKeys(iterable $activities): array
    {
        return collect($activities)->map(fn ($activity) => "act:{$activity->id}")->all();
    }

    private static function placeKeys(iterable $places): array
    {
        return collect($places)->map(fn ($place) => "place:{$place->id}")->all();
    }

    /** InternalLinks::cityLinks adresleri → düğümler */
    private function cityLinkKeys(City $city): array
    {
        return array_map(fn ($link) => $this->resolve($link[0]), InternalLinks::cityLinks($city));
    }

    private function collectEdges(): void
    {
        $guideCities = City::visible()->whereIn('id', CityController::guideCityIds())->orderByDesc('population')->get();
        // şehir sayfasındaki seçici (CityController::show)
        $pickerCities = City::visible()->whereIn('id', InternalLinks::hubCityIds())->get(['id']);

        $this->home($guideCities);
        // şehirler sayfası: her şehir rehberi + yapılacaklar + yazı listesi (resources/views/cities/index)
        $this->cityDirectory();

        [$listCities] = BlogController::listCities();
        $this->blogList('page:blog', $listCities->first(), true);
        foreach ($listCities as $city) {
            $this->blogList("bloglist:{$city->id}", $city, false);
        }
        $this->news();

        $actCities = City::visible()->whereHas('activities', fn ($q) => $q->active())->withCount(['activities' => fn ($q) => $q->active()])->orderByDesc('population')->get();
        $this->activityList('page:activities', $actCities->first());
        foreach ($actCities as $city) {
            $this->activityList("actlist:{$city->id}", $city);
        }

        $bar = $this->output->createProgressBar(count($this->nodes));
        foreach (City::visible()->whereNotNull('slug')->withCount(['activities' => fn ($q) => $q->active(), 'blogs' => fn ($q) => $q->published()])->get() as $city) {
            $this->city($city, $guideCities, $pickerCities);
            $bar->advance();
        }
        foreach (Attraction::visible()->with('city')->get() as $place) {
            $this->place($place);
            $bar->advance();
        }
        foreach (Blog::published()->whereNotNull('slug')->with('city')->get() as $post) {
            $this->post($post);
            $bar->advance();
        }
        foreach (Activity::visible()->whereNotNull('slug')->with('city')->get() as $activity) {
            $this->activity($activity);
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
    }

    /** Şehirler sayfası (App\Support\CityDirectory): şehir rehberi, varsa yapılacaklar ve yazı listesi */
    private function cityDirectory(): void
    {
        foreach (\App\Support\CityDirectory::build()['groups'] as $countries) {
            foreach ($countries as $country) {
                foreach ($country->cities as $row) {
                    $this->link('page:cities', "city:{$row->city->id}");
                    if ($row->things > 0) {
                        $this->link('page:cities', "actlist:{$row->city->id}");
                    }
                    if ($row->guides > 0) {
                        $this->link('page:cities', "bloglist:{$row->city->id}");
                    }
                }
            }
        }
    }

    /** Ana sayfa: hero düğmeleri + panelde açık bölümler (resources/views/home.blade.php) */
    private function home(Collection $guideCities): void
    {
        $this->links('page:home', ['page:activities', 'page:cities']);
        foreach (HomeSections::order() as $section) {
            match ($section) {
                'city_entry' => $this->cityEntry('page:home', null, $guideCities),
                'blog' => SiteSections::enabled('blog') ? $this->links('page:home', ['page:blog', ...self::postKeys((new MostPopularBlog())->blogs())]) : null,
                'intro' => $this->links('page:home', ['page:cities', 'page:blog', 'page:activities']),
                default => null, // popular: karışık (sayılmaz); features / steps / reviews / faq / social: içerik bağlantısı yok
            };
        }
    }

    /** components/city-entry-section: odak şehir + rehberi olan ilk 12 şehir + "tüm şehirler" */
    private function cityEntry(string $from, ?int $cityId, Collection $guideCities): void
    {
        if (!SiteSections::enabled('city_entry')) {
            return;
        }
        $focus = $cityId ? City::visible()->find($cityId) : null;
        $cities = $guideCities->take(12);
        if ($focus) {
            $cities = $cities->reject(fn ($c) => $c->is($focus))->prepend($focus)->take(12);
        }
        $this->links($from, [$focus ? "city:{$focus->id}" : 'page:cities', 'page:cities', ...$cities->map(fn ($c) => "city:{$c->id}")]);
        $this->link($from, $focus ? $this->resolve(PageSections::activitiesLink(['city' => $focus->slug])) : 'page:activities');
    }

    /** components/page-sections: bölümlerin içerik bağlantıları (hava durumu önerileri hariç, bkz. sınıf açıklaması) */
    private function sections(string $from, string $page, ?int $cityId, ?Activity $activity = null, ?City $city = null, Collection $guideCities = new Collection()): void
    {
        $cityId ??= $activity?->city_id;
        foreach (PageSections::content($page) as $section) {
            if ($section === 'city_places' && $city) {
                $this->cityPlaces($from, $city);
            } elseif (str_starts_with($section, 'guide:') && $city) {
                $guide = CityGuideSection::where('city_id', $city->id)->where('topic_id', (int) substr($section, 6))->where('active', true)->first();
                if ($guide && $guide->isWritten()) {
                    $this->htmlLinks($from, (string) $guide->getTranslation('content', 'en'));
                }
            } elseif ($section === 'popular') {
                // ilk 8 kart sayfayla gelir, kalanı tarayıcıda çizilir
                $list = $activity
                    ? (new MostPopularActivities('similar', $activity->id, 12, $activity->city_id, $activity->id, false))->items()
                    : ($cityId ? (new MostPopularActivities('city', $cityId, 12, $cityId))->items() : collect());
                $this->links($from, self::actKeys(collect($list)->take(8)));
            } elseif ($section === 'blog' && SiteSections::enabled('blog')) {
                $blogs = $activity ? (new MostPopularBlog($activity->city_id, $activity->id))->blogs() : ($cityId ? (new MostPopularBlog($cityId))->blogs() : collect());
                if ($blogs->isNotEmpty()) {
                    $this->links($from, ['page:blog', ...self::postKeys($blogs)]);
                }
            } elseif ($section === 'city_entry') {
                $this->cityEntry($from, $cityId, $guideCities->isNotEmpty() ? $guideCities : City::visible()->whereIn('id', CityController::guideCityIds())->orderByDesc('population')->get());
            } elseif ($section === 'intro') {
                $this->links($from, ['page:cities', 'page:blog', 'page:activities']);
            }
        }
    }

    /** components/city-places: bütün yerler + pass / kombo karşılaştırması (ilk 6 yerden birini içeren, en az 2 ürün) */
    private function cityPlaces(string $from, City $city): void
    {
        $places = Attraction::visible()->where('city_id', $city->id)->orderBy('sort_order')->orderBy('id')->get(['id']);
        $this->links($from, self::placeKeys($places));
        $columns = $places->take(6)->pluck('id');
        $bundles = Activity::visible()->where('city_id', $city->id)->whereIn('type', ['pass', 'package'])->with('attractions:id')->get()
            ->filter(fn ($a) => $a->attractions->whereIn('id', $columns)->isNotEmpty());
        if ($bundles->count() >= 2) {
            $this->links($from, self::actKeys($bundles));
        }
    }

    /** /blog ve /blog/city/{şehir} (blog/index.blade.php) */
    private function blogList(string $from, ?City $city, bool $index): void
    {
        // sayfa yolunun son halkası (şehir) bu sayfanın kendisi: bağlantısız görünür
        $this->link($from, 'page:blog');
        if (Blog::published()->news()->exists()) {
            $this->link($from, 'page:news');
        }
        if ($city) {
            if ($city->activities_count) {
                $this->link($from, $this->resolve(route('activities.index', ['city' => $city->slug])));
            }
            if (InternalLinks::hubHasContent($city)) {
                $this->link($from, "city:{$city->id}");
            }
        }
        $this->links($from, self::postKeys(Blog::published()->forCity($city?->id)->get(['blogs.id'])));
        if ($index) {
            $this->links($from, InternalLinks::blogCities()->map(fn ($c) => "bloglist:{$c->id}"));
        }
        $this->sections($from, 'blog', $city?->id);
    }

    private function news(): void
    {
        $this->links('page:news', ['page:blog', ...self::postKeys(Blog::published()->news()->get(['blogs.id']))]);
        $this->sections('page:news', 'blog', null);
    }

    /** /activities ve şehrin aktivite listesi (activities/index.blade.php) */
    private function activityList(string $from, ?City $city): void
    {
        $this->link($from, 'page:activities');
        if (!$city) {
            return;
        }
        $this->links($from, self::actKeys(Popularity::cityOrder(Activity::visible()->where('city_id', $city->id))->get(['activities.id'])));
        if (in_array($city->id, CityController::guideCityIds(), true)) {
            $this->link($from, "city:{$city->id}");
        }
        if (Blog::published()->where('city_id', $city->id)->exists()) {
            $this->link($from, "bloglist:{$city->id}");
        }
        $this->sections($from, 'activities', $city->id);
    }

    /** cities/show.blade.php */
    private function city(City $city, Collection $guideCities, Collection $pickerCities): void
    {
        $from = "city:{$city->id}";
        $this->link($from, 'page:cities');
        if ($pickerCities->count() > 1) {
            $this->links($from, $pickerCities->map(fn ($c) => "city:{$c->id}"));
        }
        if ($city->activities_count) {
            $this->link($from, "actlist:{$city->id}");
        }
        if ($city->blogs_count) {
            $this->link($from, "bloglist:{$city->id}");
        }
        $this->sections($from, 'cities', $city->id, null, $city, $guideCities);

        // Keşfet kutusu: boş grup (ve "tümünü gör" bağlantısı) görünmez (partials/link-groups)
        $explore = InternalLinks::cityExplore($city);
        $this->links($from, [...self::actKeys($explore['activities']), ...self::placeKeys($explore['places']), ...self::postKeys($explore['posts'])]);
        if ($explore['activities']->isNotEmpty()) {
            $this->link($from, $this->resolve(InternalLinks::activitiesUrl($city)));
        }
        if ($explore['posts']->isNotEmpty() && InternalLinks::hasBlogList($city)) {
            $this->link($from, "bloglist:{$city->id}");
        }
    }

    /** attractions/show.blade.php */
    private function place(Attraction $place): void
    {
        $from = "place:{$place->id}";
        $tickets = $place->activities()->visible()->get(['activities.id']);
        $this->links($from, [$this->cityKey($place->city), ...self::actKeys($tickets)]);
        $this->links($from, self::placeKeys(Attraction::visible()->where('city_id', $place->city_id)->whereKeyNot($place->id)->orderBy('sort_order')->orderBy('id')->limit(6)->get(['id'])));
        if ($place->city) {
            $this->links($from, $this->cityLinkKeys($place->city));
        }
        $posts = RelatedPosts::forPlace($place, $tickets->pluck('id')->all());
        if ($posts['cards']->isNotEmpty()) {
            $this->links($from, [...self::postKeys($posts['cards']), ...self::postKeys($posts['more'])]);
            if ($place->city && InternalLinks::hasBlogList($place->city)) {
                $this->link($from, "bloglist:{$place->city_id}");
            }
        }
        $this->htmlLinks($from, (string) $place->getTranslation('content', 'en'));
    }

    /** blog/show.blade.php */
    private function post(Blog $post): void
    {
        $from = "post:{$post->id}";
        $this->links($from, ['page:blog', $this->cityKey($post->city, 'bloglist') ?? 'page:blog']);
        $this->links($from, self::actKeys(InternalLinks::postActivities($post)));
        $this->htmlLinks($from, InternalLinks::linkedContent($post, 'en', false));

        $explore = InternalLinks::postExplore($post);
        if ($post->city) {
            $this->links($from, $this->cityLinkKeys($post->city));
        }
        $this->links($from, [...self::placeKeys($explore['places']), ...self::postKeys($explore['about']), ...self::postKeys($explore['related'])]);
        $this->sections($from, 'post', $post->city_id);
    }

    /** activities/show.blade.php */
    private function activity(Activity $activity): void
    {
        $from = "act:{$activity->id}";
        $this->links($from, ['page:activities', $this->cityKey($activity->city, 'actlist'), $this->cityKey($activity->city)]);
        $this->links($from, self::placeKeys($activity->attractions()->visible()->get(['attractions.id'])));
        $this->links($from, self::actKeys(Popularity::cityOrder(Activity::visible()->where('city_id', $activity->city_id)->whereKeyNot($activity->id))->limit(4)->get(['activities.id'])));
        $this->sections($from, 'activity', $activity->city_id, $activity);
        $posts = RelatedPosts::forActivity($activity);
        if ($posts->isNotEmpty()) {
            $this->links($from, self::postKeys($posts));
            if ($activity->city && InternalLinks::hasBlogList($activity->city)) {
                $this->link($from, "bloglist:{$activity->city_id}");
            }
        }
        $this->htmlLinks($from, (string) $activity->getTranslation('description', 'en'));
    }

    // ---- Ölçüm ------------------------------------------------------------------------------------------------

    /**
     * @return array{0: array<string, int>, 1: array<string, int>}  [bağlantı veren sayfa sayısı, ana sayfadan tık]
     */
    private function measure(): array
    {
        $inlinks = array_fill_keys(array_keys($this->nodes), 0);
        foreach ($this->edges as $from => $targets) {
            // yönlendirme bağlantı sayılmaz (/cities → varsayılan şehir)
            if (isset($this->redirects[$from])) {
                continue;
            }
            foreach (array_keys($targets) as $to) {
                $inlinks[$to]++;
            }
        }

        // derinlik: üst menü her sayfada; yönlendirme 0 tık (0-1 BFS)
        $depth = ['page:home' => 0];
        $queue = new \SplDoublyLinkedList();
        $queue->push('page:home');
        while (!$queue->isEmpty()) {
            $from = $queue->shift();
            $targets = [...array_keys($this->edges[$from] ?? []), ...self::NAV];
            foreach ($targets as $to) {
                $cost = isset($this->redirects[$from]) ? 0 : 1;
                $d = $depth[$from] + $cost;
                if (!isset($depth[$to]) || $d < $depth[$to]) {
                    $depth[$to] = $d;
                    $cost === 0 ? $queue->unshift($to) : $queue->push($to);
                }
            }
        }

        return [$inlinks, $depth];
    }

    private function report(array $inlinks, array $depth): void
    {
        $max = (int) $this->option('max-depth');
        $rows = [];
        $types = [];
        foreach ($this->nodes as $key => $node) {
            $d = $depth[$key] ?? null;
            $flags = array_filter([
                $node['sitemap'] && $inlinks[$key] === 0 && $key !== 'page:home' ? 'orphan' : null,
                $d === null ? 'unreachable' : ($d > $max ? 'deep' : null),
            ]);
            $rows[] = [$node['type'], $node['id'], $node['path'], $node['sitemap'] ? 1 : 0, $inlinks[$key], $d ?? '', implode(' ', $flags), $node['label']];

            if (!$node['sitemap']) {
                continue;
            }
            $t = &$types[$node['type']];
            $t['pages'] = ($t['pages'] ?? 0) + 1;
            $t['in'][] = $inlinks[$key];
            $t['orphan'] = ($t['orphan'] ?? 0) + ($inlinks[$key] === 0 && $key !== 'page:home' ? 1 : 0);
            $t['deep'] = ($t['deep'] ?? 0) + ($d !== null && $d > $max ? 1 : 0);
            $t['unreachable'] = ($t['unreachable'] ?? 0) + ($d === null ? 1 : 0);
            $t['depths'][] = $d ?? 99;
            unset($t);
        }

        $table = [];
        $total = ['pages' => 0, 'orphan' => 0, 'deep' => 0, 'unreachable' => 0];
        foreach ($types as $type => $t) {
            sort($t['in']);
            $table[] = [$type, $t['pages'], $t['in'][0], $t['in'][intdiv(count($t['in']), 2)], round(array_sum($t['in']) / count($t['in']), 1),
                $t['orphan'], max($t['depths']) === 99 ? '∞' : max($t['depths']), $t['deep'], $t['unreachable']];
            foreach ($total as $k => $v) {
                $total[$k] += $t[$k];
            }
        }
        $this->table(['Tür', 'Sayfa (haritada)', 'En az bağlantı', 'Ortanca', 'Ortalama', 'Yetim (0)', 'En derin', "Derin (>{$max})", 'Ulaşılamaz'], $table);
        $this->line(sprintf('Toplam: %d sayfa · yetim %d · derin (>%d tık) %d · ulaşılamaz %d', $total['pages'], $total['orphan'], $max, $total['deep'], $total['unreachable']));

        $show = (int) $this->option('show');
        if ($show > 0) {
            $weak = collect($rows)->filter(fn ($r) => $r[3] === 1)->sortBy([[4, 'asc'], [5, 'desc']])->take($show);
            $this->table(['Tür', 'id', 'Adres', 'Harita', 'Bağlantı', 'Tık', 'İşaret', 'Ad'], $weak->map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], mb_strimwidth((string) $r[7], 0, 40, '…')])->all());
        }

        $file = storage_path('app/' . basename((string) $this->option('csv')));
        $out = fopen($file, 'w');
        fputcsv($out, ['type', 'id', 'url', 'in_sitemap', 'inlinks', 'depth', 'flags', 'label'], escape: '');
        foreach ($rows as $row) {
            $row[2] = LaravelLocalization::getLocalizedURL('en', $row[2], [], true);
            fputcsv($out, $row, escape: '');
        }
        fclose($out);
        $this->info("CSV: {$file}");

        if ($this->option('edges')) {
            $file = storage_path('app/link-graph-edges.csv');
            $out = fopen($file, 'w');
            fputcsv($out, ['from', 'to'], escape: '');
            $url = fn ($key) => LaravelLocalization::getLocalizedURL('en', $this->nodes[$key]['path'], [], true);
            foreach ($this->edges as $from => $targets) {
                foreach (array_keys($targets) as $to) {
                    fputcsv($out, [$url($from), $url($to)], escape: '');
                }
            }
            fclose($out);
            $this->info("Bağlantılar: {$file}");
        }
    }
}
