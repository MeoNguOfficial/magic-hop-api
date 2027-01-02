<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_seeder_does_not_create_or_modify_users(): void
    {
        $user = User::create([
            'username' => 'existing_user',
            'email' => 'existing@example.test',
            'password' => 'original-test-password',
        ]);
        $user->setting()->create(['max_fps' => 60]);

        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('user_settings', 1);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'existing@example.test']);
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'max_fps' => 60]);
    }
}
