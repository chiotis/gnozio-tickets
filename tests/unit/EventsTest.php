<?php

declare(strict_types=1);

use App\Controllers\Admin\EventsController;
use App\Core\Database;
use App\Models\Event;
use App\Models\EventForm;
use App\Models\User;
use App\Services\Media\ImageException;
use App\Services\Media\ImageService;

function test_jpeg(int $w = 1800, int $h = 1000): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 110));
    $file = temp_dir('img') . '/photo.jpg';
    imagejpeg($img, $file);
    return $file;
}

test('events: save, find and the file on disk', function () {
    fresh_db();
    $event = sample_event();
    assert_same('Island Fest', $event['title']['en']);
    assert_same(9500, $event['from_price_cents']);
    assert_true(is_file(CONTENT_PATH . '/events/island-fest/event.md'));
    $text = (string) file_get_contents(CONTENT_PATH . '/events/island-fest/event.md');
    assert_contains("status: published\n", $text);
    assert_contains("<!-- lang:en -->\nWelcome **all**.", $text);
    assert_same(count(Event::BLOCKS), count($event['blocks']));
    assert_same('island-fest', Database::one('SELECT slug FROM events_index')['slug']);
});

test('events: about text per language with fallback', function () {
    fresh_db();
    $event = sample_event();
    App\Core\Lang::setLocale('en');
    assert_same('Welcome **all**.', Event::about($event));
    App\Core\Lang::setLocale('el');
    assert_same('Καλώς ήρθατε **όλοι**.', Event::about($event));
    $plain = sample_event(['slug' => 'plain', 'body' => "Same text\n"]);
    assert_same('Same text', Event::about($plain, 'en'));
    $onlyEl = sample_event(['slug' => 'only-el', 'body' => Event::buildBody(['el' => 'Μόνο ελληνικά'])]);
    App\Core\Lang::setLocale('en');
    assert_same('Μόνο ελληνικά', Event::about($onlyEl), 'falls back to the other language');
});

test('events: renaming the slug moves content and uploads and keeps the index id', function () {
    fresh_db();
    $event = sample_event();
    $id = (int) Database::one('SELECT id FROM events_index')['id'];
    $file = ImageService::store(test_jpeg(), Event::uploadsDir('island-fest'));
    $event['slug'] = 'naxos-fest';
    Event::save($event, 'island-fest');
    assert_same(null, Event::find('island-fest'));
    assert_true(Event::find('naxos-fest') !== null);
    assert_true(is_file(Event::uploadsDir('naxos-fest') . '/' . $file));
    assert_same($id, (int) Database::one("SELECT id FROM events_index WHERE slug = 'naxos-fest'")['id']);
});

test('events: the index follows hand edits and deletions of the files', function () {
    fresh_db();
    sample_event();
    sample_event(['slug' => 'second', 'status' => 'draft']);
    $file = CONTENT_PATH . '/events/island-fest/event.md';
    file_put_contents($file, str_replace('status: published', 'status: archived', (string) file_get_contents($file)));
    unlink(CONTENT_PATH . '/events/second/event.md');
    Event::syncIndex();
    assert_same('archived', Database::one("SELECT status FROM events_index WHERE slug = 'island-fest'")['status']);
    assert_same(null, Database::one("SELECT * FROM events_index WHERE slug = 'second'"));
});

test('events: slugs and slugify', function () {
    assert_true(Event::isValidSlug('summer-fest-2027'));
    foreach (['', 'Upper', 'a--b', '-a', 'a b', '../x', 'new'] as $bad) {
        assert_false(Event::isValidSlug($bad), $bad);
    }
    assert_same('kalokairino-festival-naxou-2027', Event::slugify('Καλοκαιρινό Φεστιβάλ Νάξου 2027!'));
});

test('events: booking state follows status and dates', function () {
    $e = Event::defaults();
    assert_same('unavailable', Event::bookingState($e));
    $e['status'] = 'published';
    $e['starts_at'] = '2027-06-20T10:00:00Z';
    assert_same('open', Event::bookingState($e, '2027-01-01T00:00:00Z'));
    assert_same('closed', Event::bookingState($e, '2027-06-21T00:00:00Z'));
    $e['booking_opens_at'] = '2027-02-01T00:00:00Z';
    assert_same('not_yet', Event::bookingState($e, '2027-01-01T00:00:00Z'));
    $e['booking_closes_at'] = '2027-05-01T00:00:00Z';
    assert_same('closed', Event::bookingState($e, '2027-05-02T00:00:00Z'));
});

