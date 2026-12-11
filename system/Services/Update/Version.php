<?php

declare(strict_types=1);

namespace App\Services\Update;

use InvalidArgumentException;

/** SemVer parsing and comparison (MAJOR.MINOR.PATCH with an optional -pre.release part). */
final class Version
{
    private const PATTERN = '/^v?(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)(?:-([0-9A-Za-z-]+(?:\.[0-9A-Za-z-]+)*))?$/';

    public static function isValid(string $version): bool
    {
        return (bool) preg_match(self::PATTERN, trim($version));
    }

    /** @return array{major:int, minor:int, patch:int, pre:string} */
    public static function parse(string $version): array
    {
        if (!preg_match(self::PATTERN, trim($version), $m)) {
            throw new InvalidArgumentException('Not a SemVer version: ' . $version);
        }
        return ['major' => (int) $m[1], 'minor' => (int) $m[2], 'patch' => (int) $m[3], 'pre' => $m[4] ?? ''];
    }

    /** -1, 0 or 1, following SemVer precedence (1.0.0-beta.2 < 1.0.0-beta.10 < 1.0.0). */
    public static function compare(string $a, string $b): int
    {
        $x = self::parse($a);
        $y = self::parse($b);
        foreach (['major', 'minor', 'patch'] as $part) {
            if ($x[$part] !== $y[$part]) {
                return $x[$part] <=> $y[$part];
            }
        }
        if ($x['pre'] === $y['pre']) {
            return 0;
        }
        if ($x['pre'] === '') {
            return 1;
        }
        if ($y['pre'] === '') {
            return -1;
        }
        $xs = explode('.', $x['pre']);
        $ys = explode('.', $y['pre']);
        for ($i = 0, $n = max(count($xs), count($ys)); $i < $n; $i++) {
            if (!isset($xs[$i])) {
                return -1;
            }
            if (!isset($ys[$i])) {
                return 1;
            }
            $xNum = ctype_digit($xs[$i]);
            $yNum = ctype_digit($ys[$i]);
            $cmp = match (true) {
                $xNum && $yNum => (int) $xs[$i] <=> (int) $ys[$i],
                $xNum => -1,
                $yNum => 1,
                default => strcmp($xs[$i], $ys[$i]) <=> 0,
            };
            if ($cmp !== 0) {
                return $cmp;
            }
        }
        return 0;
    }

    public static function isPrerelease(string $version): bool
    {
        return self::parse($version)['pre'] !== '';
    }
}
