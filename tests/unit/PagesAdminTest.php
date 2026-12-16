<?php

declare(strict_types=1);

use App\Models\Page;

test('pages: admin edits the terms per language, the public page and footer follow', function () {
    installed_app();
    sign_in_admin();
    $list = http('GET', '/admin/pages');
    assert_same(200, $list->status);
    assert_contains('/admin/pages/terms', $list->body);
    assert_contains('/admin/pages/privacy', $list->body);

    $res = post('/admin/pages/terms', [
        'title' => ['el' => 'Όροι κράτησης', 'en' => 'Booking terms'],
        'body' => ['el' => "Η προκαταβολή **επιστρέφεται**.", 'en' => "The deposit is **refundable**."],
        'slug' => 'hacked',
    ]);
    assert_same(302, $res->status);
    assert_true(is_file(Page::path('terms')), 'built-in slug cannot change');
    assert_false(is_file(Page::path('hacked')));

    $_SESSION['locale'] = 'en';
    $page = http('GET', '/terms');
    assert_same(200, $page->status);
    assert_contains('Booking terms', $page->body);
    assert_contains('The deposit is <strong>refundable</strong>.', $page->body);
    $_SESSION['locale'] = 'el';
    assert_contains('Η προκαταβολή <strong>επιστρέφεται</strong>.', http('GET', '/terms')->body);
    assert_contains('>Όροι κράτησης</a>', http('GET', '/')->body);
});

test('pages: built-in pages cannot be deleted and fall back to the default title', function () {
    installed_app();
    sign_in_admin();
    post('/admin/pages/privacy', ['title' => ['el' => '', 'en' => ''], 'body' => ['el' => 'Κείμενο', 'en' => 'Text']]);
    $_SESSION['locale'] = 'en';
    assert_contains('Privacy policy', http('GET', '/privacy')->body);
    post('/admin/pages/privacy/delete');
    assert_true(is_file(Page::path('privacy')));
});

test('pages: a new page gets its own address, footer link, rename and delete', function () {
    installed_app();
    sign_in_admin();
    $_SESSION['locale'] = 'en';
    $bad = post('/admin/pages', ['slug' => 'Bad Slug!', 'title' => ['el' => '', 'en' => 'X'], 'body' => ['el' => '', 'en' => '']]);
    assert_same(422, $bad->status);
    assert_contains('lowercase letters', strtolower($bad->body));
    assert_same(422, post('/admin/pages', ['slug' => 'terms', 'title' => ['el' => '', 'en' => 'X'], 'body' => []])->status);
    assert_same(422, post('/admin/pages', ['slug' => 'cancellation', 'title' => ['el' => '', 'en' => ''], 'body' => []])->status);

    post('/admin/pages', ['slug' => 'cancellation', 'title' => ['el' => 'Ακυρώσεις', 'en' => 'Cancellations'],
        'body' => ['el' => 'Ακύρωση έως 31/3.', 'en' => 'Cancel by 31 March.'], 'footer' => '1', 'order' => '5']);
    $_SESSION['locale'] = 'en';
    assert_contains('Cancel by 31 March.', http('GET', '/p/cancellation')->body);
    assert_contains('href="/p/cancellation"', http('GET', '/')->body);
    assert_contains('/p/cancellation', http('GET', '/sitemap.xml')->body);
    assert_same(301, http('GET', '/p/terms')->status);

    post('/admin/pages/cancellation', ['slug' => 'refunds', 'title' => ['el' => '', 'en' => 'Refunds'], 'body' => ['el' => '', 'en' => 'Text'], 'order' => '0']);
    assert_false(is_file(Page::path('cancellation')));
    assert_same(404, http('GET', '/p/cancellation')->status);
    $home = http('GET', '/')->body;
    assert_false(str_contains($home, '/p/refunds'), 'footer link is off when unticked');
    assert_same(200, http('GET', '/p/refunds')->status);

    post('/admin/pages/refunds/delete');
    assert_same(404, http('GET', '/p/refunds')->status);
});

test('pages: only admins reach the editor', function () {
    installed_app();
    assert_same(302, http('GET', '/admin/pages')->status);
});

test('pages: old title-only files still load', function () {
    installed_app();
    is_dir(CONTENT_PATH . '/pages') || mkdir(CONTENT_PATH . '/pages', 0775, true);
    file_put_contents(Page::path('faq'), "---\ntitle: FAQ\nfooter: true\n---\n\nSame text for all.\n");
    $page = Page::find('faq');
    assert_same('FAQ', $page['title']['el']);
    assert_same('Same text for all.', $page['body']['en']);
    assert_same(null, Page::find('../etc'));
    file_put_contents(Page::path('terms'), "---\ntitle: Terms\n---\n\nOld text.\n");
    $_SESSION['locale'] = 'el';
    assert_same('Όροι χρήσης', Page::title(Page::find('terms')), 'the shipped English title gives way to the translation');
    assert_same(['terms', 'privacy', 'faq'], array_column(Page::all(), 'slug'));
});
