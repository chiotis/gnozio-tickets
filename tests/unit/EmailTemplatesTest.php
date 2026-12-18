<?php

declare(strict_types=1);

use App\Core\Lang;
use App\Models\User;
use App\Services\Mail\EmailTexts;
use App\Services\Mail\Mailer;

test('email templates: an override replaces the built-in text per language, placeholders filled', function () {
    fresh_db();
    EmailTexts::save(['email.verify.subject' => ['el' => 'Καλώς ήρθες στο φεστιβάλ', 'en' => ''], 'email.hello' => ['en' => "Dear :name,\nwelcome"]]);
    Mailer::send('a@example.com', 'account_verify', ['name' => 'Anna <b>', 'link' => 'https://x.test/v'], 'el');
    Mailer::send('a@example.com', 'account_verify', ['name' => 'Anna <b>', 'link' => 'https://x.test/v'], 'en');
    [$el, $en] = Mailer::sent();
    assert_same('Καλώς ήρθες στο φεστιβάλ', $el['subject']);
    assert_same(Lang::get('email.verify.subject', [], 'en'), $en['subject'], 'empty override keeps the built-in text');
    assert_contains('Dear Anna &lt;b&gt;,<br>' . "\n" . 'welcome', $en['html'], 'escaped, line breaks kept');
    assert_contains(e(Lang::get('email.hello', ['name' => 'Anna <b>'], 'el')), $el['html']);
});

test('email templates: admins edit, preview and reset a template from Settings', function () {
    installed_app();
    sign_in_admin();
    $_SESSION['locale'] = 'en';
    $list = http('GET', '/admin/settings', [], ['tab' => 'templates']);
    assert_same(200, $list->status);
    assert_contains('/admin/settings/emails/booking_confirmed', $list->body);
    assert_contains('/admin/settings/emails/staff_new_booking', $list->body);

    $form = http('GET', '/admin/settings/emails/booking_confirmed');
    assert_same(200, $form->status);
    assert_contains('name="texts[email__confirmed__subject][el]"', $form->body);
    assert_contains(e(Lang::get('email.confirmed.subject', [], 'el')), $form->body, 'built-in text shown as placeholder');

    $res = post('/admin/settings/emails/booking_confirmed', ['texts' => [
        'email__confirmed__subject' => ['el' => "Η θέση σου :ref\nείναι κλεισμένη", 'en' => 'You are in! :ref'],
        'email__confirmed__body' => ['el' => '', 'en' => "Thanks for :amount.\r\n\r\nSee you soon."],
    ]]);
    assert_same(302, $res->status);
    $saved = EmailTexts::overrides();
    assert_same('Η θέση σου :ref είναι κλεισμένη', $saved['email.confirmed.subject']['el'], 'subjects are one line');
    assert_same("Thanks for :amount.\n\nSee you soon.", $saved['email.confirmed.body']['en']);
    assert_false(isset($saved['email.confirmed.body']['el']));
    assert_contains('Edited', http('GET', '/admin/settings', [], ['tab' => 'templates'])->body);

    $preview = http('GET', '/admin/settings/emails/booking_confirmed/preview', [], ['lang' => 'en']);
    assert_same(200, $preview->status);
    assert_contains('You are in! AB12CD', $preview->body);
    assert_contains('Thanks for ' . e(money(48000, 'EUR')) . '.<br>', $preview->body);
    assert_contains('See you soon.', $preview->body);
    assert_contains('Sample event', $preview->body);
    assert_false(str_contains($preview->body, 'is a deposit'), 'paid preview: no deposit texts');
    $withDeposit = http('GET', '/admin/settings/emails/booking_confirmed/preview', [], ['lang' => 'en', 'deposit' => '1'])->body;
    assert_contains('The amount you paid is a deposit.', $withDeposit);
    assert_contains('The deposit is not refundable.', $withDeposit);
    assert_contains('How to pay the balance', $withDeposit);
    assert_contains('IBAN', $withDeposit);
    assert_false(EmailTexts::exists('deposit_confirmed'), 'no separate deposit email');
    assert_same(\App\Controllers\Admin\EmailsController::PREVIEW_CSP, $preview->headers['Content-Security-Policy']);
    foreach (array_keys(EmailTexts::TEMPLATES) as $name) {
        foreach (['el', 'en'] as $lang) {
            assert_same(200, http('GET', '/admin/settings/emails/' . $name . '/preview', [], ['lang' => $lang])->status, $name . ' ' . $lang);
        }
    }

    $long = post('/admin/settings/emails/booking_confirmed', ['texts' => ['email__confirmed__subject' => ['en' => str_repeat('x', 201)]]]);
    assert_same(422, $long->status);
    assert_same('You are in! :ref', EmailTexts::overrides()['email.confirmed.subject']['en'], 'nothing saved on error');

    post('/admin/settings/emails/booking_confirmed', ['reset' => '1']);
    assert_same([], EmailTexts::overrides());
    assert_same(404, http('GET', '/admin/settings/emails/custom')->status, 'free-text emails are not templates');
    assert_same(404, http('GET', '/admin/settings/emails/nope/preview')->status);
});

test('email templates: super admins may edit them, staff may not', function () {
    installed_app();
    User::create('Sam Super', 'sam@example.com', 'a long enough password', 'superadmin', 'en');
    post('/login', ['email' => 'sam@example.com', 'password' => 'a long enough password']);
    assert_same(200, http('GET', '/admin/settings/emails/staff_new_booking')->status);
    assert_same(302, post('/admin/settings/emails/staff_new_booking', ['texts' => ['email__staff_new__subject' => ['el' => 'Κράτηση :ref']]])->status);
    assert_same('Κράτηση :ref', EmailTexts::overrides()['email.staff_new.subject']['el']);

    post('/logout');
    User::create('Stella Staff', 'stella@example.com', 'a long enough password', 'staff', 'en');
    post('/login', ['email' => 'stella@example.com', 'password' => 'a long enough password']);
    assert_true(in_array(http('GET', '/admin/settings/emails/staff_new_booking')->status, [302, 403, 404], true));
    post('/admin/settings/emails/staff_new_booking', ['reset' => '1']);
    assert_true(isset(EmailTexts::overrides()['email.staff_new.subject']), 'staff cannot reset');
});

test('email templates: every editable key exists in both languages', function () {
    foreach (EmailTexts::TEMPLATES as $name => $keys) {
        foreach (['el', 'en'] as $lang) {
            assert_true(isset(Lang::lines($lang)['email_templates.name.' . $name]), "$name name $lang");
            assert_true(isset(Lang::lines($lang)['email_templates.when.' . $name]), "$name when $lang");
            foreach ($keys as $key => $params) {
                assert_true(isset(Lang::lines($lang)[$key]), "$key $lang");
                assert_true(isset(Lang::lines($lang)['email_templates.key.' . $key]), "label $key $lang");
                foreach ($params as $p) {
                    assert_contains(':' . $p, Lang::lines($lang)[$key], "$key $lang uses :$p");
                }
            }
        }
    }
});
