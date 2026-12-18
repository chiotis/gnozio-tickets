<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Models\Page;
use App\Services\Content\Markdown;

/** Site pages from content/pages/<slug>.md (edited in Admin → Pages), plus sitemap.xml and robots.txt. */
final class PageController
{
    public function terms(Request $request): Response
    {
        return $this->page('terms');
    }

    public function privacy(Request $request): Response
    {
        return $this->page('privacy');
    }

    /** A page the vendor added in Admin → Pages, at /p/<slug>. Built-in pages keep their own URL. */
    public function show(Request $request, string $slug): Response
    {
        if (in_array($slug, Page::BUILTIN, true)) {
            return Response::redirect('/' . $slug, 301);
        }
        return $this->page($slug);
    }

    private function page(string $slug): Response
    {
        $page = Page::find($slug);
        if ($page === null || !$page['exists'] || !Page::hasText($page)) {
            return App::notFound();
        }
        return Response::view('public/page', [
            'pageTitle' => Page::title($page),
            'html' => Markdown::toHtml(tr($page['body'])),
        ], 'public');
    }

    public function sitemap(Request $request): Response
    {
        $urls = [absolute_url('/')];
        foreach (Event::published()['upcoming'] as $event) {
            $urls[] = absolute_url('/e/' . $event['slug']);
        }
        foreach (Page::footer() as $page) {
            $urls[] = absolute_url(Page::url($page['slug']));
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $loc) {
            $xml .= '  <url><loc>' . e($loc) . "</loc></url>\n";
        }
        return Response::text($xml . "</urlset>\n", 'application/xml; charset=UTF-8');
    }

    public function robots(Request $request): Response
    {
        return Response::text("User-agent: *\nDisallow: /admin\nDisallow: /account\n\nSitemap: " . absolute_url('/sitemap.xml') . "\n");
    }
}
