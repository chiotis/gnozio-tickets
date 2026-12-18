<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventForm;
use App\Services\Media\ImageService;

test('home lists published events only', function () {
    installed_app();
    sample_event();
    sample_event(['slug' => 'secret', 'status' => 'draft', 'title' => ['el' => 'Μυστικό', 'en' => 'Secret']]);
    $_SESSION['locale'] = 'en';
    $home = http('GET', '/');
    assert_same(200, $home->status);
    assert_contains('Island Fest', $home->body);
    assert_contains('/e/island-fest', $home->body);
    assert_false(str_contains($home->body, 'Secret'));
});

test('event page: blocks, booking button, SEO and social tags', function () {
    installed_app();
    sample_event([
        'faq' => [['q' => ['el' => 'Πού;', 'en' => 'Where?'], 'a' => ['el' => 'Στη Νάξο', 'en' => 'On Naxos']]],
        'schedule' => [['date' => '2027-06-20', 'time' => '20:00', 'title' => ['el' => 'Πάρτι', 'en' => 'Party'], 'description' => [], 'location' => []]],
        'policies' => ['el' => '', 'en' => 'No refunds after May.'],
        'organiser' => ['name' => 'Dance Co', 'logo' => null, 'text' => ['el' => '', 'en' => ''], 'email' => 'hi@dance.test', 'phone' => '', 'links' => ['https://dance.test']],
        'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
        'starts_at' => '2027-06-20T13:00:00Z',
        'ends_at' => '2027-06-25T20:00:00Z',
        'blocks' => array_map(fn ($t) => ['type' => $t, 'enabled' => true], Event::BLOCKS),
    ]);
    EventForm::save('island-fest', EventForm::starter());
    $_SESSION['locale'] = 'en';
    $page = http('GET', '/e/island-fest')->body;
    foreach (['Welcome <strong>all</strong>.', 'Where?', 'Party', 'No refunds after May.', 'Dance Co', 'from €95', 'Get directions',
        'href="/e/island-fest/book"', 'openstreetmap.org/export/embed.html', 'data-embed="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ'] as $needle) {
        assert_contains($needle, $page);
    }
    assert_false(str_contains($page, '<iframe src="https://www.youtube'), 'video loads only on click');
    assert_contains('<link rel="canonical" href="https://tickets.example.com/e/island-fest">', $page);
    assert_contains('<meta property="og:title" content="Island Fest">', $page);
    assert_contains('<meta name="description" content="Five days of dance.">', $page);
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $page, $m);
    $ld = json_decode($m[1], true);
    assert_same('Event', $ld['@type']);
    assert_same('95.00', $ld['offers']['price']);
    assert_same('EUR', $ld['offers']['priceCurrency']);
    assert_contains('+03:00', $ld['startDate'], 'Athens summer time');
    assert_contains("--accent:#0f766e", $page);
});

test('event page: the accent style carries the CSP nonce', function () {
    installed_app();
    sample_event();
    $res = http('GET', '/e/island-fest');
    assert_contains('<style nonce="' . e(\App\Core\Csp::nonce()) . '">', $res->body);
    assert_contains("'nonce-" . \App\Core\Csp::nonce() . "'", \App\Core\Csp::header());
});

test('event page: drafts are hidden from the public and shown to staff', function () {
    installed_app();
    sample_event(['status' => 'draft']);
    assert_same(404, http('GET', '/e/island-fest')->status);
    assert_same(404, http('GET', '/e/island-fest/calendar.ics')->status);
    sign_in_admin();
    $page = http('GET', '/e/island-fest');
    assert_same(200, $page->status);
    assert_contains('noindex', $page->body);
});

