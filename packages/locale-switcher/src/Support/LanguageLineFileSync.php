<?php

namespace Programmeria\LocaleSwitcher\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Single-direction file sync for language_lines updates.
 *
 * Scope (deliberate): only groups backed by JSON files are writable —
 * - `common` → lang/custom/common/{locale}.json (nested structure, dot-notation keys)
 * - `system` → lang/{locale}.json (flat structure)
 *
 * PHP groups (auth, validation, ...) and vendor groups are read-only:
 * rewriting code files from admin input is an injection surface, so the
 * controller rejects them with 422 before this service is ever called.
 *
 * Dotted keys are expanded with Arr::set (mirroring how
 * TranslationImporter flattens them on import and how
 * LanguageLine::getTranslationsForGroup() re-nests them on read).
 */
final class LanguageLineFileSync
{
    /**
     * Groups whose source is a writable JSON file.
     *
     * @return list<string>
     */
    public static function writableGroups(): array
    {
        return ['common', 'system'];
    }

    /**
     * Whether a group has a JSON source file (dual-write applies).
     * Other groups (PHP, vendor) are DB-only.
     */
    public static function isFileBacked(string $group): bool
    {
        return in_array($group, self::writableGroups(), true);
    }

    public static function assertWritable(string $group, string $key): void
    {
        if (! in_array($group, self::writableGroups(), true)) {
            throw new InvalidArgumentException("Group [{$group}] is read-only.");
        }
        if ($key === '' || strlen($key) > 255 || ! preg_match('/^[A-Za-z0-9_.:-]+$/', $key)) {
            throw new InvalidArgumentException("Unsafe language line key [{$key}].");
        }
    }

    /**
     * Read the source file for a group+locale as an array.
     *
     * @return array<string,mixed>
     */
    public static function readFile(string $group, string $locale): array
    {
        $path = self::pathFor($group, $locale);
        if (! File::exists($path)) {
            return [];
        }
        $decoded = json_decode(File::get($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function pathFor(string $group, string $locale): string
    {
        if (! preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $locale)) {
            throw new InvalidArgumentException("Unsafe locale for language file [{$locale}].");
        }

        $base = match ($group) {
            'common' => lang_path('custom/common'),
            'system' => lang_path(),
            default => throw new InvalidArgumentException("Group [{$group}] is read-only."),
        };

        // Both layouts store one file per locale directly under $base:
        // common → lang/custom/common/{locale}.json, system → lang/{locale}.json.
        $dir = $base;
        File::ensureDirectoryExists($dir);

        $realBase = realpath($base);
        $realDir = realpath($dir);
        if ($realBase === false || $realDir === false || ! str_starts_with($realDir, $realBase)) {
            throw new InvalidArgumentException('Language file path escapes its directory.');
        }

        return "{$realDir}/{$locale}.json";
    }

    /**
     * Write one key's per-locale texts into the source JSON files.
     *
     * @param array<string,string> $text locale => string
     */
    public static function sync(string $group, string $key, array $text): void
    {
        self::assertWritable($group, $key);

        foreach ($text as $locale => $value) {
            if (! is_string($locale) || ! is_string($value)) {
                throw new InvalidArgumentException('Language line text must map locales to strings.');
            }
            $data = self::readFile($group, $locale);
            Arr::set($data, $key, $value);
            File::put(
                self::pathFor($group, $locale),
                json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
            );
        }
    }
}
