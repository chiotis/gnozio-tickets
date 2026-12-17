<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\App;
use App\Core\Auth;
use App\Core\Lang;
use App\Core\Request;
use App\Core\Response;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\SheetFeed;
use App\Services\Content\Embed;
use App\Services\Media\ImageException;
use App\Services\Media\ImageService;

/** Event CRUD. The edit page has tabs; each tab posts and saves only its own fields. */
final class EventsController
{
    public const TABS = ['details', 'content', 'program', 'images', 'blocks', 'sheet'];

    public function index(Request $request): Response
    {
        Event::syncIndex();
        $status = $request->string('status');
        $q = mb_strtolower($request->string('q'));
        $events = array_values(array_filter(Event::all(), static function (array $e) use ($status, $q): bool {
            if ($status !== '' && $e['status'] !== $status) {
                return false;
            }
            return $q === '' || str_contains(mb_strtolower(tr($e['title']) . ' ' . $e['slug']), $q);
        }));
        return Response::view('admin/events/index', [
            'pageTitle' => t('events.title'),
            'active' => 'events',
            'events' => $events,
            'filters' => ['status' => $status, 'q' => $request->string('q')],
        ]);
    }

    public function create(Request $request): Response
    {
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return Response::view('admin/events/create', [
            'pageTitle' => t('events.new'),
            'active' => 'events',
            'errors' => $errors,
        ]);
    }

