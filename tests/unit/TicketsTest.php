<?php

declare(strict_types=1);

use App\Core\Clock;
use App\Core\Database;
use App\Models\Booking;
use App\Models\EventForm;
use App\Models\Ticket;
use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormException;
use App\Services\Forms\FormValidator;
use App\Services\Mail\Mailer;
use App\Services\Pdf\PdfDocument;
use App\Services\Pdf\TrueTypeFont;
use App\Services\Pricing\PricingEngine;
use App\Services\Tickets\QrCode;
use App\Services\Tickets\TicketPdf;
use App\Services\Tickets\TicketService;

require_once __DIR__ . '/PaymentsTest.php';

function tickets_yaml(): string
{
    return (string) file_get_contents(SYSTEM_PATH . '/Services/Forms/templates/tickets.yaml');
}

function ticket_time(string $at): DateTimeImmutable
{
    return new DateTimeImmutable($at, new DateTimeZone('Europe/Athens'));
}

function tickets_form(): FormDefinition
{
    return FormDefinition::fromYaml(tickets_yaml());
}


/** The festival event turned into a ticket sale, a signed-in buyer, the fake Viva. */
function ticket_sale_setup(): FakeViva
{
    $viva = viva_setup('2027-02-10 12:00');
    EventForm::save('island-fest', tickets_yaml());
    return $viva;
}

function buy_tickets(array $quantities, array $holders = [], array $extra = []): App\Core\Response
{
    $cards = [];
    foreach ($holders as $name) {
        $cards[] = ['full_name' => $name, 'email' => strtolower(strtok($name, ' ')) . '@example.com'];
    }
    return post('/e/island-fest/book', ['answers' => ['tickets' => $quantities, 'attendees' => $cards, 'terms' => '1'] + $extra]);
}

/** Read the text of a PDF the way a viewer copies it: decode streams, map glyphs back through ToUnicode. */
function pdf_text(string $pdf): string
{
    preg_match_all('/stream\n(.*?)\nendstream/s', $pdf, $m);
    $streams = array_map(static fn ($s) => (string) @gzuncompress($s), $m[1]);
    $map = [];
    foreach ($streams as $s) {
        if (preg_match_all('/<([0-9A-F]{4})> <([0-9A-F]+)>/', $s, $pairs, PREG_SET_ORDER)) {
            foreach ($pairs as [, $gid, $uni]) {
                $map[$gid] ??= mb_convert_encoding((string) hex2bin($uni), 'UTF-8', 'UTF-16BE');
            }
        }
    }
    $text = '';
    foreach ($streams as $s) {
        if (preg_match_all('/<([0-9A-F]+)> Tj/', $s, $runs)) {
            foreach ($runs[1] as $run) {
                foreach (str_split($run, 4) as $gid) {
                    $text .= $map[$gid] ?? '?';
                }
                $text .= "\n";
            }
        }
    }
    return $text;
}

// ---------------------------------------------------------------- QR codes

test('qr: picks the smallest version, draws finders and timing, and stays byte-identical', function () {
    $qr = QrCode::encode('HELLO');
    assert_same(1, $qr->version);
    assert_same(21, $qr->size);
    // Finder pattern corners and the always-dark module.
    foreach ([[0, 0], [6, 0], [0, 6], [20, 0], [0, 20], [8, 13]] as [$x, $y]) {
        assert_true($qr->dark($x, $y), "module {$x},{$y}");
    }
    assert_false($qr->dark(7, 0), 'separator');
    for ($i = 8; $i < 13; $i++) {
        assert_same($i % 2 === 0, $qr->dark($i, 6), 'timing pattern');
    }
    // Pinned against output decoded by OpenCV when the encoder was written.
    $bits = implode('', array_map(static fn ($row) => implode('', array_map('intval', $row)), $qr->matrix()));
    assert_same('11360a79f4902e7c053b1a4f362b3e484e1d0e10', sha1($bits));
    $payload = 'GT1:12:ABCDEFGHIJKLMNOPQRSTUVWXYZ:0123456789ABCDEF';
    assert_same(4, QrCode::encode($payload)->version, 'a ticket payload fits version 4');
    assert_same(29, QrCode::encode(str_repeat('y', 1200))->version, 'large versions carry version information');
    assert_throws(InvalidArgumentException::class, fn () => QrCode::encode(str_repeat('z', 3000)));
});