test('events: published list splits upcoming and past, hides drafts', function () {
    fresh_db();
    sample_event();
    sample_event(['slug' => 'draft-one', 'status' => 'draft']);
    sample_event(['slug' => 'last-year', 'starts_at' => '2020-06-01T10:00:00Z', 'ends_at' => '2020-06-05T10:00:00Z']);
    $list = Event::published();
    assert_same(['island-fest'], array_column($list['upcoming'], 'slug'));
    assert_same(['last-year'], array_column($list['past'], 'slug'));
});

test('local event times are converted to UTC and back', function () {
    assert_same('2027-06-20T13:00:00Z', EventsController::toUtc('2027-06-20T16:00', 'Europe/Athens'));
    assert_same('2027-06-20T16:00', EventsController::fromUtc('2027-06-20T13:00:00Z', 'Europe/Athens'));
    assert_same(null, EventsController::toUtc('20/06/2027', 'Europe/Athens'));
    assert_same(null, EventsController::toUtc('', 'Europe/Athens'));
});

test('images: stored re-encoded with size variants, non-images refused', function () {
    $dir = temp_dir('uploads');
    $file = ImageService::store(test_jpeg(), $dir);
    assert_true((bool) preg_match('/^img-[a-f0-9]{10}\.jpg$/', $file));
    $base = substr($file, 0, -4);
    foreach (['', '-480', '-960', '-1600'] as $suffix) {
        assert_true(is_file("$dir/$base$suffix.jpg"), $suffix);
    }
    assert_same(480, getimagesize("$dir/$base-480.jpg")[0]);
    assert_same(1600, getimagesize("$dir/$base-1600.jpg")[0]);
    assert_same([1200, 630], array_slice(getimagesize("$dir/$base-og.jpg"), 0, 2));
    assert_same(1800, getimagesize("$dir/$file")[0], 'not enlarged');

    $fake = $dir . '/evil.jpg';
    file_put_contents($fake, '<?php echo 1;');
    $e = assert_throws(ImageException::class, fn () => ImageService::store($fake, $dir));
    assert_same('image.not_image', $e->getMessage());

    ImageService::delete($dir, $file);
    assert_same([], glob("$dir/$base*"));
    assert_same([0, 237, 1000, 525], ImageService::coverCrop(1000, 1000, 1200, 630));
    assert_same([200, 0, 1600, 840], ImageService::coverCrop(2000, 840, 1200, 630));
});

