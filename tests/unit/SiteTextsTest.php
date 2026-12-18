<?php

declare(strict_types=1);

use App\Core\Lang;
use App\Services\Content\SiteTexts;

test('site texts: an override replaces the built-in text per language, placeholders filled', function () {
    fresh_db();
    SiteTexts::save(['event.book_package' => ['en' => 'Get this ticket', 'el' => ''], 'event.from_price' => ['el' => 'μόνο :price']]);
    assert_same('Get this ticket', Lang::get('event.book_package', [], 'en'));
    assert_same(Lang::builtin('event.book_package', 'el'), Lang::get('event.book_package', [], 'el'), 'empty keeps built-in');
    assert_same('μόνο 95 €', Lang::get('event.from_price', ['price' => '95 €'], 'el'));
    assert_same('Book this pass', Lang::builtin('event.book_package', 'en'));
    SiteTexts::save(['app.save' => ['en' => 'Hacked']]);
    assert_same(Lang::builtin('app.save', 'en'), Lang::get('app.save', [], 'en'), 'only buyer-facing groups are editable');
    assert_false(in_array('event.preview_draft', SiteTexts::keys('event_page'), true), 'staff-only texts are not listed');
});

test('site texts: admins reword the event page from Settings and buyers see it', function () {
    guest_setup();
    sign_in_admin();
    $_SESSION['locale'] = 'en';
    $list = http('GET', '/admin/settings', [], ['tab' => 'texts']);
    assert_same(200, $list->status);
    assert_contains('/admin/settings/texts/event_page', $list->body);
    assert_contains('/admin/settings/texts/booking_form', $list->body);

    $form = http('GET', '/admin/settings/texts/event_page');
    assert_same(200, $form->status);
    assert_contains('name="texts[event__book_package][el]"', $form->body);
    assert_contains('placeholder="' . e(Lang::builtin('event.book_package', 'el')) . '"', $form->body);
    assert_same(200, http('GET', '/admin/settings/texts/booking_form')->status);

    $res = post('/admin/settings/texts/event_page', ['texts' => ['event__book_package' => ['en' => "Grab\nthis pass", 'el' => '']]]);
    assert_same(302, $res->status);
    assert_same(['en' => 'Grab this pass'], SiteTexts::overrides()['event.book_package']);
    assert_contains('1 edited', http('GET', '/admin/settings', [], ['tab' => 'texts'])->body);

    $long = post('/admin/settings/texts/event_page', ['texts' => ['event__book_package' => ['en' => str_repeat('x', 501)]]]);
    assert_same(422, $long->status);

    post('/logout');
    http('GET', '/', [], ['lang' => 'en']);
    assert_contains('Grab this pass', http('GET', '/e/island-fest', [], ['lang' => 'en'])->body);

    sign_in_admin();
    post('/admin/settings/texts/event_page', ['reset' => '1']);
    assert_same([], SiteTexts::overrides());
    assert_same(404, http('GET', '/admin/settings/texts/nope')->status);
});

test('site texts: buyer-facing texts never say "package"', function () {
    foreach (['el' => '/πακέτ/iu', 'en' => '/\bpackages?\b/i'] as $lang => $word) {
        foreach (array_keys(SiteTexts::GROUPS) as $group) {
            foreach (SiteTexts::keys($group) as $key) {
                assert_false((bool) preg_match($word, Lang::builtin($key, $lang)), "$key $lang");
            }
        }
    }
});