test('qr: SVG output has a quiet zone and no user text in markup', function () {
    $svg = QrCode::encode('GT1:1:X')->svg('Ticket <QR>');
    assert_contains('viewBox="0 0 29 29"', $svg);
    assert_contains('aria-label="Ticket &lt;QR&gt;"', $svg);
    assert_contains('<path d="M4 4h7', $svg, 'the top-left finder starts after 4 quiet modules');
});

// ---------------------------------------------------------------- fonts and PDFs

test('pdf: the vendored DejaVu font covers Greek and the euro sign', function () {
    $font = new TrueTypeFont(SYSTEM_PATH . '/Vendor/fonts/DejaVuSans.ttf');
    foreach (['A', 'Ω', 'ά', 'ΐ', '€', '—', '✓'] as $ch) {
        assert_true($font->glyph(mb_ord($ch)) > 0, $ch);
    }
    assert_same(0, $font->glyph(0x4E2D), 'CJK is not in the subset');
    assert_same(1000, $font->unitsPerEm >= 1000 ? 1000 : $font->unitsPerEm);
    assert_true($font->width($font->glyph(mb_ord('W'))) > $font->width($font->glyph(mb_ord('i'))));
    assert_true(filesize(SYSTEM_PATH . '/Vendor/fonts/DejaVuSans.ttf') < 80000, 'the subset stays small');
    assert_contains('Bitstream', (string) file_get_contents(SYSTEM_PATH . '/Vendor/fonts/LICENSE'));
});

test('pdf: Greek text is embedded with a ToUnicode map, wraps, and links work', function () {
    $pdf = new PdfDocument('Δοκιμή', 'Test');
    $pdf->addPage();
    $pdf->text(40, 40, 'Καλημέρα Νάξος €95,00', 14, true);
    $lines = $pdf->wrap('ένα δύο τρία τέσσερα πέντε έξι επτά οκτώ', 80, 10);
    assert_true(count($lines) > 2, 'long text wraps');
    assert_same('ένα δύο τρία τέσσερα πέντε έξι επτά οκτώ', implode(' ', $lines));
    $pdf->qr(QrCode::encode('x'), 300, 300, 100);
    $pdf->link(40, 40, 100, 20, 'https://tickets.test/t/ABC');
    $out = $pdf->output();
    assert_same('%PDF-1.7', substr($out, 0, 8));
    assert_contains('/Subtype /Type0', $out);
    assert_contains('/Encoding /Identity-H', $out);
    assert_contains('/URI (https://tickets.test/t/ABC)', $out);
    assert_contains("%%EOF\n", substr($out, -6));
    assert_contains('Καλημέρα Νάξος €95,00', pdf_text($out));
    // The cross-reference table points at real objects.
    preg_match('/startxref\n(\d+)/', $out, $m);
    assert_same('xref', substr($out, (int) $m[1], 4));
});

// ---------------------------------------------------------------- ticket form

test('ticket form: the template is valid, and a form needs packages or ticket types, not both', function () {
    $form = tickets_form();
    assert_same(['general', 'student', 'guest'], array_keys($form->ticketTypes()));
    assert_true($form->issuesTickets());
    assert_same(300, $form->quotas()['_ticket_general']);
    $both = str_replace("      - type: ticket_select\n", "      - type: package_select\n        id: package\n        options: [{ id: p, tiers: [{ price: 100 }] }]\n      - type: ticket_select\n", tickets_yaml());
    $e = assert_throws(FormException::class, fn () => FormDefinition::fromYaml($both));
    assert_contains('exactly one package_select block, or one ticket_select', implode(' ', $e->errors()));
    $bad = str_replace('access_code: GUEST', 'access_code: "no spaces allowed"', tickets_yaml());
    $e = assert_throws(FormException::class, fn () => FormDefinition::fromYaml($bad));
    assert_contains('access_code', implode(' ', $e->errors()));
    $badMax = str_replace('max: 4', 'max: -1', tickets_yaml());
    assert_throws(FormException::class, fn () => FormDefinition::fromYaml($badMax));
});

