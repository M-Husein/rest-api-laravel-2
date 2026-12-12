<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Programmeria\Seo\Models\PageTranslation;
use Programmeria\Seo\SeoServiceProvider;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(SeoServiceProvider::class)) {
            $this->markTestSkipped('The seo package is not installed.');
        }
    }

    public function test_home_page_renders_meta_and_structured_data(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('<title>', false);
        $response->assertSee('rel="canonical"', false);
        $response->assertSee('application/ld+json', false);
        $response->assertSee('WebSite', false);
        $response->assertSee('Organization', false);
    }

    public function test_page_translation_endpoint_returns_localized_content(): void
    {
        PageTranslation::create([
            'name' => 'contact-us',
            'lang' => 'en',
            'text' => ['title' => 'Contact Us', 'desc' => 'Reach our team'],
        ]);

        $response = $this->getJson('/api/v1/locales/en/page/contact-us');

        $response->assertOk();
        $response->assertJsonPath('data.title', 'Contact Us');
        $response->assertJsonPath('data.desc', 'Reach our team');
    }

    public function test_localized_page_uses_canonical_hreflang_urls(): void
    {
        $response = $this->get('/id/articles');

        $response->assertOk();
        $response->assertSee('href="'.url('/articles').'" hreflang="en"', false);
        $response->assertSee('href="'.url('/id/articles').'" hreflang="id"', false);
        $response->assertSee('href="'.url('/articles').'" hreflang="x-default"', false);
    }

    // --- Admin page-translation management (dual-write DB + JSON file) ---

    private function makeUser(): User
    {
        return User::factory()->create([
            'username' => fake()->unique()->userName(),
        ]);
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

    private function pageFile(string $lang, string $name): string
    {
        return lang_path("custom/page/{$lang}/{$name}.json");
    }

    private function cleanupPage(string $lang, string ...$names): void
    {
        foreach ($names as $name) {
            PageTranslation::query()
                ->where('name', $name)
                ->where('lang', $lang)
                ->delete();
            $file = $this->pageFile($lang, $name);
            if (File::exists($file)) {
                File::delete($file);
            }
        }
    }

    public function test_admin_can_create_page_translation_and_file_is_written(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            try {
                $response = $this->postJson('/api/v1/admin/page-translations', [
                    'name' => 'test-admin-page',
                    'lang' => 'en',
                    'text' => ['title' => 'Test page'],
                ]);

                $response->assertStatus(201);

                $this->assertDatabaseHas('page_translations', [
                    'name' => 'test-admin-page',
                    'lang' => 'en',
                ]);

                $file = $this->pageFile('en', 'test-admin-page');
                $this->assertTrue(File::exists($file));
                $this->assertSame(
                    ['title' => 'Test page'],
                    json_decode(File::get($file), true)
                );

                // The public endpoint serves it immediately — no re-seed needed.
                $this->getJson('/api/v1/locales/en/page/test-admin-page')
                    ->assertOk()
                    ->assertJsonPath('data.title', 'Test page');
            } finally {
                $this->cleanupPage('en', 'test-admin-page');
            }
        });
    }

    public function test_create_rejects_path_traversal_name(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $this->postJson('/api/v1/admin/page-translations', [
                'name' => '../../evil',
                'lang' => 'en',
                'text' => ['title' => 'Evil'],
            ])->assertStatus(422);

            $this->postJson('/api/v1/admin/page-translations', [
                'name' => 'UPPERCASE',
                'lang' => 'en',
                'text' => ['title' => 'Evil'],
            ])->assertStatus(422);

            $this->assertDatabaseMissing('page_translations', ['lang' => 'en', 'name' => '../../evil']);
            $this->assertFalse(File::exists(lang_path('custom/evil.json')));
            $this->assertFalse(File::exists(lang_path('custom/page/en/UPPERCASE.json')));
        });
    }

    public function test_update_rewrites_file_and_rename_cleans_old_file(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            try {
                $this->postJson('/api/v1/admin/page-translations', [
                    'name' => 'test-rename-me',
                    'lang' => 'en',
                    'text' => ['title' => 'Before'],
                ])->assertStatus(201);

                $id = PageTranslation::query()
                    ->where('name', 'test-rename-me')
                    ->where('lang', 'en')
                    ->value('id');

                $this->putJson("/api/v1/admin/page-translations/{$id}", [
                    'name' => 'test-renamed',
                    'text' => ['title' => 'After'],
                ])->assertOk();

                $this->assertTrue(File::exists($this->pageFile('en', 'test-renamed')));
                $this->assertFalse(File::exists($this->pageFile('en', 'test-rename-me')));
                $this->assertSame(
                    ['title' => 'After'],
                    json_decode(File::get($this->pageFile('en', 'test-renamed')), true)
                );
            } finally {
                $this->cleanupPage('en', 'test-rename-me', 'test-renamed');
            }
        });
    }

    public function test_destroy_removes_db_row_and_file(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            try {
                $this->postJson('/api/v1/admin/page-translations', [
                    'name' => 'test-delete-me',
                    'lang' => 'en',
                    'text' => ['title' => 'Gone'],
                ])->assertStatus(201);

                $id = PageTranslation::query()
                    ->where('name', 'test-delete-me')
                    ->where('lang', 'en')
                    ->value('id');

                $this->assertTrue(File::exists($this->pageFile('en', 'test-delete-me')));

                $this->deleteJson("/api/v1/admin/page-translations/{$id}")
                    ->assertNoContent();

                $this->assertDatabaseMissing('page_translations', ['id' => $id]);
                $this->assertFalse(File::exists($this->pageFile('en', 'test-delete-me')));
            } finally {
                $this->cleanupPage('en', 'test-delete-me');
            }
        });
    }

    public function test_non_admin_cannot_manage_page_translations(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $member = $this->makeUser();
            $member->assignRole('Member');
            Sanctum::actingAs($member);

            $this->postJson('/api/v1/admin/page-translations', [
                'name' => 'test-forbidden',
                'lang' => 'en',
                'text' => ['title' => 'Nope'],
            ])->assertForbidden();

            $this->getJson('/api/v1/admin/page-translations')->assertForbidden();
        });
    }
}
