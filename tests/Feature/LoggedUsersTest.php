<?php

namespace Tests\Feature;

use App\Models\LoginHistory;
use App\Models\User;
use App\Support\Rbac\RbacPreset;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoggedUsersTest extends TestCase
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

    private function seedPresence(User $user): void
    {
        LoginHistory::create(['user_id' => $user->id, 'ip_address' => '10.0.0.1']);
        $user->createToken('test-device', ['*'], now()->addDay());

        DB::table('sessions')->insert([
            'id' => 'sess-'.$user->id,
            'user_id' => $user->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'test',
            'last_activity' => now()->timestamp,
        ]);
    }

    public function test_admin_can_list_logged_users_with_aggregates(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $admin = $this->makeUser();
            $admin->assignRole('Admin');
            $target = $this->makeUser();
            $this->seedPresence($target);

            Sanctum::actingAs($admin);

            $this->getJson('/api/v1/logged-users')
                ->assertOk()
                ->assertJsonPath('data.0.id', $target->id)
                ->assertJsonPath('data.0.last_ip', '10.0.0.1')
                ->assertJsonPath('data.0.login_count', 1)
                ->assertJsonPath('data.0.active_tokens_count', 1)
                ->assertJsonPath('data.0.active_sessions_count', 1)
                ->assertJsonPath('data.0.is_online', true);
        });
    }

    public function test_member_cannot_list_logged_users(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $member = $this->makeUser();
            $member->assignRole('Member');

            Sanctum::actingAs($member);

            $this->getJson('/api/v1/logged-users')->assertForbidden();
        });
    }

    public function test_admin_can_view_detail_and_revoke_keeps_history(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $admin = $this->makeUser();
            $admin->assignRole('Admin');
            $target = $this->makeUser();
            $this->seedPresence($target);

            Sanctum::actingAs($admin);

            $this->getJson('/api/v1/logged-users/'.$target->id)
                ->assertOk()
                ->assertJsonCount(1, 'data.tokens')
                ->assertJsonCount(1, 'data.sessions')
                ->assertJsonCount(1, 'data.history');

            $tokenId = $target->tokens()->first()->id;

            // Revoke single token.
            $this->deleteJson("/api/v1/logged-users/{$target->id}/tokens/{$tokenId}")
                ->assertNoContent();
            $this->assertSame(0, $target->tokens()->count());

            // Kick single session.
            $this->deleteJson("/api/v1/logged-users/{$target->id}/sessions/sess-{$target->id}")
                ->assertNoContent();
            $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());

            // History untouched.
            $this->assertSame(1, LoginHistory::where('user_id', $target->id)->count());

            // Revoke-all on fresh presence.
            $this->seedPresence($target);
            $this->postJson('/api/v1/logged-users/revoke', ['user_id' => $target->id])
                ->assertOk()
                ->assertJsonPath('data.revoked_tokens', 1)
                ->assertJsonPath('data.revoked_sessions', 1);
            $this->assertSame(0, $target->tokens()->count());
            $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
            $this->assertSame(2, LoginHistory::where('user_id', $target->id)->count());
        });
    }

    public function test_admin_cannot_revoke_self(): void
    {
        $this->withRbacPreset(RbacPreset::SIMPLE, function () {
            (new RbacSeeder)->seed(RbacPreset::SIMPLE);

            $admin = $this->makeUser();
            $admin->assignRole('Admin');

            Sanctum::actingAs($admin);

            $this->postJson('/api/v1/logged-users/revoke', ['user_id' => $admin->id])
                ->assertForbidden();
        });
    }
}
