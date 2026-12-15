<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserVerificationTest extends TestCase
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

    private function makeAdmin(array $attributes = []): User
    {
        $user = $this->makeUser($attributes);
        $user->assignRole(User::ROLE_ADMIN);

        return $user;
    }

    private function makeSuperAdmin(): User
    {
        return $this->makeAdmin(['username' => 'SuperAdmin']);
    }

    private function makeMember(array $attributes = []): User
    {
        $user = $this->makeUser($attributes);
        $user->assignRole(User::ROLE_MEMBER);

        return $user;
    }

    private function updatePayload(User $target, array $overrides = []): array
    {
        return array_merge([
            'name' => $target->name,
            'email' => $target->email,
            'username' => $target->username,
            'role' => $target->getRoleAttribute() ?? User::ROLE_MEMBER,
            'email_verified_at' => $target->email_verified_at?->toISOString(),
        ], $overrides);
    }

    public function test_admin_can_verify_unverified_user(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            Sanctum::actingAs($this->makeAdmin());
            $target = $this->makeMember(['email_verified_at' => null]);
            $this->assertNull($target->email_verified_at);

            $response = $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['email_verified_at' => now()->toISOString()])
            );

            $response->assertOk()
                ->assertJsonPath('data.email_verified_at', fn($v) => $v !== null);
            $this->assertNotNull($target->fresh()->email_verified_at);
        });
    }

    public function test_non_admin_cannot_set_verification(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            $member = $this->makeMember();
            $member->givePermissionTo('users.update');
            Sanctum::actingAs($member);
            $target = $this->makeMember(['email_verified_at' => null]);

            $response = $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['email_verified_at' => now()->toISOString()])
            );

            $response->assertForbidden();
            $this->assertNull($target->fresh()->email_verified_at);
        });
    }

    public function test_verified_value_is_immutable_even_for_superadmin(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeMember(['email_verified_at' => now()->subDay()]);
            $original = $target->email_verified_at->toISOString();

            // Attempt to change to a different timestamp.
            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['email_verified_at' => now()->toISOString()])
            )->assertForbidden();

            // Attempt to clear it.
            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['email_verified_at' => null])
            )->assertForbidden();

            $this->assertSame($original, $target->fresh()->email_verified_at->toISOString());
        });
    }

    public function test_resubmitting_unchanged_value_is_allowed(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            Sanctum::actingAs($this->makeAdmin());
            $target = $this->makeMember(['email_verified_at' => now()->subDay()]);

            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target)
            )->assertOk();
        });
    }

    public function test_rejects_invalid_date(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            Sanctum::actingAs($this->makeAdmin());
            $target = $this->makeMember();

            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['email_verified_at' => 'not-a-date'])
            )->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        });
    }

    public function test_store_with_verification_by_admin(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            Sanctum::actingAs($this->makeAdmin());

            $this->postJson('/api/v1/users', [
                'name' => 'Verified User',
                'email' => 'verified@example.com',
                'username' => 'verifieduser',
                'password' => 'secret-123',
                'role' => User::ROLE_MEMBER,
                'email_verified_at' => now()->toISOString(),
            ])->assertCreated()
                ->assertJsonPath('data.email_verified_at', fn($v) => $v !== null);
        });
    }

    public function test_store_with_verification_by_non_admin_is_forbidden(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            (new RbacSeeder)->seed(RbacPreset::STANDARD);
            $member = $this->makeMember();
            $member->givePermissionTo('users.create');
            Sanctum::actingAs($member);

            $response = $this->postJson('/api/v1/users', [
                'name' => 'Verified User',
                'email' => 'verified@example.com',
                'username' => 'verifieduser',
                'password' => 'secret-123',
                'role' => User::ROLE_MEMBER,
                'email_verified_at' => now()->toISOString(),
            ]);

            $response->assertForbidden();
            $this->assertDatabaseMissing('users', ['email' => 'verified@example.com']);
        });
    }

    public function test_none_preset_allows_free_verification(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $plain = $this->makeUser(['email_verified_at' => null]);
            Sanctum::actingAs($plain);

            $this->putJson(
                '/api/v1/users/'.$plain->id,
                $this->updatePayload($plain, ['email_verified_at' => now()->toISOString()])
            )->assertOk()
                ->assertJsonPath('data.email_verified_at', fn($v) => $v !== null);
        });
    }

    public function test_immutable_holds_in_none_preset(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $plain = $this->makeUser(['email_verified_at' => now()->subDay()]);
            Sanctum::actingAs($plain);

            $this->putJson(
                '/api/v1/users/'.$plain->id,
                $this->updatePayload($plain, ['email_verified_at' => null])
            )->assertForbidden();
        });
    }
}
