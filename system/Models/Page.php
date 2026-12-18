<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Lang;
use App\Services\Content\FrontMatter;

/**
 * Site pages (terms, privacy, and any page the vendor adds) in content/pages/<slug>.md.
 * Front matter: title (per language), footer (link in the site footer), order. Body: one
 * Markdown section per language, as an event's about text (Event::buildBody).
 */
final class Page
{
    /** Pages the app links to itself (sign-up, booking form): they cannot be deleted or renamed. */
    public const BUILTIN = ['terms', 'privacy'];

    /** Slugs that would clash with app routes if a page were served at /<slug>. Pages live at /p/<slug>, but keep these clear anyway. */
    private const RESERVED = ['p', 'admin', 'e', 'new'];

    /**
     * Placeholder texts that earlier versions shipped in content.dist/pages/. Installations still
     * have them in their files; they count as no text, so the pages stay unlinked until written.
     */
    private const PLACEHOLDERS = [
        'Write your booking terms here.', 'Write your privacy notice here.',
        'Γράψτε εδώ τους όρους κράτησης (Διαχείριση → Σελίδες).', 'Write your booking terms here (Admin → Pages).',
        'Γράψτε εδώ την πολιτική απορρήτου (Διαχείριση → Σελίδες).', 'Write your privacy policy here (Admin → Pages).',
    ];

    public static function path(string $slug): string
    {
        return CONTENT_PATH . '/pages/' . $slug . '.md';
    }

    public static function validSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9](?:[a-z0-9-]{0,58}[a-z0-9])?$/', $slug) && !in_array($slug, self::RESERVED, true);
    }

    /** Public URL of a page. */
    public static function url(string $slug): string
    {
        return in_array($slug, self::BUILTIN, true) ? '/' . $slug : '/p/' . $slug;
    }

    /**
     * @return array{slug:string, title:array<string,string>, body:array<string,string>, footer:bool, order:int, builtin:bool, exists:bool}|null
     */
    public static function find(string $slug): ?array
    {
        if (!self::validSlug($slug)) {
            return null;
        }
        $file = self::path($slug);
        if (!is_file($file)) {
            return in_array($slug, self::BUILTIN, true) ? self::blank($slug) : null;
        }
        [$data, $body] = FrontMatter::parse((string) file_get_contents($file));
        $title = $data['title'] ?? '';
        $builtin = in_array($slug, self::BUILTIN, true);
        if (!is_array($title)) {
            // Files from before Admin → Pages had one English title; the shipped "Terms"/"Privacy"
            // give way to the translated default so Greek visitors see "Όροι χρήσης".
            $title = $builtin && in_array($title, ['Terms', 'Privacy'], true) ? '' : (string) $title;
            $title = array_fill_keys(array_keys(Lang::AVAILABLE), $title);
        }
        $sections = array_map(static fn (string $text) => in_array($text, self::PLACEHOLDERS, true) ? '' : $text, Event::aboutSections($body));
        return [
            'slug' => $slug,
            'title' => array_map('strval', array_merge(array_fill_keys(array_keys(Lang::AVAILABLE), ''), array_filter($title, 'is_scalar'))),
            'body' => array_merge(array_fill_keys(array_keys(Lang::AVAILABLE), ''), $sections),
            'footer' => $builtin ? true : (bool) ($data['footer'] ?? false),
            'order' => (int) ($data['order'] ?? 0),
            'builtin' => $builtin,
            'exists' => true,
        ];
    }

    /** All pages, built-in first, then by order and slug. */
    public static function all(): array
    {
        $slugs = self::BUILTIN;
        foreach (glob(CONTENT_PATH . '/pages/*.md') ?: [] as $file) {
            $slugs[] = basename($file, '.md');
        }
        $pages = array_values(array_filter(array_map([self::class, 'find'], array_unique($slugs))));
        $rank = static fn (array $p) => [$p['builtin'] ? array_search($p['slug'], self::BUILTIN, true) : count(self::BUILTIN), $p['order'], $p['slug']];
        usort($pages, static fn ($a, $b) => $rank($a) <=> $rank($b));
        return $pages;
    }

    /** Pages linked in the site footer: built-in pages that have text, then the vendor's own. */
    public static function footer(): array
    {
        return array_values(array_filter(self::all(), static fn ($p) => $p['footer'] && $p['exists'] && self::hasText($p)));
    }

    public static function hasText(array $page): bool
    {
        return trim(implode('', $page['body'])) !== '';
    }

    /** Whether a page exists and has text, so that a link to it leads somewhere. */
    public static function published(string $slug): bool
    {
        $page = self::find($slug);
        return $page !== null && $page['exists'] && self::hasText($page);
    }

    /** Title in the current language, with a fallback for the built-in pages. */
    public static function title(array $page): string
    {
        $title = tr($page['title']);
        if ($title === '' && $page['builtin']) {
            return t('footer.' . $page['slug']);
        }
        return $title !== '' ? $title : $page['slug'];
    }

    /**
     * Write a page. A new slug for an existing page renames its file.
     * @param array{title:array, body:array, footer?:bool, order?:int} $page
     */
    public static function save(string $slug, array $page, ?string $previousSlug = null): void
    {
        if (!self::validSlug($slug)) {
            throw new \InvalidArgumentException('Invalid page slug');
        }
        $dir = CONTENT_PATH . '/pages';
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new \RuntimeException('Cannot create ' . $dir);
        }
        $data = [];
        if (is_file(self::path($previousSlug ?? $slug))) {
            [$data] = FrontMatter::parse((string) file_get_contents(self::path($previousSlug ?? $slug)));
        }
        $data['title'] = array_intersect_key(array_map('strval', $page['title']), Lang::AVAILABLE);
        if (!in_array($slug, self::BUILTIN, true)) {
            $data['footer'] = (bool) ($page['footer'] ?? false);
            $data['order'] = (int) ($page['order'] ?? 0);
        }
        $body = Event::buildBody(array_intersect_key(array_map('strval', $page['body']), Lang::AVAILABLE));
        $tmp = self::path($slug) . '.tmp';
        file_put_contents($tmp, FrontMatter::build($data, $body), LOCK_EX);
        rename($tmp, self::path($slug));
        if ($previousSlug !== null && $previousSlug !== $slug && is_file(self::path($previousSlug))) {
            unlink(self::path($previousSlug));
        }
    }

    public static function delete(string $slug): void
    {
        if (in_array($slug, self::BUILTIN, true) || !self::validSlug($slug)) {
            throw new \InvalidArgumentException('This page cannot be deleted');
        }
        if (is_file(self::path($slug))) {
            unlink(self::path($slug));
        }
    }

    private static function blank(string $slug): array
    {
        $empty = array_fill_keys(array_keys(Lang::AVAILABLE), '');
        return ['slug' => $slug, 'title' => $empty, 'body' => $empty, 'footer' => true, 'order' => 0, 'builtin' => true, 'exists' => false];
    }
}