    public function store(Request $request): Response
    {
        $title = $this->trInput($request, 'title');
        $slug = $request->string('slug') ?: Event::slugify(tr($title));
        $tz = (string) config('app.timezone', 'Europe/Athens');
        $event = ['slug' => $slug, 'title' => $title, 'body' => Event::buildBody([])] + Event::defaults();
        $event['title'] = $title;
        $event['starts_at'] = self::toUtc($request->string('starts_at'), $tz);
        $event['ends_at'] = self::toUtc($request->string('ends_at'), $tz);

        $errors = [];
        if (implode('', $title) === '') {
            $errors['title'] = 'validation.required';
        }
        if (!Event::isValidSlug($slug)) {
            $errors['slug'] = 'events.slug_invalid';
        } elseif (is_dir(Event::dir($slug))) {
            $errors['slug'] = 'events.slug_taken';
        }
        if ($request->string('starts_at') !== '' && $event['starts_at'] === null) {
            $errors['starts_at'] = 'validation.date';
        }
        if ($event['starts_at'] && $event['ends_at'] && $event['ends_at'] < $event['starts_at']) {
            $errors['ends_at'] = 'events.ends_before_start';
        }
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = ['title' => $title, 'slug' => $request->string('slug'), 'starts_at' => $request->string('starts_at'), 'ends_at' => $request->string('ends_at')];
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/admin/events/new');
        }
        Event::save($event);
        AuditLog::record((int) Auth::user()['id'], 'event', $slug, 'create', [], $request->ip());
        flash('success', t('events.created'));
        return Response::redirect('/admin/events/' . $slug);
    }

    public function edit(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $tab = in_array($request->string('tab'), self::TABS, true) ? $request->string('tab') : 'details';
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return Response::view('admin/events/edit', [
            'pageTitle' => tr($event['title']) ?: $slug,
            'active' => 'events',
            'event' => $event,
            'tab' => $tab,
            'errors' => $errors,
        ]);
    }

    public function update(Request $request, string $slug, string $tab): Response
    {
        $event = Event::find($slug);
        if ($event === null || !in_array($tab, self::TABS, true) || in_array($tab, ['images', 'sheet'], true)) {
            return App::notFound();
        }
        $errors = [];
        $updated = match ($tab) {
            'details' => $this->details($request, $event, $errors),
            'content' => $this->content($request, $event, $errors),
            'program' => $this->program($request, $event, $errors),
            'blocks' => $this->blocks($request, $event),
        };
        if ($errors) {
            $_SESSION['_errors'] = $errors;
            $_SESSION['_old'] = $request->post;
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/admin/events/' . $slug . '?tab=' . $tab);
        }
        try {
            Event::save($updated, $slug);
        } catch (\InvalidArgumentException) {
            $_SESSION['_errors'] = ['slug' => 'events.slug_taken'];
            flash('error', t('settings.fix_errors'));
            return Response::redirect('/admin/events/' . $slug . '?tab=' . $tab);
        }
        AuditLog::record((int) Auth::user()['id'], 'event', $updated['slug'], 'update', ['tab' => $tab], $request->ip());
        flash('success', t('events.saved'));
        return Response::redirect('/admin/events/' . $updated['slug'] . '?tab=' . $tab);
    }

    /** Google Sheet link: turn on, replace with a new one, or switch off (docs/GOOGLE_SHEET.md). */
    public function sheet(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $eventId = Event::id($slug);
        $action = $request->string('action');
        if ($action === 'disable') {
            SheetFeed::disable($eventId);
            flash('success', t('sheet.disabled'));
        } elseif (in_array($action, ['enable', 'rotate'], true)) {
            SheetFeed::rotate($eventId, (int) Auth::user()['id']);
            flash('success', t($action === 'enable' ? 'sheet.enabled' : 'sheet.rotated'));
        } else {
            return App::notFound();
        }
        AuditLog::record((int) Auth::user()['id'], 'event', $slug, 'sheet_' . $action, [], $request->ip());
        return Response::redirect('/admin/events/' . $slug . '?tab=sheet');
    }

    /** Copy an event (page, images, booking form) as a new draft. */
    public function duplicate(Request $request, string $slug): Response
    {
        if (Event::find($slug) === null) {
            return App::notFound();
        }
        $suffix = ['el' => \App\Core\Lang::get('events.copy_suffix', [], 'el'), 'en' => \App\Core\Lang::get('events.copy_suffix', [], 'en')];
        $new = Event::duplicate($slug, $suffix);
        AuditLog::record((int) Auth::user()['id'], 'event', $new, 'duplicate', ['from' => $slug], $request->ip());
        flash('success', t('events.duplicated'));
        return Response::redirect('/admin/events/' . $new);
    }

    public function destroy(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        if ($event['status'] !== 'draft') {
            flash('error', t('events.delete_only_drafts'));
            return Response::redirect('/admin/events/' . $slug);
        }
        if (\App\Core\Database::one('SELECT 1 FROM bookings WHERE event_id = ? LIMIT 1', [Event::id($slug)]) !== null) {
            flash('error', t('events.delete_has_bookings'));
            return Response::redirect('/admin/events/' . $slug);
        }
        Event::delete($slug);
        AuditLog::record((int) Auth::user()['id'], 'event', $slug, 'delete', [], $request->ip());
        flash('success', t('events.deleted'));
        return Response::redirect('/admin/events');
    }

    // ------------------------------------------------------------------ images

    public function upload(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $files = self::uploadedFiles($request->files['images'] ?? null);
        $added = 0;
        foreach ($files as $file) {
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                flash('error', t($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE ? 'image.too_large' : 'image.upload_failed') . ' (' . $file['name'] . ')');
                continue;
            }
            try {
                $stored = ImageService::store($file['tmp_name'], Event::uploadsDir($slug));
            } catch (ImageException $e) {
                flash('error', t($e->getMessage()) . ' (' . $file['name'] . ')');
                continue;
            }
            $event = self::addImage($event, $stored);
            $added++;
        }
        if ($added > 0) {
            Event::save($event, $slug);
            AuditLog::record((int) Auth::user()['id'], 'event', $slug, 'upload_images', ['count' => $added], $request->ip());
            flash('success', t('image.uploaded', ['count' => $added]));
        }
        return Response::redirect('/admin/events/' . $slug . '?tab=images');
    }

    /** Add a stored image to the event; the first image becomes the hero. */
    public static function addImage(array $event, string $file): array
    {
        $event['images'][] = ['file' => $file, 'alt' => ['el' => '', 'en' => ''], 'gallery' => true];
        if (empty($event['hero']['image'])) {
            $event['hero']['image'] = $file;
        }
        return $event;
    }

    public function saveImages(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        if ($event === null) {
            return App::notFound();
        }
        $files = array_column($event['images'], 'file');
        $pick = static fn (string $key): ?string => in_array($request->string($key), $files, true) ? $request->string($key) : null;
        $alts = is_array($request->post['alt'] ?? null) ? $request->post['alt'] : [];
        $gallery = is_array($request->post['gallery'] ?? null) ? $request->post['gallery'] : [];
        if (is_array($request->post['order'] ?? null)) {
            $event['images'] = self::orderImages($event['images'], $request->post['order']);
        }
        foreach ($event['images'] as $i => $image) {
            $alt = is_array($alts[$image['file']] ?? null) ? $alts[$image['file']] : [];
            $event['images'][$i]['alt'] = self::cleanTr($alt);
            $event['images'][$i]['gallery'] = isset($gallery[$image['file']]);
        }
        $event['hero']['image'] = $pick('hero_image');
        $event['hero']['logo'] = $pick('hero_logo');
        $event['organiser']['logo'] = $pick('organiser_logo');
        $event['og_image'] = $pick('og_image');
        Event::save($event, $slug);
        flash('success', t('events.saved'));
        return Response::redirect('/admin/events/' . $slug . '?tab=images');
    }

    /**
     * Put images in the order of the given file names (the admin's drag and drop). Unknown or
     * repeated names are ignored; images missing from the list keep their place after the rest.
     */
    public static function orderImages(array $images, array $order): array
    {
        $byFile = array_column($images, null, 'file');
        $sorted = [];
        foreach ($order as $file) {
            if (is_string($file) && isset($byFile[$file])) {
                $sorted[] = $byFile[$file];
                unset($byFile[$file]);
            }
        }
        return array_merge($sorted, array_values($byFile));
    }

    public function deleteImage(Request $request, string $slug): Response
    {
        $event = Event::find($slug);
        $file = $request->string('file');
        if ($event === null || Event::image($event, $file) === null) {
            return App::notFound();
        }
        ImageService::delete(Event::uploadsDir($slug), $file);
        $event['images'] = array_values(array_filter($event['images'], static fn ($i) => $i['file'] !== $file));
        foreach ([['hero', 'image'], ['hero', 'logo'], ['organiser', 'logo']] as [$a, $b]) {
            if ($event[$a][$b] === $file) {
                $event[$a][$b] = null;
            }
        }
        if ($event['og_image'] === $file) {
            $event['og_image'] = null;
        }
        Event::save($event, $slug);
        flash('success', t('image.deleted'));
        return Response::redirect('/admin/events/' . $slug . '?tab=images');
    }

    // ------------------------------------------------------------------ tab handlers

    private function details(Request $request, array $event, array &$errors): array
    {
        $tz = $request->string('timezone');
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'validation.timezone';
            $tz = (string) $event['timezone'];
        }
        $event['title'] = $this->trInput($request, 'title');
        if (implode('', $event['title']) === '') {
            $errors['title'] = 'validation.required';
        }
        $slug = $request->string('slug');
        if (!Event::isValidSlug($slug)) {
            $errors['slug'] = 'events.slug_invalid';
        } elseif ($slug !== $event['slug'] && is_dir(Event::dir($slug))) {
            $errors['slug'] = 'events.slug_taken';
        }
        $event['slug'] = $slug;
        $event['status'] = in_array($request->string('status'), Event::STATUSES, true) ? $request->string('status') : 'draft';
        $event['summary'] = $this->trInput($request, 'summary');
        $event['timezone'] = $tz;
        foreach (['starts_at', 'ends_at', 'booking_opens_at', 'booking_closes_at'] as $key) {
            $raw = $request->string($key);
            $event[$key] = self::toUtc($raw, $tz);
            if ($raw !== '' && $event[$key] === null) {
                $errors[$key] = 'validation.date';
            }
        }
        if ($event['status'] === 'published' && !$event['starts_at']) {
            $errors['starts_at'] = 'events.start_required';
        }
        if ($event['starts_at'] && $event['ends_at'] && $event['ends_at'] < $event['starts_at']) {
            $errors['ends_at'] = 'events.ends_before_start';
        }
        $event['currency'] = in_array($request->string('currency'), ['EUR', 'USD', 'GBP'], true) ? $request->string('currency') : 'EUR';
        $price = str_replace(',', '.', $request->string('from_price'));
        if ($price === '') {
            $event['from_price_cents'] = null;
        } elseif (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $price)) {
            $event['from_price_cents'] = (int) round((float) $price * 100);
        } else {
            $errors['from_price'] = 'validation.number';
        }
        $accent = $request->string('accent');
        $event['accent'] = preg_match('/^#[0-9a-fA-F]{6}$/', $accent) ? strtolower($accent) : $event['accent'];
        $event['contact_email'] = $request->string('contact_email');
        if ($event['contact_email'] !== '' && !filter_var($event['contact_email'], FILTER_VALIDATE_EMAIL)) {
            $errors['contact_email'] = 'validation.email';
        }
        $notify = Event::parseEmails($request->string('notify_emails'), $invalid);
        $event['notify_emails'] = $invalid === [] ? implode(', ', $notify) : $request->string('notify_emails');
        if ($invalid !== []) {
            $errors['notify_emails'] = 'validation.emails';
        }
        foreach (['terms_url', 'privacy_url'] as $key) {
            $event[$key] = $request->string($key);
            if ($event[$key] !== '' && !self::isUrl($event[$key])) {
                $errors[$key] = 'validation.url';
            }
        }
        $event['balance_instructions'] = $this->trInput($request, 'balance_instructions', true);
        $retention = $request->string('retention_months');
        if ($retention === '') {
            $event['retention_months'] = null;
        } elseif (ctype_digit($retention) && (int) $retention >= 1 && (int) $retention <= 240) {
            $event['retention_months'] = (int) $retention;
        } else {
            $errors['retention_months'] = 'privacy.retention_invalid';
        }
        $event['hero']['subtitle'] = $this->trInput($request, 'hero_subtitle');
        $event['hero']['overlay'] = !empty($request->post['hero_overlay']);
        return $event;
    }

    private function content(Request $request, array $event, array &$errors): array
    {
        $event['body'] = Event::buildBody($this->trInput($request, 'about', true));
        $event['policies'] = $this->trInput($request, 'policies', true);
        $links = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($request->post['organiser_links'] ?? '')) ?: [])));
        foreach ($links as $link) {
            if (!self::isUrl($link)) {
                $errors['organiser_links'] = 'validation.url';
            }
        }
        $event['organiser'] = [
            'name' => $request->string('organiser_name'),
            'logo' => $event['organiser']['logo'],
            'text' => $this->trInput($request, 'organiser_text', true),
            'email' => $request->string('organiser_email'),
            'phone' => $request->string('organiser_phone'),
            'links' => $links,
        ];
        if ($event['organiser']['email'] !== '' && !filter_var($event['organiser']['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['organiser_email'] = 'validation.email';
        }
        $event['video_url'] = $request->string('video_url');
        if ($event['video_url'] !== '' && Embed::video($event['video_url']) === null) {
            $errors['video_url'] = 'events.video_invalid';
        }
        $event['custom'] = ['title' => $this->trInput($request, 'custom_title'), 'body' => $this->trInput($request, 'custom_body', true)];
        return $event;
    }

    private function program(Request $request, array $event, array &$errors): array
    {
        $rows = static fn (string $key): array => array_values(array_filter(is_array($request->post[$key] ?? null) ? $request->post[$key] : [], 'is_array'));

        $event['locations'] = [];
        foreach ($rows('locations') as $i => $row) {
            $loc = ['name' => self::cleanTr($row['name'] ?? []), 'address' => self::cleanTr($row['address'] ?? []), 'lat' => null, 'lng' => null];
            if (implode('', $loc['name']) === '' && implode('', $loc['address']) === '') {
                continue;
            }
            foreach (['lat' => 90, 'lng' => 180] as $axis => $max) {
                $raw = str_replace(',', '.', trim((string) ($row[$axis] ?? '')));
                if ($raw === '') {
                    continue;
                }
                if (!is_numeric($raw) || abs((float) $raw) > $max) {
                    $errors['locations'] = 'events.coordinates_invalid';
                    continue;
                }
                $loc[$axis] = round((float) $raw, 6);
            }
            $event['locations'][] = $loc;
        }

        $event['schedule'] = [];
        foreach ($rows('schedule') as $row) {
            $item = [
                'date' => trim((string) ($row['date'] ?? '')),
                'time' => trim((string) ($row['time'] ?? '')),
                'title' => self::cleanTr($row['title'] ?? []),
                'description' => self::cleanTr($row['description'] ?? [], true),
                'location' => self::cleanTr($row['location'] ?? []),
            ];
            if (implode('', $item['title']) === '') {
                continue;
            }
            if ($item['date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $item['date'])) {
                $errors['schedule'] = 'validation.date';
            }
            if ($item['time'] !== '' && !preg_match('/^\d{1,2}:\d{2}$/', $item['time'])) {
                $errors['schedule'] = 'validation.time';
            }
            $event['schedule'][] = $item;
        }
        usort($event['schedule'], static fn ($a, $b) => strcmp($a['date'] . ' ' . str_pad($a['time'], 5, '0', STR_PAD_LEFT), $b['date'] . ' ' . str_pad($b['time'], 5, '0', STR_PAD_LEFT)));

        $event['faq'] = [];
        foreach ($rows('faq') as $row) {
            $item = ['q' => self::cleanTr($row['q'] ?? []), 'a' => self::cleanTr($row['a'] ?? [], true)];
            if (implode('', $item['q']) !== '') {
                $event['faq'][] = $item;
            }
        }
        return $event;
    }

    private function blocks(Request $request, array $event): array
    {
        $order = is_array($request->post['order'] ?? null) ? $request->post['order'] : [];
        $enabled = is_array($request->post['enabled'] ?? null) ? $request->post['enabled'] : [];
        $blocks = [];
        foreach (Event::BLOCKS as $i => $type) {
            $blocks[] = ['type' => $type, 'enabled' => isset($enabled[$type]), 'pos' => (int) ($order[$type] ?? $i + 1)];
        }
        usort($blocks, static fn ($a, $b) => $a['pos'] <=> $b['pos']);
        $event['blocks'] = array_map(static fn ($b) => ['type' => $b['type'], 'enabled' => $b['enabled']], $blocks);
        return $event;
    }

    // ------------------------------------------------------------------ helpers

    /** ['el' => '...', 'en' => '...'] from inputs named key[el], key[en]. */
    private function trInput(Request $request, string $key, bool $multiline = false): array
    {
        return self::cleanTr(is_array($request->post[$key] ?? null) ? $request->post[$key] : [], $multiline);
    }

    private static function cleanTr(mixed $value, bool $multiline = false): array
    {
        $out = [];
        foreach (array_keys(Lang::AVAILABLE) as $code) {
            $text = is_array($value) && is_string($value[$code] ?? null) ? $value[$code] : '';
            $text = $multiline ? trim(str_replace("\r\n", "\n", $text)) : trim(preg_replace('/\s+/', ' ', $text) ?? '');
            $out[$code] = $text;
        }
        return $out;
    }

    private static function isUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://[^\s/]+\S*$#', $url) || str_starts_with($url, '/');
    }

    /** "2027-06-20T16:00" in $tz → "2027-06-20T13:00:00Z"; '' or invalid → null. */
    public static function toUtc(string $local, string $tz): ?string
    {
        if ($local === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $local)) {
            return null;
        }
        try {
            $date = new \DateTimeImmutable($local, new \DateTimeZone($tz));
        } catch (\Throwable) {
            return null;
        }
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** The reverse of toUtc, for datetime-local inputs. */
    public static function fromUtc(?string $utc, string $tz): string
    {
        if (!$utc) {
            return '';
        }
        return (new \DateTimeImmutable($utc))->setTimezone(new \DateTimeZone($tz))->format('Y-m-d\TH:i');
    }

    /** Normalise PHP's $_FILES layout for a multiple file input. */
    private static function uploadedFiles(mixed $input): array
    {
        if (!is_array($input) || !isset($input['name'])) {
            return [];
        }
        if (!is_array($input['name'])) {
            return [$input];
        }
        $files = [];
        foreach ($input['name'] as $i => $name) {
            if (($input['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $files[] = ['name' => $name, 'tmp_name' => $input['tmp_name'][$i], 'error' => $input['error'][$i], 'size' => $input['size'][$i]];
        }
        return $files;
    }
}