test('ticket form: prices per type at the current tier; hidden types need their code; limits per order', function () {
    $form = tickets_form();
    $at = ticket_time('2027-02-01 10:00');
    [$clean, $errors] = FormValidator::validate($form, ['tickets' => ['general' => '2', 'student' => '1'], 'terms' => '1',
        'attendees' => [['full_name' => 'A'], ['full_name' => 'B'], ['full_name' => 'C']]], $at);
    assert_same([], $errors);
    assert_same(['general' => 2, 'student' => 1], $clean['tickets']);
    assert_same(3, count($clean['attendees']), 'one holder card per ticket');
    $q = PricingEngine::quote($form, $clean, $at);
    assert_same([['ticket', 'general', 2, 3000], ['ticket', 'student', 1, 1000]], array_map(static fn ($l) => [$l['kind'], $l['ref'], $l['quantity'], $l['total_cents']], $q->lines));
    assert_same(4000, $q->totalCents);
    assert_same(['full', 4000, null], [$q->paymentMode, $q->dueNowCents, $q->depositCents], 'tickets are paid in full');
    assert_same(['_ticket_general' => 2, '_persons' => 3], $q->demands);
    assert_same(2000, PricingEngine::quote($form, $clean, ticket_time('2027-04-01 10:00'))->lines[0]['unit_cents'], 'after the early-bird tier');

    [, $errors] = FormValidator::validate($form, ['tickets' => ['guest' => '1']], $at);
    assert_same('book.error.ticket_unavailable', $errors['tickets.guest'], 'locked without the code');
    [$clean, $errors] = FormValidator::validate($form, ['tickets' => ['guest' => '1'], 'tickets_code' => 'guest', 'terms' => '1', 'attendees' => [['full_name' => 'G']]], $at);
    assert_same([], $errors, 'codes are not case-sensitive');
    assert_same(0, PricingEngine::quote($form, $clean, $at)->totalCents);
    [, $errors] = FormValidator::validate($form, ['tickets' => ['student' => '5']], $at);
    assert_same('book.error.ticket_max', $errors['tickets.student']);
    [, $errors] = FormValidator::validate($form, ['tickets' => ['general' => '0']], $at);
    assert_same('book.error.ticket_none', $errors['tickets']);
    $q = PricingEngine::quote($form, ['tickets' => ['general' => 3]], $at, [], ['_ticket_general' => 2]);
    assert_same('book.error.not_enough', $q->errors[0]['key'], 'the quantity is a limit');
});