test('admin: create, edit details, programme and blocks', function () {
    installed_app();
    sign_in_admin();
    assert_same(200, http('GET', '/admin/events')->status);
    assert_same(200, http('GET', '/admin/events/new')->status);

    $res = post('/admin/events', ['title' => ['el' => 'Χειμερινό Φεστιβάλ', 'en' => 'Winter Fest'], 'slug' => '', 'starts_at' => '2027-01-10T18:00', 'ends_at' => '2027-01-12T23:00']);
    assert_same('/admin/events/cheimerino-festival', $res->headers['Location']);
    $event = Event::find('cheimerino-festival');
    assert_same('draft', $event['status']);
    assert_same('2027-01-10T16:00:00Z', $event['starts_at']);

    foreach (EventsController::TABS as $tab) {
        assert_same(200, http('GET', '/admin/events/cheimerino-festival', [], ['tab' => $tab])->status, $tab);
    }

    $details = [
        'title' => ['el' => 'Χειμερινό Φεστιβάλ', 'en' => 'Winter Fest'], 'slug' => 'winter-fest', 'status' => 'published',
        'summary' => ['el' => 'Σύντομα', 'en' => 'Soon'], 'timezone' => 'Europe/Athens',
        'starts_at' => '2027-01-10T18:00', 'ends_at' => '2027-01-12T23:00', 'booking_opens_at' => '', 'booking_closes_at' => '',
        'currency' => 'EUR', 'from_price' => '95,50', 'accent' => '#FF0000', 'contact_email' => 'info@example.com',
        'notify_emails' => ' Office@Example.com;info@example.com,, office@example.com ',
        'terms_url' => '', 'privacy_url' => '', 'balance_instructions' => ['el' => 'Στην άφιξη', 'en' => 'On arrival'],
        'hero_subtitle' => ['el' => '', 'en' => ''], 'hero_overlay' => '1',
    ];
    $res = post('/admin/events/cheimerino-festival/details', $details);
    assert_same('/admin/events/winter-fest?tab=details', $res->headers['Location']);
    $event = Event::find('winter-fest');
    assert_same(9550, $event['from_price_cents']);
    assert_same('#ff0000', $event['accent']);
    assert_same('published', $event['status']);
    assert_same('office@example.com, info@example.com', $event['notify_emails'], 'cleaned up: lower case, commas, no duplicates');
    assert_same(['office@example.com', 'info@example.com'], Event::notifyEmails($event));

    post('/admin/events/winter-fest/program', [
        'locations' => [['name' => ['el' => 'Πλατεία', 'en' => 'Square'], 'address' => ['el' => '', 'en' => ''], 'lat' => '37,10', 'lng' => '25.4']],
        'schedule' => [
            ['date' => '2027-01-11', 'time' => '20:00', 'title' => ['el' => 'Πάρτι', 'en' => 'Party'], 'location' => [], 'description' => []],
            ['date' => '2027-01-10', 'time' => '9:00', 'title' => ['el' => 'Άφιξη', 'en' => 'Arrival'], 'location' => [], 'description' => []],
            ['date' => '', 'time' => '', 'title' => ['el' => '', 'en' => ''], 'location' => [], 'description' => []],
        ],
        'faq' => [['q' => ['el' => 'Πού;', 'en' => 'Where?'], 'a' => ['el' => 'Εκεί', 'en' => 'There']]],
    ]);
    $event = Event::find('winter-fest');
    assert_same(37.1, $event['locations'][0]['lat']);
    assert_same(['Arrival', 'Party'], array_map(fn ($i) => $i['title']['en'], $event['schedule']));
    assert_same('Where?', $event['faq'][0]['q']['en']);

    // Rows moved up/down in the browser keep their names, so they are posted out of key order.
    post('/admin/events/winter-fest/program', ['faq' => [
        '1' => ['q' => ['el' => 'Β', 'en' => 'Second'], 'a' => ['el' => '', 'en' => 'b']],
        'n17' => ['q' => ['el' => 'Γ', 'en' => 'New'], 'a' => ['el' => '', 'en' => 'c']],
        '0' => ['q' => ['el' => 'Α', 'en' => 'First'], 'a' => ['el' => '', 'en' => 'a']],
    ]]);
    assert_same(['Second', 'New', 'First'], array_map(fn ($i) => $i['q']['en'], Event::find('winter-fest')['faq']), 'the posted order is kept');
    $page = http('GET', '/admin/events/winter-fest', [], ['tab' => 'program']);
    assert_contains('data-repeater-move="up"', $page->body, 'FAQ rows can be moved');

    $order = array_combine(Event::BLOCKS, range(1, count(Event::BLOCKS)));
    $order['faq'] = 0;
    post('/admin/events/winter-fest/blocks', ['order' => $order, 'enabled' => ['faq' => '1', 'about' => '1']]);
    $event = Event::find('winter-fest');
    assert_same('faq', $event['blocks'][0]['type']);
    assert_same(['faq', 'about'], array_column(array_filter($event['blocks'], fn ($b) => $b['enabled']), 'type'));
});

test('admin: invalid details are refused and nothing is saved', function () {
    installed_app();
    sign_in_admin();
    sample_event(['status' => 'draft']);
    post('/admin/events/island-fest/details', ['title' => ['el' => '', 'en' => ''], 'slug' => 'Bad Slug', 'status' => 'published', 'timezone' => 'Mars/Base',
        'starts_at' => '2027-02-01T10:00', 'ends_at' => '2027-01-01T10:00', 'from_price' => 'abc', 'contact_email' => 'x', 'notify_emails' => 'ok@example.com, not-an-email', 'terms_url' => 'ftp://x']);
    $errors = $_SESSION['_errors'];
    foreach (['title', 'slug', 'timezone', 'ends_at', 'from_price', 'contact_email', 'notify_emails', 'terms_url'] as $key) {
        assert_true(isset($errors[$key]), $key);
    }
    assert_same('draft', Event::find('island-fest')['status']);
});

