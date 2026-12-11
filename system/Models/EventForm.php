<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Forms\FormDefinition;
use App\Services\Forms\FormException;

/**
 * The booking form of an event: content/events/<slug>/form.yaml. Every saved version is also
 * kept as forms/<hash>.yaml, so a booking's form_hash always points at the form it was made with.
 */
final class EventForm
{
    public static function path(string $slug): string
    {
        return Event::dir($slug) . '/form.yaml';
    }

    public static function yaml(string $slug): ?string
    {
        $file = self::path($slug);
        return is_file($file) ? (string) file_get_contents($file) : null;
    }

    /** The parsed form, or null when there is none. Throws FormException when it is broken. */
    public static function load(string $slug): ?FormDefinition
    {
        $yaml = self::yaml($slug);
        return $yaml === null ? null : FormDefinition::fromYaml($yaml);
    }

    /** Same as load(), but null for a broken form too (public pages must not crash). */
    public static function tryLoad(string $slug): ?FormDefinition
    {
        try {
            return self::load($slug);
        } catch (FormException) {
            return null;
        }
    }

    /** The form a booking was made with (forms/<hash>.yaml), or null when it is gone or broken. */
    public static function version(string $slug, string $hash): ?FormDefinition
    {
        $file = Event::dir($slug) . '/forms/' . (preg_match('/^[a-f0-9]{64}$/', $hash) ? $hash : 'x') . '.yaml';
        if (!is_file($file)) {
            return null;
        }
        try {
            return FormDefinition::fromYaml((string) file_get_contents($file));
        } catch (FormException) {
            return null;
        }
    }

    /** Validate and save. Throws FormException and writes nothing when the YAML is invalid. */
    public static function save(string $slug, string $yaml): FormDefinition
    {
        $yaml = str_replace("\r\n", "\n", $yaml);
        $form = FormDefinition::fromYaml($yaml);
        $dir = Event::dir($slug);
        is_dir($dir . '/forms') || mkdir($dir . '/forms', 0775, true);
        file_put_contents($dir . '/forms/' . $form->hash . '.yaml', $yaml, LOCK_EX);
        file_put_contents($dir . '/form.yaml.tmp', $yaml, LOCK_EX);
        rename($dir . '/form.yaml.tmp', self::path($slug));
        return $form;
    }

    /** A simple starter form for a new event. */
    public static function starter(): string
    {
        return (string) file_get_contents(SYSTEM_PATH . '/Services/Forms/starter.yaml');
    }
}
