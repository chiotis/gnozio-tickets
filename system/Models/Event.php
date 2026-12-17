<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Lang;
use App\Services\Content\FrontMatter;

/**
 * Events live in content/events/<slug>/event.md (YAML front matter + Markdown "About" body).
 * The files are the source of truth; events_index is a cache for listings and joins.
 * See docs/EVENT_PAGE.md §5 for the file format.
 */
final class Event
{
    public const STATUSES = ['draft', 'published', 'archived'];
    public const BLOCKS = ['hero', 'key_facts', 'about', 'packages', 'schedule', 'gallery', 'video', 'location', 'faq', 'organiser', 'policies', 'custom'];
    /** Blocks switched off in a new event (they need content first). */
    private const OFF_BY_DEFAULT = ['video', 'custom'];

    public static function dir(string $slug): string
    {
        return CONTENT_PATH . '/events/' . $slug;
    }

    public static function uploadsDir(string $slug): string
    {
        return STORAGE_PATH . '/uploads/events/' . $slug;
    }

    public static function isValidSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) && strlen($slug) <= 80 && $slug !== 'new';
    }

    /** Turn a title into a URL slug (Greek letters are transliterated). */
    public static function slugify(string $text): string
    {
        $map = ['ου' => 'ou', 'ού' => 'ou', 'α' => 'a', 'ά' => 'a', 'β' => 'v', 'γ' => 'g', 'δ' => 'd', 'ε' => 'e', 'έ' => 'e', 'ζ' => 'z', 'η' => 'i', 'ή' => 'i',
            'θ' => 'th', 'ι' => 'i', 'ί' => 'i', 'ϊ' => 'i', 'ΐ' => 'i', 'κ' => 'k', 'λ' => 'l', 'μ' => 'm', 'ν' => 'n', 'ξ' => 'x',
            'ο' => 'o', 'ό' => 'o', 'π' => 'p', 'ρ' => 'r', 'σ' => 's', 'ς' => 's', 'τ' => 't', 'υ' => 'y', 'ύ' => 'y', 'ϋ' => 'y',
            'ΰ' => 'y', 'φ' => 'f', 'χ' => 'ch', 'ψ' => 'ps', 'ω' => 'o', 'ώ' => 'o'];
        $text = strtr(mb_strtolower($text), $map);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
        return substr(trim($text, '-'), 0, 80) ?: 'event';
    }

    /** A new event's data with every key present. */
    public static function defaults(): array
    {
        return [
            'title' => ['el' => '', 'en' => ''],
            'status' => 'draft',
            'summary' => ['el' => '', 'en' => ''],
            'starts_at' => null,
            'ends_at' => null,
            'timezone' => (string) config('app.timezone', 'Europe/Athens'),
            'currency' => 'EUR',
            'from_price_cents' => null,
            'accent' => '#0f766e',
            'booking_opens_at' => null,
            'booking_closes_at' => null,
            'contact_email' => '',
            'notify_emails' => '',
            'balance_instructions' => ['el' => '', 'en' => ''],
            'terms_url' => '',
            'privacy_url' => '',
            'retention_months' => null,
            'hero' => ['image' => null, 'logo' => null, 'overlay' => true, 'subtitle' => ['el' => '', 'en' => '']],
            'og_image' => null,
            'images' => [],
            'locations' => [],
            'schedule' => [],
            'faq' => [],
            'organiser' => ['name' => '', 'logo' => null, 'text' => ['el' => '', 'en' => ''], 'email' => '', 'phone' => '', 'links' => []],
            'policies' => ['el' => '', 'en' => ''],
            'video_url' => '',
            'custom' => ['title' => ['el' => '', 'en' => ''], 'body' => ['el' => '', 'en' => '']],
            'blocks' => array_map(static fn ($type) => ['type' => $type, 'enabled' => !in_array($type, self::OFF_BY_DEFAULT, true)], self::BLOCKS),
        ];
    }

    /**
     * The addresses in a comma-separated list (commas, semicolons or new lines), lower-cased,
     * without duplicates. Invalid entries are returned in $invalid.
     */
    public static function parseEmails(string $list, ?array &$invalid = null): array
    {
        $invalid = [];
        $out = [];
        foreach (preg_split('/[\s,;]+/', $list) ?: [] as $email) {
            $email = mb_strtolower(trim($email));
            if ($email === '') {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $invalid[] = $email;
            } elseif (!in_array($email, $out, true)) {
                $out[] = $email;
            }
        }
        return $out;
    }

    /** Who hears about each new booking of this event (Events → Details), maybe none. */
    public static function notifyEmails(?array $event): array
    {
        return $event === null ? [] : self::parseEmails((string) ($event['notify_emails'] ?? ''));
    }

    /** Load an event, or null. The result has every default key, plus 'slug' and 'body'. */
    public static function find(string $slug): ?array
    {
        if (!self::isValidSlug($slug)) {
            return null;
        }
        $file = self::dir($slug) . '/event.md';
        if (!is_file($file)) {
            return null;
        }
        [$data, $body] = FrontMatter::parse((string) file_get_contents($file));
        $event = array_replace(self::defaults(), $data);
        foreach (['hero', 'organiser', 'custom'] as $key) {
            $event[$key] = array_replace(self::defaults()[$key], is_array($data[$key] ?? null) ? $data[$key] : []);
        }
        $event['blocks'] = self::normaliseBlocks(is_array($data['blocks'] ?? null) ? $data['blocks'] : []);
        $event['slug'] = $slug;
        $event['body'] = $body;
        return $event;
    }

    /** All events on disk, newest start date first (for the admin). */
    public static function all(): array
    {
        $events = [];
        foreach (glob(CONTENT_PATH . '/events/*/event.md') ?: [] as $file) {
            $event = self::find(basename(dirname($file)));
            if ($event !== null) {
                $events[] = $event;
            }
        }
        usort($events, static fn ($a, $b) => strcmp((string) $b['starts_at'], (string) $a['starts_at']));
        return $events;
    }

    /** Write event.md (and move folders when the slug changed). Updates the index. */
    public static function save(array $event, ?string $previousSlug = null): void
    {
        $slug = (string) $event['slug'];
        if (!self::isValidSlug($slug)) {
            throw new \InvalidArgumentException('Invalid slug');
        }
        if ($previousSlug !== null && $previousSlug !== $slug) {
            if (is_dir(self::dir($slug))) {
                throw new \InvalidArgumentException('Slug already in use');
            }
            rename(self::dir($previousSlug), self::dir($slug));
            if (is_dir(self::uploadsDir($previousSlug))) {
                is_dir(dirname(self::uploadsDir($slug))) || mkdir(dirname(self::uploadsDir($slug)), 0775, true);
                rename(self::uploadsDir($previousSlug), self::uploadsDir($slug));
            }
            Database::query('UPDATE events_index SET slug = ? WHERE slug = ?', [$slug, $previousSlug]);
        }
        $dir = self::dir($slug);
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $body = (string) ($event['body'] ?? '');
        $data = array_diff_key($event, ['slug' => 1, 'body' => 1]);
        $tmp = $dir . '/event.md.tmp';
        file_put_contents($tmp, FrontMatter::build($data, $body), LOCK_EX);
        rename($tmp, $dir . '/event.md');
        self::index($slug);
    }

    public static function delete(string $slug): void
    {
        foreach ([self::dir($slug), self::uploadsDir($slug)] as $dir) {
            if (is_dir($dir)) {
                self::removeDir($dir);
            }
        }
        Database::query('DELETE FROM events_index WHERE slug = ?', [$slug]);
    }

    /** The stable events_index id of an event (indexing it first if needed). */
    public static function id(string $slug): int
    {
        $row = Database::one('SELECT id FROM events_index WHERE slug = ?', [$slug]);
        if ($row === null) {
            self::index($slug);
            $row = Database::one('SELECT id FROM events_index WHERE slug = ?', [$slug]);
        }
        return (int) ($row['id'] ?? 0);
    }

    /** Bring events_index in line with the files; ids stay stable per slug. */
    public static function syncIndex(): void
    {
        $seen = [];
        foreach (glob(CONTENT_PATH . '/events/*/event.md') ?: [] as $file) {
            $slug = basename(dirname($file));
            if (!self::isValidSlug($slug)) {
                continue;
            }
            $seen[] = $slug;
            $row = Database::one('SELECT content_hash FROM events_index WHERE slug = ?', [$slug]);
            if ($row === null || $row['content_hash'] !== md5_file($file)) {
                self::index($slug);
            }
        }
        foreach (Database::all('SELECT slug FROM events_index') as $row) {
            if (!in_array($row['slug'], $seen, true)) {
                Database::query('DELETE FROM events_index WHERE slug = ?', [$row['slug']]);
            }
        }
    }

    private static function index(string $slug): void
    {
        $event = self::find($slug);
        if ($event === null) {
            return;
        }
        $title = tr($event['title']) ?: $slug;
        Database::query(
            'INSERT INTO events_index (slug, title, starts_at, ends_at, status, content_hash, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(slug) DO UPDATE SET title = excluded.title, starts_at = excluded.starts_at, ends_at = excluded.ends_at,
                 status = excluded.status, content_hash = excluded.content_hash, updated_at = excluded.updated_at',
            [$slug, $title, $event['starts_at'], $event['ends_at'], $event['status'], md5_file(self::dir($slug) . '/event.md'), now_utc()]
        );
    }

    /** Published events for the public list: upcoming first (soonest first), then past ones. */
    public static function published(): array
    {
        self::syncIndex();
        $rows = Database::all("SELECT slug FROM events_index WHERE status = 'published' ORDER BY starts_at");
        $upcoming = $past = [];
        $now = now_utc();
        foreach ($rows as $row) {
            $event = self::find($row['slug']);
            if ($event === null) {
                continue;
            }
            if ((string) ($event['ends_at'] ?: $event['starts_at']) >= $now || $event['starts_at'] === null) {
                $upcoming[] = $event;
            } else {
                array_unshift($past, $event);
            }
        }
        return ['upcoming' => $upcoming, 'past' => $past];
    }

    /** Blocks in their saved order, with any missing block types appended (disabled). */
    public static function normaliseBlocks(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            $type = is_array($block) ? ($block['type'] ?? null) : $block;
            if (in_array($type, self::BLOCKS, true) && !isset($out[$type])) {
                $out[$type] = ['type' => $type, 'enabled' => !is_array($block) || ($block['enabled'] ?? true) !== false];
            }
        }
        foreach (self::BLOCKS as $type) {
            $out[$type] ??= ['type' => $type, 'enabled' => false];
        }
        return array_values($out);
    }

    /**
     * Can a buyer start booking now? 'open', 'not_yet' (opens later), 'closed' (closed or
     * the event is over) or 'unavailable' (not published).
     */
    public static function bookingState(array $event, ?string $now = null): string
    {
        $now ??= now_utc();
        if ($event['status'] !== 'published') {
            return 'unavailable';
        }
        if ($event['booking_opens_at'] && $now < $event['booking_opens_at']) {
            return 'not_yet';
        }
        $closes = $event['booking_closes_at'] ?: ($event['ends_at'] ?: $event['starts_at']);
        if ($closes && $now >= $closes) {
            return 'closed';
        }
        return 'open';
    }

    /**
     * Every reason a buyer cannot book right now, for the admin banner: status, a missing or
     * broken booking form, and the booking window. Empty when bookings are open.
     * @return list<array{key: string, params: array<string,string>}>
     */
    public static function bookingIssues(array $event, ?string $now = null): array
    {
        $issues = [];
        if ($event['status'] !== 'published') {
            $issues[] = ['key' => 'events.issue.' . ($event['status'] === 'archived' ? 'archived' : 'draft'), 'params' => []];
        }
        if (EventForm::yaml($event['slug']) === null) {
            $issues[] = ['key' => 'events.issue.no_form', 'params' => []];
        } elseif (EventForm::tryLoad($event['slug']) === null) {
            $issues[] = ['key' => 'events.issue.broken_form', 'params' => []];
        }
        $state = self::bookingState(['status' => 'published'] + $event, $now);
        if ($state === 'not_yet') {
            $date = local_time((string) $event['booking_opens_at'], $event['timezone']);
            $issues[] = ['key' => 'events.issue.not_yet', 'params' => ['date' => format_day($date) . ' ' . $date->format('H:i')]];
        } elseif ($state === 'closed') {
            $issues[] = ['key' => 'events.issue.closed', 'params' => []];
        }
        return $issues;
    }

    /** bookingState() for the public page: 'not_ready' when the dates allow booking but there is no usable form. */
    public static function publicBookingState(array $event): string
    {
        $state = self::bookingState($event);
        return $state === 'open' && EventForm::tryLoad($event['slug']) === null ? 'not_ready' : $state;
    }

    /**
     * The About text in the current language. The body may hold one section per language,
     * each starting with a "<!-- lang:el -->" / "<!-- lang:en -->" line; without markers
     * the whole body is used for every language.
     */
    public static function about(array $event, ?string $locale = null): string
    {
        $sections = self::aboutSections((string) $event['body']);
        return tr($locale === null ? $sections : [$locale => $sections[$locale] ?? '']);
    }

    /** @return array<string,string> language => markdown */
    public static function aboutSections(string $body): array
    {
        if (!preg_match('/<!--\s*lang:([a-z]{2})\s*-->/', $body)) {
            return array_fill_keys(array_keys(Lang::AVAILABLE), trim($body));
        }
        $sections = [];
        $parts = preg_split('/^\s*<!--\s*lang:([a-z]{2})\s*-->\s*$/m', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $sections[$parts[$i]] = trim($parts[$i + 1] ?? '');
        }
        return $sections;
    }

    /** @param array<string,string> $sections */
    public static function buildBody(array $sections): string
    {
        $out = '';
        foreach (Lang::AVAILABLE as $code => $_) {
            $out .= '<!-- lang:' . $code . " -->\n" . trim($sections[$code] ?? '') . "\n\n";
        }
        return rtrim($out) . "\n";
    }

    /** Public URL of an uploaded image, optionally a size variant (480, 960, 1600, og). */
    public static function imageUrl(string $slug, ?string $file, ?string $variant = null): ?string
    {
        if ($file === null || $file === '') {
            return null;
        }
        // No extension in the URL: hosts such as Plesk let nginx answer *.jpg/*.png itself
        // from public/, which would 404 before PHP sees the request. MediaController finds the file.
        $base = preg_replace('/\.[a-z]+$/', '', $file) ?? $file;
        return url('/media/events/' . $slug . '/' . $base . ($variant !== null ? '-' . $variant : ''));
    }

    public static function image(array $event, ?string $file): ?array
    {
        foreach ($event['images'] as $image) {
            if (($image['file'] ?? null) === $file) {
                return $image;
            }
        }
        return null;
    }

    /**
     * Copy an event as a new draft: its page, images and current booking form (not its form
     * history, bookings or codes). Returns the new slug: "<slug>-copy", "<slug>-copy-2", ...
     */
    public static function duplicate(string $slug, array $titleSuffix): string
    {
        $event = self::find($slug);
        if ($event === null) {
            throw new \InvalidArgumentException('Unknown event');
        }
        $base = substr($slug, 0, 70) . '-copy';
        $new = $base;
        for ($n = 2; is_dir(self::dir($new)); $n++) {
            $new = $base . '-' . $n;
        }
        $event['slug'] = $new;
        $event['status'] = 'draft';
        foreach (['el', 'en'] as $lang) {
            if (trim((string) ($event['title'][$lang] ?? '')) !== '') {
                $event['title'][$lang] .= ' ' . ($titleSuffix[$lang] ?? '');
            }
        }
        if (is_dir(self::uploadsDir($slug))) {
            self::copyDir(self::uploadsDir($slug), self::uploadsDir($new));
        }
        self::save($event);
        $form = EventForm::yaml($slug);
        if ($form !== null) {
            try {
                EventForm::save($new, $form);
            } catch (\App\Services\Forms\FormException) {
                // a broken form is copied as is, to be fixed in the copy
                file_put_contents(EventForm::path($new), $form, LOCK_EX);
            }
        }
        return $new;
    }

    private static function copyDir(string $from, string $to): void
    {
        is_dir($to) || mkdir($to, 0775, true);
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
        foreach ($items as $item) {
            $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
            $item->isDir() ? (is_dir($target) || mkdir($target, 0775, true)) : copy($item->getPathname(), $target);
        }
    }

    private static function removeDir(string $dir): void
    {
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