test('event page: booking not open yet or closed', function () {
    installed_app();
    sample_event(['booking_opens_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400)]);
    sample_event(['slug' => 'over', 'starts_at' => '2020-01-01T10:00:00Z', 'ends_at' => '2020-01-02T10:00:00Z']);
    $_SESSION['locale'] = 'en';
    $soon = http('GET', '/e/island-fest');
    assert_contains('Bookings open on', $soon->body);
    assert_false(str_contains($soon->body, '/e/island-fest/book'));
    assert_contains('Bookings are closed', http('GET', '/e/over')->body);

    \App\Models\User::createBuyer('B', 'b@example.com', 'long enough password', 'en');
    post('/login', ['email' => 'b@example.com', 'password' => 'long enough password']);
    assert_same('/e/over', http('GET', '/e/over/book')->headers['Location']);
});

test('unknown events and bad slugs are 404', function () {
    installed_app();
    assert_same(404, http('GET', '/e/nope')->status);
    assert_same(404, http('GET', '/e/..%2Fsystem')->status);
});

test('calendar file, sitemap and robots', function () {
    installed_app();
    sample_event();
    $ics = http('GET', '/e/island-fest/calendar.ics');
    assert_contains('text/calendar', $ics->headers['Content-Type']);
    assert_contains("BEGIN:VEVENT\r\n", $ics->body);
    assert_contains('SUMMARY:Φεστιβάλ Νησιού', $ics->body);
    assert_contains('LOCATION:Παραλία\, Νάξος', $ics->body);

    $sitemap = http('GET', '/sitemap.xml');
    assert_contains('<loc>https://tickets.example.com/e/island-fest</loc>', $sitemap->body);
    assert_contains('Sitemap: https://tickets.example.com/sitemap.xml', http('GET', '/robots.txt')->body);
});

test('media: uploaded images are served with long caching; nothing else is', function () {
    installed_app();
    sample_event();
    $img = imagecreatetruecolor(600, 400);
    $src = temp_dir('img') . '/a.png';
    imagepng($img, $src);
    $file = ImageService::store($src, Event::uploadsDir('island-fest'));
    $res = http('GET', '/media/events/island-fest/' . $file);
    assert_same(200, $res->status);
    assert_same('image/png', $res->headers['Content-Type']);
    assert_contains('immutable', $res->headers['Cache-Control']);
    assert_same(304, http('GET', '/media/events/island-fest/' . $file, [], [], [], ['HTTP_IF_NONE_MATCH' => $res->headers['ETag']])->status);
    assert_same(200, http('GET', '/media/events/island-fest/' . str_replace('.png', '-480.png', $file))->status);
    assert_same(404, http('GET', '/media/events/island-fest/event.md')->status);
    assert_same(404, http('GET', '/media/events/island-fest/img-0000000000.png')->status);
});

test('media: image URLs carry no file extension, so nginx static rules cannot swallow them', function () {
    installed_app();
    sample_event();
    $img = imagecreatetruecolor(600, 400);
    $src = temp_dir('img') . '/a.jpg';
    imagejpeg($img, $src);
    $file = ImageService::store($src, Event::uploadsDir('island-fest'));
    $url = Event::imageUrl('island-fest', $file, '480');
    assert_true(!preg_match('/\.(jpe?g|png|gif|webp)$/i', $url), $url);
    $res = http('GET', parse_url($url, PHP_URL_PATH));
    assert_same(200, $res->status);
    assert_same('image/jpeg', $res->headers['Content-Type']);
    assert_same(200, http('GET', '/media/events/island-fest/' . substr($file, 0, -4))->status);
    assert_same(404, http('GET', '/media/events/island-fest/img-0000000000')->status);
    assert_same(404, http('GET', '/media/events/island-fest/img-0000000000-123')->status);
});

test('terms and privacy pages render from content/pages', function () {
    installed_app();
    assert_same(404, http('GET', '/terms')->status, 'a fresh installation has no terms text yet');
    \App\Models\Page::save('terms', ['title' => ['el' => '', 'en' => ''], 'body' => ['el' => 'Οι όροι μας.', 'en' => 'Our terms.']]);
    $res = http('GET', '/terms');
    assert_same(200, $res->status);
    assert_contains('Οι όροι μας.', $res->body);
    assert_contains('Όροι χρήσης', $res->body);
    $_SESSION['locale'] = 'en';
    assert_contains('Our terms.', http('GET', '/terms')->body);
});

test('placeholder texts shipped by earlier versions count as no text', function () {
    installed_app();
    file_put_contents(\App\Models\Page::path('terms'), "---\ntitle: Terms\n---\n\nWrite your booking terms here.\n");
    file_put_contents(\App\Models\Page::path('privacy'), "---\ntitle:\n  el: ''\n  en: ''\n---\n\n<!-- lang:el -->\nΓράψτε εδώ την πολιτική απορρήτου (Διαχείριση → Σελίδες).\n\n<!-- lang:en -->\nWrite your privacy policy here (Admin → Pages).\n");
    $home = http('GET', '/')->body;
    assert_false(str_contains($home, 'href="/terms"') || str_contains($home, 'href="/privacy"'), 'footer links no placeholder page');
    assert_same(404, http('GET', '/privacy')->status);
    assert_false(str_contains(http('GET', '/register')->body, 'name="terms"'));
});

test('pages render in both languages without missing translations', function () {
    installed_app();
    sample_event();
    sign_in_admin();
    foreach (['el', 'en'] as $lang) {
        $_SESSION['locale'] = $lang;
        foreach (['/', '/e/island-fest', '/e/island-fest/book', '/account', '/admin/events', '/admin/events/new', '/admin/settings?tab=signin',
            '/admin/events/island-fest?tab=details', '/admin/events/island-fest?tab=content', '/admin/events/island-fest?tab=program',
            '/admin/events/island-fest?tab=images', '/admin/events/island-fest?tab=blocks'] as $url) {
            [$path, $query] = array_pad(explode('?', $url, 2), 2, '');
            parse_str($query, $q);
            $res = http('GET', $path, [], $q);
            assert_same(200, $res->status, $url);
            assert_false((bool) preg_match('/>\s*(auth|event|events|account|image|settings|home|book|app)\.[a-z_.]+\s*</', $res->body, $m), "$lang $url shows a raw key " . ($m[0] ?? ''));
        }
    }
    post('/logout');
    foreach (['/login', '/register', '/forgot-password'] as $path) {
        assert_same(200, http('GET', $path)->status, $path);
    }
});

test('event page: without a booking form visitors see "opens soon", not a dead Book button', function () {
    installed_app();
    sample_event();
    $_SESSION['locale'] = 'en';
    $page = http('GET', '/e/island-fest')->body;
    assert_false(str_contains($page, 'href="/e/island-fest/book"'), 'no Book link');
    assert_contains('Bookings open soon', $page);
});

test('terms and privacy without text: no links, the pages are 404 and sign-up does not ask', function () {
    installed_app();
    sample_event();
    \App\Models\Page::save('terms', ['title' => ['el' => '', 'en' => ''], 'body' => ['el' => 'Όροι.', 'en' => 'Terms.']]);
    file_put_contents(\App\Models\Page::path('privacy'), "---\ntitle: ''\n---\n\n");
    $home = http('GET', '/')->body;
    assert_contains('href="/terms"', $home);
    assert_false(str_contains($home, 'href="/privacy"'), 'footer hides an empty privacy page');
    assert_same(404, http('GET', '/privacy')->status);
    $register = http('GET', '/register')->body;
    assert_contains('href="/terms"', $register);
    assert_false(str_contains($register, '/privacy'), 'sign-up links only pages with text');

    unlink(\App\Models\Page::path('terms'));
    assert_same(404, http('GET', '/terms')->status);
    $register = http('GET', '/register')->body;
    assert_false(str_contains($register, 'name="terms"'), 'no checkbox when there is nothing to accept');
    $res = post('/register', ['name' => 'Ann', 'email' => 'ann@example.com', 'password' => 'a long enough password']);
    assert_same(302, $res->status);
});
