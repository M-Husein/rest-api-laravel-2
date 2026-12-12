<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Contract tests for the API response format.
 * See docs/Changes_to_REST_API_Response.md.
 *
 * Success: { data, message? } | { data, meta, links? }
 * Error:   { error: { code, message, details? } } with a non-2xx status.
 */
class ApiResponseContractTest extends TestCase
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

    public function test_unauthenticated_request_returns_error_contract(): void
    {
        $response = $this->getJson('/api/v1/me');

        $response->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHENTICATED')
            ->assertJsonStructure(['error' => ['code', 'message']]);

        $this->assertArrayNotHasKey('data', $response->json());
        $this->assertArrayNotHasKey('success', $response->json());
    }

    public function test_validation_failure_returns_details_list(): void
    {
        $response = $this->postJson('/api/v1/register', []);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $details = $response->json('error.details');
        $this->assertIsArray($details);
        $fields = array_column($details, 'field');
        $this->assertContains('name', $fields);
        $this->assertContains('email', $fields);
        $this->assertContains('password', $fields);
        foreach ($details as $detail) {
            $this->assertArrayHasKey('field', $detail);
            $this->assertArrayHasKey('message', $detail);
        }
    }

    public function test_register_returns_201_without_message_or_success_keys(): void
    {
        // Preset none: the default simple preset would try to assign the
        // (unseeded) Member role during registration.
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $response = $this->postJson('/api/v1/register', [
                'name' => 'Contract Tester',
                'email' => 'contract@example.com',
                'password' => 'secret-password',
                'password_confirmation' => 'secret-password',
            ]);

            $response->assertStatus(201)
                ->assertJsonPath('data.email', 'contract@example.com');

            $this->assertArrayHasKey('data', $response->json());
            $this->assertArrayNotHasKey('message', $response->json());
            $this->assertArrayNotHasKey('success', $response->json());
        });
    }

    public function test_missing_model_returns_404_not_found_code(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            Sanctum::actingAs($this->makeUser());

            $this->getJson('/api/v1/users/999999')
                ->assertStatus(404)
                ->assertJsonPath('error.code', 'NOT_FOUND');
        });
    }

    public function test_forbidden_returns_forbidden_code(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $member = $this->makeUser();
            $member->assignRole('Member');
            Sanctum::actingAs($member);

            $this->getJson('/api/v1/users')
                ->assertStatus(403)
                ->assertJsonPath('error.code', 'FORBIDDEN');
        });
    }

    public function test_paginated_index_returns_camel_case_meta_and_links(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $this->makeUser();
            $this->makeUser();
            $this->makeUser();
            Sanctum::actingAs($this->makeUser());

            $response = $this->getJson('/api/v1/users?perPage=2');

            $response->assertOk()
                ->assertJsonPath('meta.page', 1)
                ->assertJsonPath('meta.perPage', 2)
                ->assertJsonPath('meta.total', 4)
                ->assertJsonPath('meta.totalPages', 2)
                ->assertJsonPath('links.prev', null);

            $this->assertStringContainsString('page=2', $response->json('links.next'));
            $this->assertArrayNotHasKey('success', $response->json());
            $this->assertArrayNotHasKey('message', $response->json());
        });
    }

    public function test_cursor_lazy_index_returns_cursor_meta(): void
    {
        Article::create([
            'title' => 'First',
            'slug' => 'first',
            'desc' => 'First article',
            'content' => 'Body',
            'is_active' => true,
            'published_at' => now(),
        ]);
        Article::create([
            'title' => 'Second',
            'slug' => 'second',
            'desc' => 'Second article',
            'content' => 'Body',
            'is_active' => true,
            'published_at' => now(),
        ]);

        $response = $this->getJson('/api/v1/articles?mode=lazy&perPage=1');

        $response->assertOk()
            ->assertJsonPath('meta.hasMore', true)
            ->assertJsonPath('meta.perPage', 1);

        $this->assertArrayHasKey('nextCursor', $response->json('meta'));
        $this->assertNotNull($response->json('meta.nextCursor'));
        $this->assertCount(1, $response->json('data'));
    }

    public function test_delete_returns_204_with_empty_body(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $admin = $this->makeUser();
            $target = $this->makeUser();
            Sanctum::actingAs($admin);

            $response = $this->deleteJson('/api/v1/users/'.$target->id);

            $response->assertStatus(204);
            $this->assertSame('', $response->getContent());
            $this->assertSoftDeleted($target);
        });
    }

    public function test_server_error_returns_internal_error_code_without_details_when_not_debug(): void
    {
        config(['app.debug' => false]);

        Route::get('/api/v1/__contract-boom', function () {
            throw new \RuntimeException('boom');
        });

        $response = $this->getJson('/api/v1/__contract-boom');

        $response->assertStatus(500)
            ->assertJsonPath('error.code', 'INTERNAL_SERVER_ERROR');

        $this->assertArrayNotHasKey('details', $response->json('error'));
    }

    public function test_json_success_includes_message_only_when_given(): void
    {
        $without = json_decode(jsonSuccess(['id' => 1])->getContent(), true);
        $this->assertSame(['data' => ['id' => 1]], $without);

        $with = json_decode(jsonSuccess(['id' => 1], 'Data berhasil diubah.')->getContent(), true);
        $this->assertSame('Data berhasil diubah.', $with['message']);
    }

    public function test_json_error_transforms_validation_errors_to_details_list(): void
    {
        $response = jsonError('Data yang dikirim tidak valid.', 422, [
            'age' => ['Umur harus berupa angka.'],
            'name' => ['Nama wajib diisi.', 'Nama terlalu pendek.'],
        ]);

        $body = json_decode($response->getContent(), true);

        $this->assertSame('VALIDATION_ERROR', $body['error']['code']);
        $this->assertSame([
            ['field' => 'age', 'message' => 'Umur harus berupa angka.'],
            ['field' => 'name', 'message' => 'Nama wajib diisi.'],
            ['field' => 'name', 'message' => 'Nama terlalu pendek.'],
        ], $body['error']['details']);
    }
}
