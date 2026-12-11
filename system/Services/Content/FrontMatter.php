<?php

declare(strict_types=1);

namespace App\Services\Content;

/** "---\n<yaml>\n---\n<markdown>" files. */
final class FrontMatter
{
    /** @return array{0:array, 1:string} data and body */
    public static function parse(string $text): array
    {
        $text = ltrim(str_replace("\r\n", "\n", $text), "\xEF\xBB\xBF");
        if (!preg_match('/^---\n(.*?)\n---[ \t]*(?:\n|$)(.*)$/s', $text, $m)) {
            return [[], $text];
        }
        $data = Yaml::parse($m[1]);
        return [is_array($data) ? $data : [], ltrim($m[2], "\n")];
    }

    public static function build(array $data, string $body): string
    {
        return "---\n" . Yaml::dump($data) . "---\n\n" . ltrim($body, "\n");
    }
}
