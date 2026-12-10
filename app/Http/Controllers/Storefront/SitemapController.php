<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Collection;
use App\Models\Page;
use App\Models\Product;
use Illuminate\Http\Response;
use Spatie\Sitemap\Sitemap;
use Spatie\Sitemap\Tags\Url;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $sitemap = Sitemap::create();
        $baseUrl = rtrim((string) config('app.url', 'https://karimasyari.com'), '/');

        $staticPaths = ['', '/about', '/contact', '/faq', '/shipping', '/returns', '/size-guide', '/how-to-buy', '/blog', '/highlights', '/privacy'];
        $publishedPages = Page::query()
            ->where('is_published', true)
            ->select(['slug', 'updated_at'])
            ->get();

        foreach (['id', 'en'] as $lang) {
            foreach ($staticPaths as $path) {
                $sitemap->add(Url::create("{$baseUrl}/{$lang}{$path}"));
            }

            $publishedPages->each(static function (Page $page) use ($sitemap, $baseUrl, $lang, $staticPaths): void {
                $path = "/{$page->slug}";
                if (in_array($path, $staticPaths, true)) {
                    return;
                }

                $url = Url::create("{$baseUrl}/{$lang}{$path}");
                if ($page->updated_at !== null) {
                    $url->setLastModificationDate($page->updated_at);
                }
                $sitemap->add($url);
            });

            Collection::query()
                ->where('is_active', true)
                ->select(['slug', 'updated_at'])
                ->get()
                ->each(static function (Collection $collection) use ($sitemap, $baseUrl, $lang): void {
                    $url = Url::create("{$baseUrl}/{$lang}/collections/{$collection->slug}");
                    if ($collection->updated_at !== null) {
                        $url->setLastModificationDate($collection->updated_at);
                    }
                    $sitemap->add($url);
                });

            Product::query()
                ->where('is_enabled', true)
                ->select(['slug', 'updated_at'])
                ->get()
                ->each(static function (Product $product) use ($sitemap, $baseUrl, $lang): void {
                    $url = Url::create("{$baseUrl}/{$lang}/products/{$product->slug}");
                    if ($product->updated_at !== null) {
                        $url->setLastModificationDate($product->updated_at);
                    }
                    $sitemap->add($url);
                });

            Article::query()
                ->where('is_published', true)
                ->select(['slug', 'updated_at'])
                ->get()
                ->each(static function (Article $article) use ($sitemap, $baseUrl, $lang): void {
                    $url = Url::create("{$baseUrl}/{$lang}/blog/{$article->slug}");
                    if ($article->updated_at !== null) {
                        $url->setLastModificationDate($article->updated_at);
                    }
                    $sitemap->add($url);
                });
        }

        return response($sitemap->render(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }
}
