<?php

namespace App\Http\Controllers;

use App\Models\ShopCategory;
use App\Models\ShopProduct;
use App\Support\Shop;
use Illuminate\Http\Request;

/**
 * Mağaza (/shop): satış yapmayız; seçtiğimiz satıcıların ürünlerini tanıtırız, ziyaretçi talep gönderir.
 * Yayında ürün yoksa sayfa yoktur (anasayfaya döner) ve menüde görünmez (App\Support\Shop).
 */
class ShopController extends Controller
{
    public function index(Request $request)
    {
        if (!Shop::available()) {
            return redirect()->route('home');
        }

        $products = ShopProduct::visible()->with(['cover', 'seller', 'category'])
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('id')->get();

        // Sadece içinde ürün olan ve açık kategoriler
        $categories = ShopCategory::where('active', true)
            ->whereIn('id', $products->pluck('shop_category_id')->filter()->unique())
            ->orderBy('sort_order')->orderBy('id')->get();

        $category = $categories->firstWhere('slug', (string) $request->query('category'));

        return view('shop.index', [
            'products' => $category ? $products->where('shop_category_id', $category->id)->values() : $products,
            'total' => $products->count(),
            'categories' => $categories,
            'category' => $category,
            'counts' => $products->countBy('shop_category_id'),
        ]);
    }

    public function show(string $slug)
    {
        abort_unless(Shop::installed(), 404);

        $product = ShopProduct::firstBySlugOrFail(ShopProduct::visible()->with(['images', 'seller', 'category']), $slug);

        // Bu dilin adresi başka: kalıcı yönlendirme
        if ($product->localSlug() !== $slug) {
            return redirect()->to(route('shop.show', $product->localSlug()), 301);
        }
        \App\Support\LocalUrl::current('shop.show', $product);

        $locale = app()->getLocale();
        $name = $product->name;
        $metaTitle = \App\Support\SeoYear::add($product->getTranslation('meta_title', $locale) ?: $name . ' | TripSpoiler Shop');
        $metaDescription = $product->getTranslation('meta_description', $locale)
            ?: \Illuminate\Support\Str::limit(trim(strip_tags((string) $product->description)), 155) ?: __('shop-page.meta_description');

        // Aynı kategoriden (yoksa herhangi) başka ürünler
        $related = ShopProduct::visible()->with(['cover', 'seller'])->whereKeyNot($product->id)
            ->orderByDesc('is_featured')->orderBy('sort_order')->orderBy('id')->limit(60)->get()
            ->sortBy(fn ($other) => $product->shop_category_id && $other->shop_category_id === $product->shop_category_id ? 0 : 1)
            ->take(4)->values();

        return view('shop.show', compact('product', 'related', 'metaTitle', 'metaDescription'));
    }
}
