<?php

declare(strict_types=1);

namespace App\Services\Forms;

use App\Services\Content\Yaml;
use App\Services\Content\YamlException;

/**
 * Glue between the visual form builder (public/assets/js/form-builder.js) and the stored YAML
 * (ADR 0013). The builder edits the parsed form as JSON; saving turns it back into YAML, which
 * stays the one stored format. Keys the builder does not know are carried through untouched.
 */
final class FormBuilder
{
    /** Template names, in the order they are offered (files in templates/<name>.yaml). */
    public const TEMPLATES = ['simple', 'conference', 'festival', 'tickets'];

    private const HEADER = "# Booking form, saved from the visual builder. Prices are in cents (9500 = 95.00).\n"
        . "# Dates are in the timezone below. Full reference: docs/BOOKING_FORM.md\n";

    /** The builder's JSON as a form array. Throws FormException when it is not a JSON object. */
    public static function fromJson(string $json): array
    {
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new FormException(['The builder sent data that could not be read. Reload the page and try again.']);
        }
        if (!is_array($data) || array_is_list($data)) {
            throw new FormException(['The builder sent data that could not be read. Reload the page and try again.']);
        }
        return $data;
    }

    /** Readable YAML for a form array: canonical key order on top, small maps on one line. */
    public static function toYaml(array $data): string
    {
        $top = [];
        foreach (['version', 'currency', 'timezone', 'settings', 'quotas', 'steps'] as $key) {
            if (array_key_exists($key, $data)) {
                $top[$key] = $data[$key];
            }
        }
        $top += $data;
        if (($top['quotas'] ?? null) === []) {
            unset($top['quotas']);
        }
        return self::HEADER . Yaml::dump($top, true);
    }

    /** The form as an array for the builder, or null when the YAML itself cannot be read. */
    public static function data(string $yaml): ?array
    {
        try {
            $data = Yaml::parse($yaml);
        } catch (YamlException) {
            return null;
        }
        return is_array($data) && !array_is_list($data) ? $data : ($data === null ? [] : null);
    }

    public static function templateYaml(string $name): ?string
    {
        if (!in_array($name, self::TEMPLATES, true)) {
            return null;
        }
        return (string) file_get_contents(__DIR__ . '/templates/' . $name . '.yaml');
    }

    /** @return array<string,array> template name => parsed form */
    public static function templates(): array
    {
        $out = [];
        foreach (self::TEMPLATES as $name) {
            $out[$name] = (array) self::data((string) self::templateYaml($name));
        }
        return $out;
    }
}
