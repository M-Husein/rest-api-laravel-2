<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression tests for the global computed-field pattern
 * (BaseApiResource + QueryBuilder::withRequired()).
 *
 * The bug: UserController::index() narrowed SELECT columns while the
 * `hasPassword` accessor needed the `password` column, so the users table
 * always rendered hasPassword=false. The fix computes hasPassword at DB
 * level (has_password subselect), so it stays correct under ANY `?select=`
 * narrowing — and this test locks that property in for users and as a
 * template for future resources with computed fields.
 */
class UserComputedFieldTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'username' => fake()->unique()->userName(),
        ], $attributes));
    }

    private function withRbacNone(callable $callback): void
    {
        $path = base_path('features.json');
        $original = file_get_contents($path);

        RbacPreset::write(RbacPreset::NONE);

        try {
            $callback();
        } finally {
            file_put_contents($path, $original);
            RbacPreset::forget();
        }
    }

    private function makePasswordlessUser(): User
    {
        $user = $this->makeUser();
        // Bypass the `hashed` cast: social-registered users have NULL password.
        DB::table('users')->where('id', $user->id)->update(['password' => null]);

        return $user->fresh();
    }

    /**
     * @return array{withPassword: User, passwordless: User}
     */
    private function seedPair(): array
    {
        $withPassword = $this->makeUser();
        $passwordless = $this->makePasswordlessUser();

        return compact('withPassword', 'passwordless');
    }

    private function assertListShape(array $body, User $withPassword, User $passwordless): void
    {
        $this->assertArrayNotHasKey('success', $body);

        $byId = collect($body['data'])->keyBy('id');
        $this->assertArrayHasKey($withPassword->id, $byId->all());
        $this->assertArrayHasKey($passwordless->id, $byId->all());

        foreach ([$withPassword, $passwordless] as $user) {
            $row = $byId[$user->id];
            // Computed field contract
            $this->assertArrayHasKey('hasPassword', $row);
            $this->assertArrayHasKey('role', $row);
            $this->assertArrayHasKey('pending_email', $row);
            // Sensitive source column must never leak, even though it
            // backs the computed field.
            $this->assertArrayNotHasKey('password', $row);
            $this->assertArrayNotHasKey('remember_token', $row);
            $this->assertArrayNotHasKey('has_password', $row);
        }

        $this->assertTrue($byId[$withPassword->id]['hasPassword']);
        $this->assertFalse($byId[$passwordless->id]['hasPassword']);
    }

    public function test_has_password_survives_narrow_select(): void
    {
        $this->withRbacNone(function () {
            ['withPassword' => $withPassword, 'passwordless' => $passwordless] = $this->seedPair();
            Sanctum::actingAs($this->makeUser());

            // Narrow ?select= that excludes every backing column.
            $response = $this->getJson('/api/v1/users?select=name,email&perPage=50');

            $response->assertOk();
            $this->assertListShape($response->json(), $withPassword, $passwordless);
        });
    }

    public function test_has_password_correct_without_select_param(): void
    {
        $this->withRbacNone(function () {
            ['withPassword' => $withPassword, 'passwordless' => $passwordless] = $this->seedPair();
            Sanctum::actingAs($this->makeUser());

            $response = $this->getJson('/api/v1/users?perPage=50');

            $response->assertOk();
            $this->assertListShape($response->json(), $withPassword, $passwordless);
        });
    }

    public function test_show_returns_correct_has_password_without_leaking_hash(): void
    {
        $this->withRbacNone(function () {
            ['withPassword' => $withPassword, 'passwordless' => $passwordless] = $this->seedPair();
            Sanctum::actingAs($this->makeUser());

            $withPw = $this->getJson('/api/v1/users/'.$withPassword->id)->assertOk()->json('data');
            $withoutPw = $this->getJson('/api/v1/users/'.$passwordless->id)->assertOk()->json('data');

            $this->assertTrue($withPw['hasPassword']);
            $this->assertFalse($withoutPw['hasPassword']);

            foreach ([$withPw, $withoutPw] as $row) {
                $this->assertArrayNotHasKey('password', $row);
                $this->assertArrayNotHasKey('remember_token', $row);
            }
        });
    }

    public function test_lazy_mode_keeps_computed_fields(): void
    {
        $this->withRbacNone(function () {
            ['withPassword' => $withPassword, 'passwordless' => $passwordless] = $this->seedPair();
            Sanctum::actingAs($this->makeUser());

            $response = $this->getJson('/api/v1/users?mode=lazy&select=name&perPage=50');

            $response->assertOk();
            $this->assertListShape($response->json(), $withPassword, $passwordless);
        });
    }
}
