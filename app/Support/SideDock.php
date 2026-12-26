<?php

namespace App\Support;

use App\Models\SectionText;
use App\Models\Setting;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

/**
 * Yan menünün (partials/side-dock) panel ayarı: Yönetim › Site düzeni › Site kılavuzu (Setting "side_dock", JSON).
 * {"active": bool, "order": [...], "off": [...], "custom": {"c-…": {link, icon, color}}}; eklenen düğmenin adı
 * section_texts "dock_c-…". Ayar yoksa ya da bozuksa bütün hazır düğmeler varsayılan sırayla görünür.
 */
class SideDock
{
    /** Hazır düğmeler, varsayılan sırayla (panel: SiteGuide::BUILT_IN aynı anahtarlar) */
    public const BUILT_IN = ['campaigns', 'home', 'cities', 'blog', 'plan', 'weather', 'time', 'rates', 'contact', 'language', 'hotels', 'activities'];

    /** Eklenen düğmenin rengi (panel: SiteGuide::COLORS) → NavColors'taki renk */
    private const COLORS = ['red' => 'home', 'indigo' => 'cities.*', 'blue' => 'hotels.*', 'violet' => 'blog.*', 'amber' => 'weather', 'sky' => 'time', 'emerald' => 'rates', 'pink' => 'plan'];

    /** Gösterilecek düğmelerin anahtarları, sırayla; menü kapalıysa boş @return list<string> */
    public static function keys(): array
    {
        $config = self::config();
        if (($config['active'] ?? true) === false) {
            return [];
        }
        $known = [...self::BUILT_IN, ...array_keys(self::customItems($config))];
        $list = fn (string $name) => array_values(array_unique(array_intersect(array_filter(is_array($config[$name] ?? null) ? $config[$name] : [], 'is_string'), $known)));
        $order = $list('order');
        // sırada olmayan (sonradan eklenen) düğme varsayılan komşusunun arkasına
        foreach ($known as $i => $key) {
            if (!in_array($key, $order, true)) {
                $previous = $i > 0 ? array_search($known[$i - 1], $order, true) : false;
                array_splice($order, $previous === false ? 0 : $previous + 1, 0, [$key]);
            }
        }

        return array_values(array_diff($order, $list('off')));
    }

    /**
     * Panelden eklenen düğme; adı yoksa null.
     *
     * @return array{url: string, label: string, external: bool, icon: string, active: bool, color: string}|null
     */
    public static function custom(string $key): ?array
    {
        $item = self::customItems(self::config())[$key] ?? null;
        $label = $item ? (string) rescue(fn () => SectionText::texts('dock_' . $key, app()->getLocale(), ['title' => ''])['title'], '', false) : '';
        if ($label === '') {
            return null;
        }
        $external = !str_starts_with($item['link'], '/');
        $url = $external ? $item['link'] : (string) LaravelLocalization::localizeUrl($item['link']);
        $path = fn (string $value) => rawurldecode(trim((string) parse_url($value, PHP_URL_PATH), '/'));

        return [
            'url' => $url, 'label' => $label, 'external' => $external,
            'icon' => FeatureIcons::ICONS[$item['icon'] ?? ''][1] ?? FeatureIcons::ICONS['star'][1],
            'active' => !$external && !str_contains($url, '#') && $path($url) === $path(request()->url()),
            'color' => self::COLORS[$item['color'] ?? ''] ?? 'cities.*',
        ];
    }

    private static function config(): array
    {
        $config = json_decode((string) Setting::many(['side_dock'])['side_dock'], true);

        return is_array($config) ? $config : [];
    }

    /** Geçerli eklenmiş düğmeler: bağlantı site içi yol ya da http(s) (panel denetler, burada da denetlenir) */
    private static function customItems(array $config): array
    {
        return array_filter(is_array($config['custom'] ?? null) ? $config['custom'] : [], fn ($item, $key) => preg_match('/^c-[a-z0-9]{4,20}$/', (string) $key) === 1
            && is_array($item) && is_string($item['link'] ?? null) && preg_match('~^(/(?!/)|https?://)[^\s\\\\]*$~i', $item['link']) === 1, ARRAY_FILTER_USE_BOTH);
    }
}
