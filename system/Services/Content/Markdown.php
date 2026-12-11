<?php

declare(strict_types=1);

namespace App\Services\Content;

/**
 * A safe Markdown subset for event texts and pages: headings, paragraphs, line breaks,
 * bullet and numbered lists, block quotes, rules, **bold**, *italic*, `code` and links.
 * All input is escaped first, so raw HTML is shown as text, never rendered.
 */
final class Markdown
{
    public static function toHtml(string $markdown): string
    {
        $lines = preg_split('/\r\n|\n|\r/', trim($markdown)) ?: [];
        $html = [];
        $para = [];
        $list = null;   // ['ul'|'ol', items[]]
        $quote = [];

        $flushPara = static function () use (&$para, &$html): void {
            if ($para) {
                $html[] = '<p>' . implode("<br>\n", array_map([self::class, 'inline'], $para)) . '</p>';
                $para = [];
            }
        };
        $flushList = static function () use (&$list, &$html): void {
            if ($list) {
                $html[] = "<{$list[0]}>" . implode('', array_map(static fn ($i) => '<li>' . self::inline($i) . '</li>', $list[1])) . "</{$list[0]}>";
                $list = null;
            }
        };
        $flushQuote = static function () use (&$quote, &$html): void {
            if ($quote) {
                $html[] = '<blockquote>' . self::toHtml(implode("\n", $quote)) . '</blockquote>';
                $quote = [];
            }
        };

        foreach ($lines as $line) {
            $trim = trim($line);
            if (preg_match('/^>\s?(.*)$/', $trim, $m)) {
                $flushPara();
                $flushList();
                $quote[] = $m[1];
                continue;
            }
            $flushQuote();
            if ($trim === '') {
                $flushPara();
                $flushList();
            } elseif (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $trim, $m)) {
                $flushPara();
                $flushList();
                $level = min(6, strlen($m[1]) + 1); // # is the page title already: start at <h2>
                $html[] = "<h{$level}>" . self::inline($m[2]) . "</h{$level}>";
            } elseif (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $trim)) {
                $flushPara();
                $flushList();
                $html[] = '<hr>';
            } elseif (preg_match('/^[-*+]\s+(.*)$/', $trim, $m) || preg_match('/^\d+[.)]\s+(.*)$/', $trim, $m)) {
                $flushPara();
                $type = preg_match('/^\d/', $trim) ? 'ol' : 'ul';
                if ($list && $list[0] !== $type) {
                    $flushList();
                }
                $list ??= [$type, []];
                $list[1][] = $m[1];
            } elseif ($list && preg_match('/^\s{2,}\S/', $line)) {
                $list[1][count($list[1]) - 1] .= ' ' . $trim; // continuation of a list item
            } else {
                $flushList();
                $para[] = $trim;
            }
        }
        $flushQuote();
        $flushPara();
        $flushList();
        return implode("\n", $html);
    }

    /** Inline formatting on one line of text. */
    public static function inline(string $text): string
    {
        $codes = [];
        $text = preg_replace_callback('/`([^`]+)`/', static function ($m) use (&$codes) {
            $codes[] = '<code>' . e($m[1]) . '</code>';
            return "\x01" . (count($codes) - 1) . "\x01";
        }, $text) ?? $text;

        $links = [];
        $text = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function ($m) use (&$links) {
            $url = $m[2];
            if (!preg_match('#^(https?://|mailto:|tel:|/|\#)#i', $url)) {
                return $m[0];
            }
            $external = (bool) preg_match('#^https?://#i', $url);
            $links[] = '<a href="' . e($url) . '"' . ($external ? ' rel="noopener noreferrer" target="_blank"' : '') . '>' . self::emphasis(e($m[1])) . '</a>';
            return "\x02" . (count($links) - 1) . "\x02";
        }, $text) ?? $text;

        $text = self::emphasis(e($text));
        $text = preg_replace_callback('/\x02(\d+)\x02/', static fn ($m) => $links[(int) $m[1]], $text) ?? $text;
        return preg_replace_callback('/\x01(\d+)\x01/', static fn ($m) => $codes[(int) $m[1]], $text) ?? $text;
    }

    private static function emphasis(string $escaped): string
    {
        $escaped = preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/(?<![\w*])\*(?=\S)(.+?)(?<=\S)\*(?![\w*])/u', '<em>$1</em>', $escaped) ?? $escaped;
        return preg_replace('/(?<![\w_])_(?=\S)(.+?)(?<=\S)_(?![\w_])/u', '<em>$1</em>', $escaped) ?? $escaped;
    }
}
