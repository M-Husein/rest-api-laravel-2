<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserRoleTest extends TestCase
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

    private function seedStandard(): void
    {
        (new RbacSeeder)->seed(RbacPreset::STANDARD);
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

    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'New User',
            'email' => 'newuser@example.com',
            'username' => 'newuser',
            'password' => 'secret-123',
            'role' => User::ROLE_MEMBER,
        ], $overrides);
    }

    private function updatePayload(User $target, array $overrides = []): array
    {
        return array_merge([
            'name' => $target->name,
            'email' => $target->email,
            'username' => $target->username,
            'role' => $target->getRoleAttribute() ?? User::ROLE_MEMBER,
        ], $overrides);
    }

    public function test_store_assigns_member_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeAdmin());

            $response = $this->postJson('/api/v1/users', $this->storePayload());

            $response->assertCreated()
                ->assertJsonPath('data.role', User::ROLE_MEMBER);

            $this->assertTrue(
                User::where('email', 'newuser@example.com')->firstOrFail()->hasRole(User::ROLE_MEMBER)
            );
        });
    }

    public function test_store_admin_role_by_superadmin(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeSuperAdmin());

            $response = $this->postJson('/api/v1/users', $this->storePayload([
                'email' => 'newadmin@example.com',
                'username' => 'newadmin',
                'role' => User::ROLE_ADMIN,
            ]));

            $response->assertCreated()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
        });
    }

    public function test_store_admin_role_by_non_superadmin_is_forbidden(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeAdmin());

            $response = $this->postJson('/api/v1/users', $this->storePayload([
                'role' => User::ROLE_ADMIN,
            ]));

            $response->assertForbidden();
            $this->assertDatabaseMissing('users', ['email' => 'newuser@example.com']);
        });
    }

    public function test_store_requires_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeAdmin());

            $payload = $this->storePayload();
            unset($payload['role']);

            $this->postJson('/api/v1/users', $payload)
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        });
    }

    public function test_store_rejects_unknown_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeAdmin());

            $this->postJson('/api/v1/users', $this->storePayload(['role' => 'Owner']))
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        });
    }

    public function test_update_role_by_superadmin(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeMember();

            $response = $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_ADMIN])
            );

            $response->assertOk()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
            $this->assertTrue($target->fresh()->hasRole(User::ROLE_ADMIN));
        });
    }

    public function test_update_admin_role_by_non_superadmin_is_forbidden(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeAdmin());
            $target = $this->makeAdmin(['username' => 'otheradmin']);

            $response = $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_MEMBER])
            );

            $response->assertForbidden();
            $this->assertTrue($target->fresh()->hasRole(User::ROLE_ADMIN));
        });
    }

    public function test_superadmin_cannot_change_own_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            $superadmin = $this->makeSuperAdmin();
            Sanctum::actingAs($superadmin);

            $response = $this->putJson(
                '/api/v1/users/'.$superadmin->id,
                $this->updatePayload($superadmin, ['role' => User::ROLE_MEMBER])
            );

            $response->assertForbidden();
            $this->assertTrue($superadmin->fresh()->hasRole(User::ROLE_ADMIN));
        });
    }

    public function test_update_self_without_role_change_is_allowed(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            $admin = $this->makeAdmin();
            Sanctum::actingAs($admin);

            // Same role (no change) is still allowed.
            $this->putJson(
                '/api/v1/users/'.$admin->id,
                $this->updatePayload($admin, ['name' => 'Renamed Admin'])
            )->assertOk();
        });
    }

    public function test_superadmin_can_demote_second_admin(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeAdmin(['username' => 'secondadmin']);

            $response = $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_MEMBER])
            );

            $response->assertOk()
                ->assertJsonPath('data.role', User::ROLE_MEMBER);
            $this->assertTrue($target->fresh()->hasRole(User::ROLE_MEMBER));
        });
    }

    public function test_update_requires_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeMember();

            $payload = $this->updatePayload($target);
            unset($payload['role']);

            $this->putJson('/api/v1/users/'.$target->id, $payload)
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_ERROR');
        });
    }

    public function test_show_includes_updated_role(): void
    {
        $this->withRbacPreset(RbacPreset::STANDARD, function () {
            $this->seedStandard();
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeMember();

            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_ADMIN])
            )->assertOk();

            $this->getJson('/api/v1/users/'.$target->id)
                ->assertOk()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
        });
    }

    public function test_simple_preset_admin_creates_member(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);
            Sanctum::actingAs($this->makeAdmin());

            $this->postJson('/api/v1/users', $this->storePayload())
                ->assertCreated()
                ->assertJsonPath('data.role', User::ROLE_MEMBER);
        });
    }

    public function test_simple_preset_member_is_forbidden(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);
            Sanctum::actingAs($this->makeMember());

            $this->postJson('/api/v1/users', $this->storePayload())
                ->assertForbidden();
        });
    }

    public function test_simple_preset_non_superadmin_cannot_grant_admin(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);
            Sanctum::actingAs($this->makeAdmin());

            $this->postJson('/api/v1/users', $this->storePayload([
                'role' => User::ROLE_ADMIN,
            ]))->assertForbidden();
        });
    }

    public function test_simple_preset_superadmin_promotes_member(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);
            Sanctum::actingAs($this->makeSuperAdmin());
            $target = $this->makeMember();

            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_ADMIN])
            )->assertOk()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
        });
    }

    public function test_advanced_preset_admin_creates_member(): void
    {
        $this->withRbacPreset(RbacPreset::ADVANCED, function () {
            (new RbacSeeder)->seed(RbacPreset::ADVANCED);
            Sanctum::actingAs($this->makeAdmin());

            $this->postJson('/api/v1/users', $this->storePayload())
                ->assertCreated()
                ->assertJsonPath('data.role', User::ROLE_MEMBER);
        });
    }

    public function test_advanced_preset_member_is_forbidden(): void
    {
        $this->withRbacPreset(RbacPreset::ADVANCED, function () {
            (new RbacSeeder)->seed(RbacPreset::ADVANCED);
            Sanctum::actingAs($this->makeMember());

            $this->postJson('/api/v1/users', $this->storePayload())
                ->assertForbidden();
        });
    }

    public function test_advanced_preset_non_superadmin_cannot_grant_admin(): void
    {
        $this->withRbacPreset(RbacPreset::ADVANCED, function () {
            (new RbacSeeder)->seed(RbacPreset::ADVANCED);
            Sanctum::actingAs($this->makeAdmin());
            $target = $this->makeMember();

            $this->putJson(
                '/api/v1/users/'.$target->id,
                $this->updatePayload($target, ['role' => User::ROLE_ADMIN])
            )->assertForbidden();
            $this->assertTrue($target->fresh()->hasRole(User::ROLE_MEMBER));
        });
    }

    public function test_none_preset_allows_free_admin_assignment(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $plain = $this->makeUser();
            Sanctum::actingAs($plain);

            $this->postJson('/api/v1/users', $this->storePayload([
                'email' => 'freeadmin@example.com',
                'username' => 'freeadmin',
                'role' => User::ROLE_ADMIN,
            ]))->assertCreated()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
        });
    }

    public function test_none_preset_allows_self_role_change(): void
    {
        $this->withRbacPreset(RbacPreset::NONE, function () {
            $plain = $this->makeUser();
            Sanctum::actingAs($plain);

            $this->putJson(
                '/api/v1/users/'.$plain->id,
                $this->updatePayload($plain, ['role' => User::ROLE_ADMIN])
            )->assertOk()
                ->assertJsonPath('data.role', User::ROLE_ADMIN);
        });
    }
}
