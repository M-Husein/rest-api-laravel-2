<?php

namespace Programmeria\Seo\Support;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/**
 * Dual-write for page translations: every admin create/update/delete
 * through the API also writes lang/custom/page/{lang}/{name}.json.
 *
 * Why: the JSON files are the versionable source of truth (committed to the
 * repo, used by ImportPageTranslationsSeeder on fresh installs). Writing
 * both sides keeps DB and files in sync, so creating a page via the Admin
 * UI never requires a manual re-seed.
 *
 * Security: $name is mapped to a filename, so it is whitelisted to
 * lowercase alphanumerics and dashes only. A realpath containment check
 * runs as defense-in-depth even though the regex already rules out
 * traversal (no dots or slashes can pass it).
 */
final class PageTranslationFileSync
{
    public static function basePath(): string
    {
        return lang_path('custom/page');
    }

    /**
     * @throws InvalidArgumentException when lang/name are not file-safe.
     */
    public static function assertSafe(string $lang, string $name): void
    {
        if (! preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/', $lang)) {
            throw new InvalidArgumentException("Unsafe locale for page file: [{$lang}].");
        }
        if (! preg_match('/^[a-z0-9-]+$/', $name)) {
            throw new InvalidArgumentException("Unsafe page name for page file: [{$name}].");
        }
    }

    public static function pathFor(string $lang, string $name): string
    {
        self::assertSafe($lang, $name);

        $dir = self::basePath()."/{$lang}";
        File::ensureDirectoryExists($dir);

        $realBase = realpath(self::basePath());
        $realDir = realpath($dir);
        if ($realBase === false || $realDir === false || ! str_starts_with($realDir, $realBase)) {
            throw new InvalidArgumentException("Page file path escapes the page directory.");
        }

        return "{$realDir}/{$name}.json";
    }

    /**
     * Write (or overwrite) the JSON file for a page translation.
     *
     * @param array<string,mixed> $text
     */
    public static function sync(string $lang, string $name, array $text): void
    {
        File::put(
            self::pathFor($lang, $name),
            json_encode($text, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    /**
     * Remove the JSON file for a page translation. Idempotent.
     */
    public static function forget(string $lang, string $name): void
    {
        self::assertSafe($lang, $name);

        $path = self::basePath()."/{$lang}/{$name}.json";
        if (File::exists($path)) {
            File::delete($path);
        }
    }
}