test('ticket form: the booking page shows types, sold out, and hidden types only with ?access=', function () {
    ticket_sale_setup();
    $page = http('GET', '/e/island-fest/book', [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains('General admission', $page->body);
    assert_contains('data-ticket-select', $page->body);
    assert_contains('Have an access code?', $page->body);
    assert_false(str_contains($page->body, 'Guest list'), 'hidden type stays hidden');
    assert_contains('Guest list', http('GET', '/e/island-fest/book', [], ['access' => 'GUEST'])->body);
});

// ---------------------------------------------------------------- issuing

test('tickets: a paid ticket order issues one signed QR ticket per ticket, mailed with the PDF', function () {
    $viva = ticket_sale_setup();
    $res = buy_tickets(['general' => '2', 'student' => '1'], ['Maria Buyer', 'Nikos Friend', 'Eleni Student']);
    assert_same(302, $res->status);
    $b = the_booking();
    assert_same(['tickets', 3, 4000], [$b['package_id'], (int) $b['persons'], (int) $b['total_cents']]);
    assert_same([], Ticket::forBooking((int) $b['id']), 'no tickets before payment');
    webhook($viva->pay($viva->lastOrderCode()));
    $tickets = Ticket::forBooking((int) the_booking()['id']);
    assert_same(3, count($tickets));
    assert_same(['general', 'general', 'student'], array_column($tickets, 'type_id'));
    assert_same(['Maria Buyer', 'Nikos Friend', 'Eleni Student'], array_column($tickets, 'holder_name'));
    assert_true((bool) preg_match('/^IF-T-[2-9A-HJ-NP-Z]{4}$/', $tickets[0]['short_code']), $tickets[0]['short_code']);
    assert_true((bool) preg_match('/^[A-Z2-7]{26}$/', $tickets[0]['code']));
    assert_same(3, count(array_unique(array_column($tickets, 'code'))));

    $mail = Mailer::sent()[0];
    assert_same('booking_confirmed', $mail['template']);
    assert_same('application/pdf', $mail['attachments'][0]['type']);
    $text = pdf_text($mail['attachments'][0]['content']);
    assert_contains('Island Fest', $text);
    assert_contains('Eleni Student', $text);
    assert_contains($tickets[2]['short_code'], $text);
    assert_contains('/t/' . $tickets[0]['code'], $mail['html']);

    // Duplicate webhooks and page views never issue twice.
    TicketService::issueFor((int) $b['id']);
    http('GET', '/bookings/' . $b['ref']);
    assert_same(3, count(Ticket::forBooking((int) $b['id'])));
});

test('tickets: the payload is signed; forged, altered or foreign codes are rejected', function () {
    ticket_sale_setup();
    $ticket = ['event_id' => 7, 'code' => TicketService::newCode()];
    $payload = TicketService::payload($ticket);
    assert_true((bool) preg_match('/^GT1:7:[A-Z2-7]{26}:[A-Z2-7]{16}$/', $payload), $payload);
    assert_same(['event_id' => 7, 'code' => $ticket['code']], TicketService::verify($payload));
    assert_same(null, TicketService::verify(str_replace('GT1:7:', 'GT1:8:', $payload)), 'another event');
    $code = $ticket['code'];
    $other = ($code[0] === 'A' ? 'B' : 'A') . substr($code, 1);
    assert_same(null, TicketService::verify(str_replace($code, $other, $payload)), 'another code');
    assert_same(null, TicketService::verify('GT1:7:' . $code . ':AAAAAAAAAAAAAAAA'));
    assert_same(null, TicketService::verify('hello'));
    assert_same('IDF27', TicketService::prefixFor('island-dance-festival-2027'));
    assert_same('GT27', TicketService::prefixFor('2027'));
});

test('tickets: the ticket page shows the QR, the PDF downloads, and unknown codes are 404', function () {
    $viva = ticket_sale_setup();
    buy_tickets(['general' => '1'], ['Maria Buyer']);
    webhook($viva->pay($viva->lastOrderCode()));
    $t = Ticket::forBooking((int) the_booking()['id'])[0];
    $page = http('GET', '/t/' . $t['code'], [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains('<svg', $page->body);
    assert_contains($t['short_code'], $page->body);
    assert_contains('Maria Buyer', $page->body);
    assert_same('noindex', $page->headers['X-Robots-Tag'] ?? null);
    $pdf = http('GET', '/t/' . $t['code'] . '/pdf');
    assert_same(200, $pdf->status);
    assert_same('application/pdf', $pdf->headers['Content-Type'] ?? null);
    assert_same('%PDF', substr($pdf->body, 0, 4));
    assert_same(404, http('GET', '/t/' . str_repeat('A', 26))->status);
    assert_same(404, http('GET', '/t/../../etc')->status);
    $conf = http('GET', '/bookings/' . the_booking()['ref'] . '/pdf');
    assert_same(200, $conf->status);
    assert_contains('Booking confirmation', pdf_text($conf->body));
});

test('tickets: staff reissue, rename and (admins) void; cancelling voids them all', function () {
    $viva = ticket_sale_setup();
    buy_tickets(['general' => '2'], ['Maria Buyer', 'Nikos Friend']);
    webhook($viva->pay($viva->lastOrderCode()));
    $b = the_booking();
    [$first, $second] = Ticket::forBooking((int) $b['id']);
    Mailer::fake();
    post('/logout');
    sign_in_admin();
    $panel = http('GET', '/admin/bookings/' . $b['id'] . '/panel', [], ['tab' => 'tickets']);
    assert_contains($first['short_code'], $panel->body);
    post('/admin/bookings/' . $b['id'] . '/tickets/' . $first['id'] . '/rename', ['holder_name' => 'Kostas New', 'return' => '/admin/bookings']);
    assert_same('Kostas New', Ticket::find((int) $first['id'])['holder_name']);
    post('/admin/bookings/' . $b['id'] . '/tickets/' . $first['id'] . '/reissue', ['notify' => '1', 'return' => '/admin/bookings']);
    $old = Ticket::find((int) $first['id']);
    assert_same('void', $old['status']);
    $new = Database::one('SELECT * FROM tickets WHERE replaces_id = ?', [$first['id']]);
    assert_same(['valid', 'Kostas New', 1], [$new['status'], $new['holder_name'], (int) $new['position']]);
    assert_true($new['code'] !== $old['code']);
    assert_same(['tickets_changed'], array_column(Mailer::sent(), 'template'));
    assert_contains('no longer valid', http('GET', '/t/' . $old['code'], [], ['lang' => 'en'])->body);
    assert_same(2, count(Ticket::forBooking((int) $b['id'], true)));

    post('/admin/bookings/' . $b['id'] . '/tickets/' . $second['id'] . '/void', ['return' => '/admin/bookings']);
    assert_same('void', Ticket::find((int) $second['id'])['status']);
    post('/admin/bookings/' . $b['id'] . '/tickets/issue', ['return' => '/admin/bookings']);
    assert_same(1, count(Ticket::forBooking((int) $b['id'], true)), 'a voided position is not issued again by itself');
    assert_same(404, post('/admin/bookings/' . $b['id'] . '/tickets/999/void')->status);

    post('/admin/bookings/' . $b['id'] . '/cancel', ['return' => '/admin/bookings']);
    assert_same([], Ticket::forBooking((int) $b['id'], true), 'cancel voids every ticket');
});

test('tickets: a registration form with issue_tickets gives one QR per attendee; without it, none', function () {
    $viva = viva_setup();
    book('full');
    webhook($viva->pay($viva->lastOrderCode()));
    $b = the_booking();
    assert_same([], Ticket::forBooking((int) $b['id']), 'the festival does not issue tickets by default');
    $page = http('GET', '/bookings/' . $b['ref'], [], ['lang' => 'en']);
    assert_contains('/bookings/' . $b['ref'] . '/pdf', $page->body, 'the confirmation PDF is offered anyway');

    $yaml = str_replace("settings:\n", "settings:\n  issue_tickets: true\n", (string) file_get_contents(BASE_PATH . '/tests/fixtures/forms/island-dance-festival.yaml'));
    EventForm::save('island-fest', $yaml);
    Database::query('UPDATE bookings SET form_hash = ?', [hash('sha256', $yaml)]);
    App\Services\Bookings\BookingFields::reset();
    assert_same(2, TicketService::issueFor((int) $b['id']));
    $tickets = Ticket::forBooking((int) $b['id']);
    assert_same(['three_day', 'three_day'], array_column($tickets, 'type_id'));
    assert_same('Maria Buyer', $tickets[0]['holder_name']);
    assert_contains('3-Day Pass', $tickets[0]['type_label']);
});

test('tickets: GDPR erasure removes the names on tickets', function () {
    $viva = ticket_sale_setup();
    buy_tickets(['general' => '1'], ['Maria Buyer']);
    webhook($viva->pay($viva->lastOrderCode()));
    $b = the_booking();
    App\Services\Privacy\Anonymiser::booking((int) $b['id']);
    assert_same(null, Ticket::forBooking((int) $b['id'])[0]['holder_name']);
});

test('tickets: the event dashboard shows sales per ticket type', function () {
    $viva = ticket_sale_setup();
    buy_tickets(['general' => '2', 'student' => '1'], ['A One', 'B Two', 'C Three']);
    webhook($viva->pay($viva->lastOrderCode()));
    post('/logout');
    sign_in_admin();
    $page = http('GET', '/admin/events/island-fest/dashboard', [], ['lang' => 'en']);
    assert_same(200, $page->status);
    assert_contains('Ticket sales by type', $page->body);
    assert_contains('2 / 300', $page->body);
});

test('tickets: the migration adds and removes the tickets table', function () {
    installed_app();
    assert_true(Database::one("SELECT name FROM sqlite_master WHERE name = 'tickets'") !== null);
    $migrator = new App\Core\Migrator(Database::pdo(), SYSTEM_PATH . '/Migrations');
    $down = $migrator->downScripts(['0009_tickets.sql']);
    assert_contains('DROP TABLE tickets', (string) $down['0009_tickets.sql']);
});
