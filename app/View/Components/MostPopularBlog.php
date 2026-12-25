<?php

namespace App\View\Components;

use App\Models\Blog;
use App\Models\City;
use App\Models\SectionText;
use App\Models\Setting;
use Illuminate\View\Component;

/**
 * Blog bölümü (panel > Site ayarları > Blog bölümü): başlık, öne çıkan 3 yazı ve bülten kutusu.
 * Şehir sayfasında ($cityId) o şehrin en yeni yazıları; anasayfada paneldeki seçim, yoksa en yeniler.
 */
class MostPopularBlog extends Component
{
    public function __construct(public $cityId = null, public ?int $activityId = null, public bool $stayFirst = false) {}

    /**
     * Bölümde gösterilen 3 yazı (seo:link-graph de bunu okur).
     *
     * @return \Illuminate\Support\Collection<int, Blog>
     */
    public function blogs(): \Illuminate\Support\Collection
    {
        $query = Blog::published()->with('city');

        if ($this->activityId) {
            // Aktivite detayı: o aktiviteye bağlanan yazılar, yoksa şehrin yazıları
            $blogs = (clone $query)->whereHas('activities', fn ($q) => $q->whereKey($this->activityId))->limit(3)->get();
            if ($blogs->isEmpty() && $this->cityId) {
                $blogs = (clone $query)->forCity((int) $this->cityId)->latest('published_at')->limit(3)->get();
            }
        } elseif ($this->cityId && $this->stayFirst) {
            // Oteller sayfası: "nerede kalınır" yazıları başta, sonra en yeniler (önce yalnızca başlıklara bakılır)
            $ids = (clone $query)->setEagerLoads([])->forCity((int) $this->cityId)->latest('published_at')->get(['id', 'title'])
                ->sortByDesc(fn ($blog) => \App\Support\TravelLinks::isStayPost($blog))->take(3)->pluck('id')->all();
            $blogs = (clone $query)->whereIn('id', $ids)->get()->sortBy(fn ($blog) => array_search($blog->id, $ids))->values();
        } elseif ($this->cityId) {
            $blogs = (clone $query)->forCity((int) $this->cityId)->latest('published_at')->limit(3)->get();
        } else {
            $ids = array_values(array_filter(array_map('intval', explode(',', (string) Setting::many(['home_blog_ids'])['home_blog_ids']))));
            $blogs = $ids
                ? (clone $query)->whereIn('id', $ids)->get()->sortBy(fn ($blog) => array_search($blog->id, $ids))->values()
                : collect();
            // Seçilen yazı 3'ten azsa en yenilerle tamamlanır
            if ($blogs->count() < 3) {
                $blogs = $blogs->concat((clone $query)->whereNotIn('id', $blogs->pluck('id'))->latest('published_at')->limit(3 - $blogs->count())->get());
            }
        }

        return $blogs;
    }

    public function render()
    {
        if (!\App\Support\SiteSections::enabled('blog')) {
            return '';
        }

        $locale = app()->getLocale();
        $blogs = $this->blogs();

        if ($blogs->isEmpty()) {
            return '';
        }

        $texts = SectionText::texts('blog', $locale, [
            'eyebrow' => __('most-popular-blog.eyebrow'),
            'title' => __('most-popular-blog.title'),
            'title_highlight' => __('most-popular-blog.title_highlight'),
            'description' => __('most-popular-blog.desc'),
        ]);

        // Şehir sayfası: "Rehberler: Istanbul"
        if ($this->cityId && $city = City::find($this->cityId)) {
            $texts['title'] = __('most-popular-blog.city_title');
            $texts['title_highlight'] = $city->name;
        }

        return view('components.most-popular-blog', [
            'blogs' => $blogs,
            'texts' => $texts,
            // newsletter: title = başlık, description = açıklama, eyebrow = buton yazısı
            'newsletter' => SectionText::texts('newsletter', $locale, [
                'title' => __('newsletter-subscribe.title'),
                'description' => __('newsletter-subscribe.desc'),
                'eyebrow' => __('newsletter-subscribe.button'),
            ]),
        ]);
    }
}
