<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IdentityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IdentityRotationTest extends TestCase
{
    use RefreshDatabase;

    private string $oldKey;
    private string $newKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->oldKey = base64_encode(random_bytes(32));
        $this->newKey = base64_encode(random_bytes(32));
        config([
            'identity.current_version' => 1,
            'identity.current_key' => $this->oldKey,
            'identity.previous_version' => null,
            'identity.previous_key' => null,
        ]);
    }

    private function player(string $name): User
    {
        return User::create([
            'username' => $name,
            'email' => "{$name}@example.test",
            'password' => 'example-test-password',
        ]);
    }

    private function submit(User $user, string $number, string $type = 'cccd')
    {
        return $this->actingAs($user)->putJson('/api/me/identity', [
            'identity_type' => $type,
            'identity_number' => $number,
            'current_password' => 'example-test-password',
        ]);
    }

    private function useNewPepper(): void
    {
        config([
            'identity.current_version' => 2,
            'identity.current_key' => $this->newKey,
            'identity.previous_version' => 1,
            'identity.previous_key' => $this->oldKey,
        ]);
    }

    public function test_identity_requires_authentication_and_current_password(): void
    {
        $this->putJson('/api/me/identity', [
            'identity_type' => 'cccd',
            'identity_number' => '123456789012',
            'current_password' => 'wrong',
        ])->assertUnauthorized();

        $user = $this->player('auth-user');
        $this->actingAs($user)->putJson('/api/me/identity', [
            'identity_type' => 'cccd',
            'identity_number' => '123456789012',
            'current_password' => 'wrong',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'identity_hash' => null]);
    }

    public function test_identity_accepts_a_sanctum_bearer_token(): void
    {
        $user = $this->player('token-user');
        $token = $user->createToken('identity-test')->plainTextToken;

        $this->withToken($token)->putJson('/api/me/identity', [
            'identity_type' => 'cccd',
            'identity_number' => '123456789012',
            'current_password' => 'example-test-password',
        ])->assertOk();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'identity_pepper_version' => 1]);
    }

    public function test_pepper_rotation_is_registered_with_the_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('identity:rotate-pepper')
            ->assertSuccessful();
    }

    public function test_identity_is_encrypted_hidden_and_unique_across_types(): void
    {
        $first = $this->player('first-user');
        $second = $this->player('second-user');

        $this->submit($first, ' ab-1 23 ', 'passport')->assertOk()
            ->assertJsonMissingPath('identity_number')
            ->assertJsonMissingPath('identity_hash');

        $raw = DB::table('users')->where('id', $first->id)->first();
        $this->assertNotSame('AB123', $raw->identity_number);
        $this->assertSame('AB123', $first->fresh()->identity_number);
        $this->assertSame(64, strlen($raw->identity_hash));
        $this->assertArrayNotHasKey('identity_hash', $first->fresh()->toArray());
        $this->assertArrayNotHasKey('identity_pepper_version', $first->fresh()->toArray());

        $this->submit($second, 'ab123', 'cccd')->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_number']);
        $this->assertDatabaseHas('users', ['id' => $second->id, 'identity_hash' => null]);
        $this->submit($second, ' - - ')->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_number']);
    }

    public function test_rotation_updates_gradually_without_losing_uniqueness(): void
    {
        $first = $this->player('first-rotation');
        $second = $this->player('second-rotation');
        $third = $this->player('third-rotation');
        $this->submit($first, '111111111111')->assertOk();
        $this->submit($second, '222222222222')->assertOk();
        $oldEncrypted = DB::table('users')->where('id', $first->id)->value('identity_number');
        $second->forceFill(['is_of_age' => true, 'age_verified_at' => now()])->save();
        $this->useNewPepper();

        $this->submit($second, '222222222222')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $second->id, 'identity_pepper_version' => 2, 'is_of_age' => true]);
        $this->assertDatabaseHas('users', ['id' => $first->id, 'identity_pepper_version' => 1]);
        $this->submit($third, '111111111111', 'passport')->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_number']);

        $this->artisan('identity:rotate-pepper')->assertSuccessful();
        $this->assertDatabaseHas('users', ['id' => $first->id, 'identity_pepper_version' => 2]);
        $this->assertSame($oldEncrypted, DB::table('users')->where('id', $first->id)->value('identity_number'));

        config(['identity.previous_version' => null, 'identity.previous_key' => null]);
        $this->submit($third, '111111111111')->assertUnprocessable()
            ->assertJsonValidationErrors(['identity_number']);
        $this->artisan('identity:rotate-pepper')->assertSuccessful();
    }

    public function test_wrong_or_missing_pepper_fails_closed(): void
    {
        $first = $this->player('first-key');
        $second = $this->player('second-key');
        $this->submit($first, '111111111111')->assertOk();

        $this->useNewPepper();
        config(['identity.previous_key' => base64_encode(random_bytes(32))]);
        $this->submit($second, '111111111111')->assertStatus(503);
        $this->assertDatabaseHas('identity_pepper_state', ['id' => 1, 'active_version' => 1]);
        $this->assertDatabaseHas('users', ['id' => $second->id, 'identity_hash' => null]);

        config(['identity.previous_key' => $this->oldKey]);
        $this->submit($second, '222222222222')->assertOk();
        config(['identity.current_version' => 1, 'identity.current_key' => $this->oldKey,
            'identity.previous_version' => null, 'identity.previous_key' => null]);
        $this->submit($first, '111111111111')->assertStatus(503);
    }

    public function test_changing_identity_clears_age_verification(): void
    {
        $user = $this->player('age-user');
        $this->submit($user, '111111111111')->assertOk();
        $user->forceFill(['is_of_age' => true, 'age_verified_at' => now()])->save();

        $this->submit($user, '222222222222')->assertOk();
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'is_of_age' => false,
            'age_verified_at' => null,
        ]);
    }

    public function test_previous_key_remains_verified_during_rotation(): void
    {
        $first = $this->player('previous-first');
        $second = $this->player('previous-second');
        $third = $this->player('previous-third');
        $this->submit($first, '111111111111')->assertOk();
        $this->submit($second, '222222222222')->assertOk();
        $this->useNewPepper();
        $this->submit($second, '222222222222')->assertOk();

        config(['identity.previous_key' => base64_encode(random_bytes(32))]);
        $this->submit($third, '111111111111')->assertStatus(503);
        $this->assertDatabaseHas('users', ['id' => $third->id, 'identity_hash' => null]);

        config(['identity.previous_key' => null, 'identity.previous_version' => null]);
        $this->submit($third, '111111111111')->assertStatus(503);
    }

    public function test_next_rotation_is_blocked_until_all_previous_records_are_updated(): void
    {
        $first = $this->player('batch-first');
        $second = $this->player('batch-second');
        $third = $this->player('batch-third');
        $this->submit($first, '111111111111')->assertOk();
        $this->submit($second, '222222222222')->assertOk();
        $this->useNewPepper();

        $this->assertSame(1, app(IdentityService::class)->rotateBatch(1));
        $this->assertSame(1, DB::table('users')->whereNotNull('identity_hash')->where('identity_pepper_version', 1)->count());

        $thirdKey = base64_encode(random_bytes(32));
        config([
            'identity.current_version' => 3,
            'identity.current_key' => $thirdKey,
            'identity.previous_version' => 2,
            'identity.previous_key' => $this->newKey,
        ]);
        $this->submit($third, '333333333333')->assertStatus(503);
        $this->assertDatabaseHas('identity_pepper_state', ['id' => 1, 'active_version' => 2]);

        $this->useNewPepper();
        $this->artisan('identity:rotate-pepper')->assertSuccessful();
        config([
            'identity.current_version' => 3,
            'identity.current_key' => $thirdKey,
            'identity.previous_version' => 2,
            'identity.previous_key' => $this->newKey,
        ]);
        $this->submit($third, '333333333333')->assertOk();
    }

    public function test_incomplete_identity_records_stop_updates_without_data_loss(): void
    {
        $first = $this->player('incomplete-first');
        $second = $this->player('incomplete-second');
        $this->submit($first, '111111111111')->assertOk();
        DB::table('users')->where('id', $first->id)->update(['identity_number' => null]);

        $this->useNewPepper();
        $this->submit($second, '222222222222')->assertStatus(503);
        $this->assertDatabaseHas('identity_pepper_state', ['id' => 1, 'active_version' => 1]);
        $this->assertDatabaseHas('users', ['id' => $first->id, 'identity_pepper_version' => 1]);
        $this->assertDatabaseHas('users', ['id' => $second->id, 'identity_hash' => null]);
    }

    public function test_missing_or_changed_current_key_does_not_affect_other_apis(): void
    {
        $user = $this->player('missing-key');
        config(['identity.current_key' => null]);
        $this->submit($user, '111111111111')->assertStatus(503);
        $this->actingAs($user)->getJson('/api/me')->assertOk();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'identity_hash' => null]);

        config(['identity.current_key' => $this->oldKey]);
        $this->submit($user, '111111111111')->assertOk();
        config(['identity.current_key' => $this->newKey]);
        $this->submit($user, '111111111111')->assertStatus(503);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'identity_pepper_version' => 1]);
    }
}
