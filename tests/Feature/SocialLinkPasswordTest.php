<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Password re-verification for linking / unlinking social providers.
 */
class SocialLinkPasswordTest extends TestCase
{
    use RefreshDatabase;

    private function makeUserWithPassword(string $password = 'secret-123'): User
    {
        return User::factory()->create([
            'username' => fake()->unique()->userName(),
            'password' => Hash::make($password),
        ]);
    }

    private function makeSocialOnlyUser(): User
    {
        $user = User::factory()->create([
            'username' => fake()->unique()->userName(),
            'password' => null,
        ]);
        // The hashed cast must not turn null into a hash.
        $this->assertTrue(empty($user->fresh()->password));

        return $user->fresh();
    }

    private function linkGoogle(User $user, string $providerId = 'google-uid-1'): void
    {
        $user->providers()->create([
            'provider' => 'google',
            'provider_id' => $providerId,
            'data' => ['name' => 'G User', 'email' => $user->email],
        ]);
    }

    public function test_link_requires_current_password(): void
    {
        Sanctum::actingAs($this->makeUserWithPassword());

        $this->postJson('/api/v1/auth/google/link', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    public function test_link_rejects_wrong_password(): void
    {
        Sanctum::actingAs($this->makeUserWithPassword());

        $this->postJson('/api/v1/auth/google/link', ['current_password' => 'wrong-pass'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_CURRENT_PASSWORD');
    }

    public function test_link_requires_password_to_be_set_first(): void
    {
        Sanctum::actingAs($this->makeSocialOnlyUser());

        $this->postJson('/api/v1/auth/google/link', ['current_password' => 'anything'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PASSWORD_NOT_SET');
    }

    public function test_link_reports_already_linked_provider(): void
    {
        $user = $this->makeUserWithPassword();
        $this->linkGoogle($user);
        Sanctum::actingAs($user);

        $this->postJson('/api/v1/auth/google/link', ['current_password' => 'secret-123'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PROVIDER_ALREADY_LINKED');
    }

    public function test_link_redirect_requires_current_password(): void
    {
        Sanctum::actingAs($this->makeUserWithPassword());

        $this->postJson('/api/v1/auth/google/link-redirect', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/auth/google/link-redirect', ['current_password' => 'wrong-pass'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_CURRENT_PASSWORD');
    }

    public function test_link_redirect_requires_password_to_be_set_first(): void
    {
        Sanctum::actingAs($this->makeSocialOnlyUser());

        $this->postJson('/api/v1/auth/google/link-redirect', ['current_password' => 'anything'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PASSWORD_NOT_SET');
    }

    public function test_unlink_requires_current_password(): void
    {
        $user = $this->makeUserWithPassword();
        $this->linkGoogle($user);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/auth/providers/google', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');

        $this->deleteJson('/api/v1/auth/providers/google', ['current_password' => 'wrong-pass'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_CURRENT_PASSWORD');

        $this->assertDatabaseHas('user_providers', [
            'user_id' => $user->id,
            'provider' => 'google',
        ]);
    }

    public function test_unlink_requires_password_to_be_set_first(): void
    {
        $user = $this->makeSocialOnlyUser();
        $this->linkGoogle($user);
        // Second provider so the last-login-method guard does not trigger first.
        $user->providers()->create([
            'provider' => 'github',
            'provider_id' => 'github-uid-1',
            'data' => ['name' => 'G User', 'email' => $user->email],
        ]);
        Sanctum::actingAs($user->fresh());

        $this->deleteJson('/api/v1/auth/providers/google', ['current_password' => 'anything'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PASSWORD_NOT_SET');
    }

    public function test_unlink_with_correct_password_removes_provider(): void
    {
        $user = $this->makeUserWithPassword();
        $this->linkGoogle($user);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/auth/providers/google', ['current_password' => 'secret-123'])
            ->assertStatus(204);

        $this->assertDatabaseMissing('user_providers', [
            'user_id' => $user->id,
            'provider' => 'google',
        ]);
    }

    public function test_unlink_unknown_provider_returns_404(): void
    {
        Sanctum::actingAs($this->makeUserWithPassword());

        $this->deleteJson('/api/v1/auth/providers/google', ['current_password' => 'secret-123'])
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'PROVIDER_NOT_LINKED');
    }
}