test('admin: only admins manage events; drafts can be deleted, published cannot', function () {
    installed_app();
    User::create('Staff', 'staff@example.com', 'a long enough password', 'staff');
    post('/login', ['email' => 'staff@example.com', 'password' => 'a long enough password']);
    assert_same(403, http('GET', '/admin/events')->status);
    post('/logout');

    sign_in_admin();
    sample_event();
    post('/admin/events/island-fest/delete');
    assert_true(Event::find('island-fest') !== null);
    sample_event(['slug' => 'draft-one', 'status' => 'draft']);
    post('/admin/events/draft-one/delete');
    assert_same(null, Event::find('draft-one'));
});

test('images: reordered by file name, unknown and missing names handled', function () {
    $images = [['file' => 'a.jpg'], ['file' => 'b.jpg'], ['file' => 'c.jpg']];
    $files = static fn (array $order): array => array_column(EventsController::orderImages($images, $order), 'file');
    assert_same(['c.jpg', 'a.jpg', 'b.jpg'], $files(['c.jpg', 'a.jpg', 'b.jpg']));
    assert_same(['b.jpg', 'a.jpg', 'c.jpg'], $files(['b.jpg', 'x.jpg', 'b.jpg', ['a.jpg']]), 'unknown, repeated and non-string names ignored');
    assert_same(['a.jpg', 'b.jpg', 'c.jpg'], $files([]));
});

test('admin: image roles and deletion', function () {
    installed_app();
    sign_in_admin();
    $event = sample_event();
    $a = ImageService::store(test_jpeg(), Event::uploadsDir('island-fest'));
    $b = ImageService::store(test_jpeg(), Event::uploadsDir('island-fest'));
    $event = EventsController::addImage(EventsController::addImage($event, $a), $b);
    Event::save($event, 'island-fest');
    assert_same($a, Event::find('island-fest')['hero']['image'], 'the first image becomes the hero');

    post('/admin/events/island-fest/images', ['hero_image' => $b, 'hero_logo' => '', 'organiser_logo' => $a, 'og_image' => 'not-a-file.jpg',
        'alt' => [$b => ['el' => 'Θάλασσα', 'en' => 'Sea']], 'gallery' => [$b => '1']]);
    $event = Event::find('island-fest');
    assert_same($b, $event['hero']['image']);
    assert_same($a, $event['organiser']['logo']);
    assert_same(null, $event['og_image']);
    assert_same('Sea', Event::image($event, $b)['alt']['en']);
    assert_false(Event::image($event, $a)['gallery']);

    post('/admin/events/island-fest/images', ['hero_image' => $b, 'order' => [$b, $a]]);
    assert_same([$b, $a], array_column(Event::find('island-fest')['images'], 'file'), 'drag and drop order is saved');

    post('/admin/events/island-fest/images/delete', ['file' => $b]);
    $event = Event::find('island-fest');
    assert_same(null, $event['hero']['image']);
    assert_same(1, count($event['images']));
    assert_false(is_file(Event::uploadsDir('island-fest') . '/' . $b));
});

test('events: booking issues tell staff every reason bookings are not open', function () {
    installed_app();
    $e = sample_event(['status' => 'draft', 'booking_opens_at' => '2099-01-01T00:00:00Z']);
    $keys = array_column(Event::bookingIssues($e), 'key');
    assert_same(['events.issue.draft', 'events.issue.no_form', 'events.issue.not_yet'], $keys);

    $e['status'] = 'published';
    $e['booking_opens_at'] = null;
    assert_same(['events.issue.no_form'], array_column(Event::bookingIssues($e), 'key'));

    EventForm::save('island-fest', EventForm::starter());
    assert_same([], Event::bookingIssues($e));
    file_put_contents(EventForm::path('island-fest'), "version: 1\nsteps: nope\n");
    assert_same(['events.issue.broken_form'], array_column(Event::bookingIssues($e), 'key'));

    $e['booking_closes_at'] = '2000-01-01T00:00:00Z';
    EventForm::save('island-fest', EventForm::starter());
    assert_same(['events.issue.closed'], array_column(Event::bookingIssues($e), 'key'));
});
