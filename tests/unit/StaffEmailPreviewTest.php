<?php

declare(strict_types=1);

use App\Controllers\Admin\EmailsController;
use App\Core\Database;
use App\Services\Mail\Mailer;
use App\Services\Privacy\Anonymiser;

/** The newest email_log row of a template. */
function logged_email(string $template): array
{
    return Database::one('SELECT * FROM email_log WHERE template = ? ORDER BY id DESC LIMIT 1', [$template]);
}

test('email preview: the log keeps the html of each email, without one-time sign-in links', function () {
    fresh_db();
    Mailer::send('a@example.com', 'account_verify', ['name' => 'Anna', 'link' => 'https://x.test/verify-email/abc?t=1&u=2'], 'en');
    $row = logged_email('account_verify');
    assert_contains('Hello Anna,', (string) $row['html']);
    assert_false(str_contains((string) $row['html'], 'verify-email/abc'), 'the sign-in link is not kept');
    assert_contains('#link-removed', (string) $row['html']);
    assert_contains('verify-email/abc', Mailer::sent()[0]['html'], 'the recipient still gets the link');

    Mailer::send('a@example.com', 'test');
    assert_contains('<html', (string) logged_email('test')['html']);
});

test('email preview: staff see the emails of a booking in a locked-down frame', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    as_staff('staff');
    $row = logged_email('booking_confirmed');
    assert_contains('data-email-preview="' . e(url('/admin/emails/' . $row['id'] . '/preview')) . '"', http('GET', '/admin/bookings/' . $b['id'] . '/panel')->body);

    $response = http('GET', '/admin/emails/' . $row['id'] . '/preview');
    assert_same(200, $response->status);
    assert_contains($b['ref'], $response->body);
    assert_contains('<base target="_blank">', $response->body);
    assert_same(EmailsController::PREVIEW_CSP, $response->headers['Content-Security-Policy']);
    assert_same('SAMEORIGIN', $response->headers['X-Frame-Options']);
    assert_contains('email-preview-frame', http('GET', '/admin/bookings')->body, 'the preview panel is on admin pages');

    Mailer::send('someone@example.com', 'test');
    assert_same(404, http('GET', '/admin/emails/' . logged_email('test')['id'] . '/preview')->status, 'emails outside a booking: admins only');
    assert_same(404, http('GET', '/admin/emails/abc/preview')->status);

    as_staff('admin');
    assert_same(200, http('GET', '/admin/emails/' . logged_email('test')['id'] . '/preview')->status);
    assert_contains('/admin/emails/' . logged_email('test')['id'] . '/preview', http('GET', '/admin/settings', [], ['tab' => 'email'])->body);
});

test('email preview: erasing a booking or a person drops the stored copies', function () {
    $viva = viva_setup();
    $b = paid_booking($viva);
    $copy = static fn (): ?string => logged_email('booking_confirmed')['html'];
    assert_true($copy() !== null);
    Anonymiser::attendeesByEmail('nobody-else@example.com');
    assert_true($copy() !== null, 'other people keep theirs');
    Anonymiser::attendeesByEmail('guest@example.com');
    assert_same(null, $copy(), 'the emails of a booking with an erased guest');

    Database::query("UPDATE email_log SET html = '<p>x</p>' WHERE booking_id = ?", [$b['id']]);
    Anonymiser::booking((int) $b['id']);
    assert_same(null, $copy(), 'an anonymised booking');

    as_staff('admin');
    $id = logged_email('booking_confirmed')['id'];
    assert_contains(e(t('emails.preview_missing')), http('GET', '/admin/emails/' . $id . '/preview')->body);
});
