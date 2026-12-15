<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClearCacheTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_guest_cannot_clear_cache(): void
    {
        $this->postJson('/api/v1/clear-cache', ['types' => ['cache']])
            ->assertUnauthorized();
    }

    public function test_member_cannot_clear_cache(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $member = $this->makeUser();
            $member->assignRole('Member');

            Sanctum::actingAs($member);

            $this->postJson('/api/v1/clear-cache', ['types' => ['cache']])
                ->assertForbidden();
        });
    }

    public function test_admin_can_clear_cache_and_it_is_logged(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $admin = $this->makeUser();
            $admin->assignRole('Admin');

            Sanctum::actingAs($admin);

            $this->postJson('/api/v1/clear-cache', ['types' => ['cache', 'view']])
                ->assertOk()
                ->assertJsonPath('data', ['cache', 'view']);

            $this->assertFileExists(
                storage_path('logs/maintenance-'.now()->format('Y-m-d').'.log')
            );
        });
    }

    public function test_types_must_be_a_non_empty_valid_list(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $admin = $this->makeUser();
            $admin->assignRole('Admin');

            Sanctum::actingAs($admin);

            $this->postJson('/api/v1/clear-cache', ['types' => []])
                ->assertUnprocessable();

            $this->postJson('/api/v1/clear-cache', ['types' => ['nope']])
                ->assertUnprocessable();

            $this->postJson('/api/v1/clear-cache', [])
                ->assertUnprocessable();
        });
    }
}
