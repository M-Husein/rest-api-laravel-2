<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Spatie\TranslationLoader\LanguageLine;
use Tests\TestCase;

/**
 * Admin management for language_lines (text-only updates).
 *
 * Scope lock: update only — group+key immutable, only JSON-backed groups
 * (common, system) writable, PHP/vendor groups read-only. Dual-write keeps
 * the source JSON files in sync so no re-seed is needed.
 */
class LanguageLineTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'username' => fake()->unique()->userName(),
        ], $attributes));
    }

    private function withRbacPreset(string $preset, callable $callback): void
    {
        $path = base_path('features.json');
        $original = file_get_contents($path);

        RbacPreset::write($preset);

        try {
            $callback();
        } finally {
            file_put_contents($path, $original);
            RbacPreset::forget();
        }
    }

    private function commonFile(string $locale): string
    {
        return lang_path("custom/common/{$locale}.json");
    }

    /** @return array<string,string> original contents keyed by path */
    private function backupCommonFiles(): array
    {
        $backup = [];
        foreach (['en', 'id'] as $locale) {
            $path = $this->commonFile($locale);
            $backup[$path] = File::exists($path) ? File::get($path) : null;
        }

        return $backup;
    }

    /** @param array<string,string|null> $backup */
    private function restoreCommonFiles(array $backup): void
    {
        foreach ($backup as $path => $contents) {
            if ($contents === null) {
                if (File::exists($path)) {
                    File::delete($path);
                }
            } else {
                File::put($path, $contents);
            }
        }
    }

    private function fileValue(string $locale, string $dottedKey): mixed
    {
        return Arr::get(json_decode(File::get($this->commonFile($locale)), true), $dottedKey);
    }

    public function test_admin_can_update_common_text_and_file_is_written(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());
            $backup = $this->backupCommonFiles();

            try {
                $line = LanguageLine::create([
                    'group' => 'common',
                    'key' => 'test.page.heading',
                    'text' => ['en' => 'Before', 'id' => 'Sebelum'],
                ]);

                $response = $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                    'text' => ['en' => 'After', 'id' => 'Sesudah'],
                ]);

                $response->assertOk()
                    ->assertJsonPath('data.text.en', 'After')
                    ->assertJsonPath('data.text.id', 'Sesudah');

                $this->assertSame('After', $this->fileValue('en', 'test.page.heading'));
                $this->assertSame('Sesudah', $this->fileValue('id', 'test.page.heading'));

                // Public endpoint serves it immediately.
                $this->getJson('/api/v1/locales/en/common')
                    ->assertOk()
                    ->assertJsonPath('data.test.page.heading', 'After');
            } finally {
                $this->restoreCommonFiles($backup);
            }
        });
    }

    public function test_update_php_group_writes_db_only(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $line = LanguageLine::create([
                'group' => 'auth',
                'key' => 'failed',
                'text' => ['en' => 'These credentials do not match.'],
            ]);

            // Any group is editable; PHP groups skip the file dual-write.
            $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                'text' => ['en' => 'These credentials do not match (edited).'],
            ])->assertOk()
                ->assertJsonPath('data.text.en', 'These credentials do not match (edited).');

            $this->assertSame(
                'These credentials do not match (edited).',
                $line->fresh()->getTranslation('en')
            );
        });
    }

    public function test_update_rejects_adding_a_locale(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $line = LanguageLine::create([
                'group' => 'common',
                'key' => 'test.no-add',
                'text' => ['en' => 'Hi'],
            ]);

            $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                'text' => ['en' => 'Hi', 'id' => 'Halo'],
            ])->assertStatus(422)
                ->assertJsonPath('error.code', 'TEXT_KEYS_MISMATCH');

            $this->assertSame(['en' => 'Hi'], $line->fresh()->text);
        });
    }

    public function test_update_rejects_removing_a_locale(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $line = LanguageLine::create([
                'group' => 'common',
                'key' => 'test.no-drop',
                'text' => ['en' => 'Hi', 'id' => 'Halo'],
            ]);

            $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                'text' => ['en' => 'Hi'],
            ])->assertStatus(422)
                ->assertJsonPath('error.code', 'TEXT_KEYS_MISMATCH');

            $this->assertSame(['en' => 'Hi', 'id' => 'Halo'], $line->fresh()->text);
        });
    }

    public function test_group_and_key_are_immutable(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());
            $backup = $this->backupCommonFiles();

            try {
                $line = LanguageLine::create([
                    'group' => 'common',
                    'key' => 'test.immutable',
                    'text' => ['en' => 'Keep'],
                ]);

                $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                    'group' => 'system',
                    'key' => 'test.changed',
                    'text' => ['en' => 'Changed'],
                ])->assertOk();

                $fresh = $line->fresh();
                $this->assertSame('common', $fresh->group);
                $this->assertSame('test.immutable', $fresh->key);
                $this->assertSame('Changed', $fresh->getTranslation('en'));
                // File follows the ORIGINAL group+key, not the ignored ones.
                $this->assertSame('Changed', $this->fileValue('en', 'test.immutable'));
            } finally {
                $this->restoreCommonFiles($backup);
            }
        });
    }

    public function test_update_rejects_unsupported_locale(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $line = LanguageLine::create([
                'group' => 'common',
                'key' => 'test.locale-guard',
                'text' => ['en' => 'Hi'],
            ]);

            $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                'text' => ['xx' => 'Hacked'],
            ])->assertStatus(422)
                ->assertJsonPath('error.code', 'UNSUPPORTED_LOCALE');
        });
    }

    public function test_index_lists_all_groups_including_readonly_ones(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            LanguageLine::create(['group' => 'auth', 'key' => 'failed', 'text' => ['en' => 'Nope.']]);
            LanguageLine::create(['group' => 'common', 'key' => 'test.visible', 'text' => ['en' => 'Yes']]);

            $response = $this->getJson('/api/v1/admin/language-lines?perPage=50');
            $response->assertOk();

            $groups = collect($response->json('data'))->pluck('group')->all();
            $this->assertContains('auth', $groups);
            $this->assertContains('common', $groups);

            // Sensitive contract holds: no envelope leftovers.
            $this->assertArrayNotHasKey('success', $response->json());
        });
    }

    public function test_create_and_delete_routes_do_not_exist(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            // Scope lock: update-only for now.
            $this->postJson('/api/v1/admin/language-lines', [
                'group' => 'common',
                'key' => 'test.no-create',
                'text' => ['en' => 'Nope'],
            ])->assertStatus(405);

            $line = LanguageLine::create([
                'group' => 'common',
                'key' => 'test.no-delete',
                'text' => ['en' => 'Keep me'],
            ]);

            $this->deleteJson("/api/v1/admin/language-lines/{$line->id}")->assertStatus(405);
            $this->assertNotNull($line->fresh());
        });
    }

    public function test_non_admin_cannot_manage_language_lines(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $member = $this->makeUser();
            $member->assignRole('Member');
            Sanctum::actingAs($member);

            $line = LanguageLine::create([
                'group' => 'common',
                'key' => 'test.forbidden',
                'text' => ['en' => 'Hi'],
            ]);

            $this->getJson('/api/v1/admin/language-lines')->assertForbidden();
            $this->putJson("/api/v1/admin/language-lines/{$line->id}", [
                'text' => ['en' => 'Hacked'],
            ])->assertForbidden();

            $this->assertSame('Hi', $line->fresh()->getTranslation('en'));
        });
    }
}
