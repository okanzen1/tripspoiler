<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Attraction;
use App\Support\Schema;
use Illuminate\Support\Str;

/**
 * Yer sayfası: /{dil}/attractions/{slug}. O yerin biletleri (passler ve kombolar önce), ziyaret bilgileri, SSS,
 * aynı şehrin diğer yerleri. Google: TouristAttraction + bilet listesi.
 */
class AttractionController extends Controller
{
    public function show(string $slug)
    {
        $attraction = Attraction::visible()->with('city.country')->where('slug', $slug)->firstOrFail();
        \App\Support\LocalUrl::current('attractions.show', $attraction);

        // passler başta, sonra en çok talep gören (Popularity::cityOrder)
        $tickets = \App\Support\Popularity::cityOrder($attraction->activities()->visible()
            ->with(['images', 'partner', 'faqs', 'attractions' => fn ($q) => $q->visible()]))->get();

        // "Hangi bileti almalıyım?" (en az 2 seçenek; fiyat yok, yalnızca kendi ürün verimiz): App\Support\WhichTicket
        $whichTicket = \App\Support\WhichTicket::build($attraction, $tickets);

        $others = Attraction::visible()->where('city_id', $attraction->city_id)->whereKeyNot($attraction->id)
            ->orderBy('sort_order')->orderBy('id')->limit(6)->get();

        $posts = \App\Support\RelatedPosts::forPlace($attraction, $tickets->pluck('id')->all());

        $url = Schema::canonical();
        $schema = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'TouristAttraction',
            '@id' => $url . '#attraction',
            'name' => $attraction->name,
            'description' => Str::limit(trim(strip_tags((string) ($attraction->summary ?: $attraction->content))), 300),
            'url' => $url,
            'image' => $attraction->imageUrl(),
            'sameAs' => $attraction->official_url ?: null,
            'containedInPlace' => $attraction->city ? ['@type' => 'City', 'name' => $attraction->city->name] : null,
            'publicAccess' => true,
            // dateModified: sayfanın son güncellenme tarihi (yapay zekâ ve Google tazeliğe bakar)
            'subjectOf' => array_filter(['@type' => 'WebPage', '@id' => $url, 'isPartOf' => ['@id' => Schema::websiteId()], 'publisher' => Schema::organizationRef(), 'dateModified' => $attraction->updated_at?->toIso8601String()]),
        ], fn ($v) => $v !== null && $v !== '');

        // Karar cümlesi SSS şeması olarak da: yalnızca bu yerin kendi SSS'si yoksa (sayfada ikinci FAQPage olmasın)
        $whichFaq = $whichTicket && $whichTicket['recommendation']
            && !\App\Models\Faq::where('active', true)->where('attraction_id', $attraction->id)->exists()
            ? [
                '@context' => 'https://schema.org',
                '@type' => 'FAQPage',
                '@id' => $url . '#which-ticket',
                'mainEntity' => [[
                    '@type' => 'Question',
                    'name' => __('which-ticket.title', ['name' => $attraction->name]),
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $whichTicket['recommendation']],
                ]],
            ]
            : null;

        return view('attractions.show', [
            'whichTicket' => $whichTicket,
            'whichFaq' => $whichFaq,
            'attraction' => $attraction,
            'tickets' => $tickets,
            'others' => $others,
            // altta "… gezi rehberleri": bu yerden bahseden yazılar (kartlara sığmayanlar kısa liste), sonra bu yerin
            // turlarına bağlı ve aynı şehrin yazıları
            'relatedPosts' => $posts['cards'],
            'aboutPosts' => $posts['more'],
            'aboutTitle' => $posts['aboutTitle'],
            'schema' => $schema,
            'itemList' => $tickets->isNotEmpty() ? Schema::itemList($tickets->map(fn (Activity $a) => [$a->name, route('activities.show', $a->localSlug())])) : null,
            'metaTitle' => $attraction->seoTitle(),
            'metaDescription' => Str::limit(trim((string) ($attraction->meta_description ?: strip_tags((string) $attraction->summary))), 155),
        ]);
    }
}
