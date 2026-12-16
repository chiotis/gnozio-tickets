<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Lang;
use App\Services\Content\Embed;
use App\Services\Mail\Mailer;

test('emails render in the recipient language and the page language is restored', function () {
    fresh_db();
    Lang::setLocale('el');
    Mailer::send('a@example.com', 'account_verify', ['name' => 'Anna', 'link' => 'https://x.test/verify-email/abc'], 'en');
    $mail = Mailer::sent()[0];
    assert_same('Confirm your email address', $mail['subject']);
    assert_contains('Hello Anna,', $mail['html']);
    assert_contains('Confirm my email (https://x.test/verify-email/abc)', $mail['text']);
    assert_same('el', Lang::locale());
});

test('vendor overrides in content/templates/emails win', function () {
    fresh_db();
    mkdir(CONTENT_PATH . '/templates/emails', 0775, true);
    file_put_contents(CONTENT_PATH . '/templates/emails/test.php', '<?php $subject = "Custom"; ?><p>Our own words</p>');
    Mailer::send('a@example.com', 'test');
    assert_same('Custom', Mailer::sent()[0]['subject']);
    assert_contains('Our own words', Mailer::sent()[0]['html']);
});

test('a failed send is logged with its error and does not throw', function () {
    fresh_db();
    Mailer::stopFaking();
    assert_false(Mailer::send('a@example.com', 'test'));
    $row = Database::one('SELECT * FROM email_log');
    assert_same('failed', $row['status']);
    assert_contains('SMTP is not configured', $row['error']);
});

test('the MIME message has encoded headers and both parts', function () {
    fresh_db();
    \App\Models\Setting::setMany(['mail.from_email' => 'tickets@example.com', 'mail.from_name' => 'Φεστιβάλ']);
    $mime = Mailer::mime('b@example.com', 'Γεια σου', '<p>Hi</p>', 'Hi');
    assert_contains('Subject: =?UTF-8?B?', $mime);
    assert_contains('From: =?UTF-8?B?', $mime);
    assert_contains('<tickets@example.com>', $mime);
    assert_contains('Content-Type: text/plain; charset=UTF-8', $mime);
    assert_contains('Content-Type: text/html; charset=UTF-8', $mime);
    assert_contains(base64_encode('<p>Hi</p>'), $mime);
});

test('embeds: video urls and maps', function () {
    assert_same('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1&rel=0', Embed::video('https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=1'));
    assert_contains('/embed/dQw4w9WgXcQ', (string) Embed::video('https://youtu.be/dQw4w9WgXcQ'));
    assert_contains('player.vimeo.com/video/76979871', (string) Embed::video('https://vimeo.com/76979871'));
    assert_same(null, Embed::video('https://evil.test/watch?v=dQw4w9WgXcQ'));
    assert_contains('/embed/dQw4w9WgXcQ', (string) Embed::video('https://youtube.com/shorts/dQw4w9WgXcQ?si=abc'));
    assert_true(Embed::isVertical('https://www.youtube.com/shorts/dQw4w9WgXcQ'));
    assert_true(Embed::isVertical('https://youtube.com/shorts/dQw4w9WgXcQ?feature=share'));
    assert_false(Embed::isVertical('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
    assert_false(Embed::isVertical('https://vimeo.com/76979871'));
    assert_contains('marker=37.10000,25.40000', Embed::map(37.1, 25.4));
});
