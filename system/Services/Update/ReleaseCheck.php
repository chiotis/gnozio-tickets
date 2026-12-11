<?php

declare(strict_types=1);

namespace App\Services\Update;

/**
 * Checks run by `bin/console release:check` before a tag is pushed:
 * VERSION is SemVer, CHANGELOG has a section for it, migrations are well numbered,
 * and (when given) the tag matches VERSION.
 */
final class ReleaseCheck
{
    public function __construct(private string $basePath)
    {
    }

    /** @return list<string> problems; empty means ready */
    public function run(?string $tag = null): array
    {
        $problems = [];
        $version = trim((string) @file_get_contents($this->basePath . '/VERSION'));
        if (!Version::isValid($version)) {
            $problems[] = "VERSION '{$version}' is not SemVer (MAJOR.MINOR.PATCH)";
            return $problems;
        }
        if ($tag !== null && ltrim($tag, 'v') !== $version) {
            $problems[] = "Tag {$tag} does not match VERSION {$version}";
        }
        if (self::changelogSection((string) @file_get_contents($this->basePath . '/CHANGELOG.md'), $version) === null) {
            $problems[] = "CHANGELOG.md has no '## [{$version}]' section";
        }
        $numbers = [];
        foreach (scandir($this->basePath . '/system/Migrations') ?: [] as $file) {
            if ($file === '.' || $file === '..' || $file === '.gitkeep') {
                continue;
            }
            if (!preg_match('/^(\d{4})_[a-z0-9_]+\.(sql|php)$/', $file, $m)) {
                $problems[] = "Migration '{$file}' does not follow NNNN_description.sql|php";
                continue;
            }
            $numbers[] = (int) $m[1];
        }
        sort($numbers);
        foreach ($numbers as $i => $n) {
            if ($n !== $i + 1) {
                $problems[] = 'Migration numbers must run 0001, 0002, ... without gaps or duplicates';
                break;
            }
        }
        return $problems;
    }

    /** The body of '## [x.y.z]' in a Keep a Changelog file, or null. */
    public static function changelogSection(string $changelog, string $version): ?string
    {
        $pattern = '/^## \[' . preg_quote($version, '/') . '\][^\n]*\n(.*?)(?=^## \[|\z)/ms';
        return preg_match($pattern, $changelog, $m) ? trim($m[1]) : null;
    }
}
