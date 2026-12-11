<?php

declare(strict_types=1);

namespace App\Controllers\Public;

use App\Core\App;
use App\Core\Request;
use App\Core\Response;
use App\Models\Event;
use App\Services\Content\FrontMatter;
use App\Services\Content\Markdown;

/** Simple pages from content/pages/<name>.md, plus sitemap.xml and robots.txt. */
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

    private function page(string $name): Response
    {
        $file = CONTENT_PATH . '/pages/' . $name . '.md';
        if (!is_file($file)) {
            return App::notFound();
        }
        [$data, $body] = FrontMatter::parse((string) file_get_contents($file));
        $sections = Event::aboutSections($body);
        return Response::view('public/page', [
            'pageTitle' => tr($data['title'] ?? ucfirst($name)),
            'html' => Markdown::toHtml(tr($sections)),
        ], 'public');
    }

    public function sitemap(Request $request): Response
    {
        $urls = [absolute_url('/')];
        foreach (Event::published()['upcoming'] as $event) {
            $urls[] = absolute_url('/e/' . $event['slug']);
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
