<?php

namespace Programmeria\LocaleSwitcher\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Programmeria\LocaleSwitcher\Support\LanguageLineFileSync;
use Spatie\TranslationLoader\LanguageLine;

/**
 * Admin management for language_lines (text column only).
 *
 * Scope (deliberate, for now): update only — no create/delete routes.
 * group+key are immutable; only `text` (per-locale strings) is editable,
 * and only for JSON-backed groups (`common`, `system`). PHP/vendor groups
 * are read-only (list/show) because rewriting code files from admin input
 * is an injection surface.
 *
 * Updates dual-write the source JSON file (LanguageLineFileSync), so no
 * re-seed or locale:sync is needed afterwards. Spatie's per-group cache
 * is flushed automatically by the model's saved/deleted events.
 */
class LanguageLineController extends Controller
{
    /**
     * Display a paginated listing of language lines.
     *
     * Supports: ?q= (search key), ?filter[group]=, ?sort= (-prefix for desc).
     */
    public function index(Request $request): JsonResponse
    {
        $query = LanguageLine::query();

        if ($q = trim((string) $request->query('q', ''))) {
            $like = config('database.default') === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($inner) use ($q, $like) {
                $inner->where('key', $like, "%{$q}%")
                    ->orWhere('group', $like, "%{$q}%");
            });
        }

        $filterGroup = $request->query('filter', [])['group'] ?? null;
        if (is_string($filterGroup) && $filterGroup !== '') {
            $query->where('group', $filterGroup);
        } elseif (is_array($filterGroup) && $filterGroup !== []) {
            $query->whereIn('group', array_values($filterGroup));
        }

        $allowedSort = ['group', 'key', 'updated_at'];
        foreach (explode(',', (string) $request->query('sort', '')) as $column) {
            $column = trim($column);
            if ($column === '') {
                continue;
            }
            $dir = str_starts_with($column, '-') ? 'desc' : 'asc';
            $column = ltrim($column, '-');
            if (in_array($column, $allowedSort, true)) {
                $query->orderBy($column, $dir);
            }
        }

        $query->orderBy('id');

        return match ($request->query('mode', 'table')) {
            'all' => jsonSuccess($query->get()),
            'lazy' => jsonLazy($query->simplePaginate($this->perPage())),
            default => jsonPaginated($query->paginate($this->perPage())),
        };
    }

    /**
     * Display the specified language line.
     */
    public function show(int $id): JsonResponse
    {
        return jsonSuccess(LanguageLine::query()->findOrFail($id));
    }

    /**
     * Update the text of a language line (group+key immutable).
     *
     * Any group is editable, but only existing content may change: the
     * submitted locale set must exactly match the row's current locales
     * (no locales added or removed). File dual-write applies to JSON-backed
     * groups only (common, system); other groups are DB-only.
     */
    public function update(Request $request, int $id): JsonResponse
    {
        $line = LanguageLine::query()->findOrFail($id);

        $validated = $request->validate([
            'text' => ['required', 'array', 'min:1'],
            'text.*' => ['nullable', 'string', 'max:5000'],
        ]);

        $supported = config('localizer.supported_locales', []);
        foreach (array_keys($validated['text']) as $locale) {
            if (! in_array($locale, $supported, true)) {
                return jsonError(
                    "Unsupported locale [{$locale}].",
                    422,
                    errorCode: 'UNSUPPORTED_LOCALE'
                );
            }
        }

        $existing = array_keys($line->text ?? []);
        sort($existing);
        $incoming = array_keys($validated['text']);
        sort($incoming);
        if ($existing !== [] && $incoming !== $existing) {
            return jsonError(
                'Text must contain exactly the existing locales: '.implode(', ', $existing).'.',
                422,
                errorCode: 'TEXT_KEYS_MISMATCH'
            );
        }

        // Drop nulls/empty locales? Keep as sent — an empty string is a valid
        // intentional blank, while null removes nothing. Normalize: cast all
        // values to string, drop null entries.
        $text = [];
        foreach ($validated['text'] as $locale => $value) {
            if ($value !== null) {
                $text[$locale] = (string) $value;
            }
        }

        $oldText = $line->text ?? [];

        $line->update(['text' => $text]);

        // Dual-write the source JSON file for JSON-backed groups only
        // (common, system). Other groups live in the DB; their source files
        // stay untouched. On FS failure the DB row already holds the new
        // content — restore the previous file content best-effort and report
        // an explicit, retryable 500.
        if (LanguageLineFileSync::isFileBacked($line->group)) {
            try {
                LanguageLineFileSync::sync($line->group, $line->key, $text);
            } catch (\Throwable $fileError) {
                report($fileError);
                try {
                    LanguageLineFileSync::sync($line->group, $line->key, is_array($oldText) ? $oldText : []);
                } catch (\Throwable) {
                }

                return jsonError('Text updated in database, but the translation file could not be written. Please re-save.', 500, errorCode: 'FILE_SYNC_FAILED');
            }
        }

        return jsonSuccess($line->fresh());
    }

    private function perPage(): int
    {
        return max(1, min((int) request('perPage', 10), 100));
    }
}
