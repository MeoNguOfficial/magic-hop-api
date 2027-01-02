<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;
use Illuminate\Support\Str;

class UserSettingControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createUser($isAdmin = false)
    {
        $user = new User();
        $user->forceFill([
            'id' => (string) Str::ulid(),
            'username' => 'testuser_' . Str::random(5),
            'email' => Str::random(5) . '@test.com',
            'password' => 'password123',
            'is_admin' => $isAdmin,
            'is_actived' => true,
        ]);
        $user->save();
        $user->setting()->create();
        return $user;
    }

    public function test_user_can_update_own_settings()
    {
        $user = $this->createUser();

        $response = $this->actingAs($user)->putJson("/api/user-settings/{$user->id}", [
            'game_volume' => 0.5,
            'is_game_muted' => true
        ]);

        $response->assertStatus(200);
        $this->assertDatabaseHas('user_settings', [
            'user_id' => $user->id,
            'game_volume' => 0.5,
            'is_game_muted' => 1
        ]);
    }

    public function test_missing_settings_can_be_updated_and_returned()
    {
        $user = $this->createUser();
        $groups = [
            'audio' => [
                'is_master_muted' => true,
                'is_break_block_muted' => true,
                'master_volume' => 0.4,
                'break_block_volume' => 0.3,
            ],
            'graphics' => [
                'performance_mode_enabled' => true,
                'smooth_fix_enabled' => true,
                'prefer_discrete_gpu' => false,
                'antialiasing_mode' => 'fxaa',
                'tile_bounce_enabled' => false,
                'dynamic_bounce_speed_enabled' => true,
                'block_shatter_enabled' => false,
                'ball_glow_enabled' => false,
                'advanced_boundaries_enabled' => false,
                'show_hitbox_enabled' => true,
                'fps_display_mode' => 'compact',
                'fps_sync_mode' => 'custom',
                'max_fps' => 120,
                'detected_refresh_rate' => 144,
            ],
            'gameplay' => [
                'pointer_lock_control_enabled' => true,
                'easy_mode_enabled' => true,
                'hard_mode_enabled' => true,
                'asian_mode_enabled' => true,
                'last_chance_enabled' => false,
                'fake_blocks_enabled' => false,
                'haptic_feedback_enabled' => false,
            ],
            'misc' => [
                'auto_fullscreen_enabled' => true,
                'sw_auto_update_enabled' => false,
                'settings_font_size' => 'large',
                'scrollbar_mode' => 'hidden',
                'selected_background' => 'forest',
                'selected_ball_color' => 'blue',
                'selected_ball_pattern' => 'solid',
                'selected_environment' => 'void',
                'selected_pulse_style' => 'wave',
                'selected_boundary_particle_style' => 'classic',
            ],
        ];

        $payload = array_merge(...array_values($groups));
        $response = $this->actingAs($user)->putJson("/api/user-settings/{$user->id}", $payload);

        $response->assertOk()->assertJson(['data' => $groups]);
        $this->assertDatabaseHas('user_settings', array_merge(['user_id' => $user->id], $payload));
    }

    public function test_new_setting_validation_rejects_invalid_values()
    {
        $user = $this->createUser();

        $this->actingAs($user)->putJson("/api/user-settings/{$user->id}", [
            'performance_mode_enabled' => 'invalid',
            'max_fps' => 'invalid',
            'antialiasing_mode' => str_repeat('a', 51),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'performance_mode_enabled', 'max_fps', 'antialiasing_mode',
        ]);
    }

    public function test_user_cannot_update_others_settings_idor()
    {
        $hacker = $this->createUser();
        $victim = $this->createUser();

        $response = $this->actingAs($hacker)->putJson("/api/user-settings/{$victim->id}", [
            'game_volume' => 0.9
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_update_any_settings()
    {
        $admin = $this->createUser(true);
        $victim = $this->createUser();

        $response = $this->actingAs($admin)->putJson("/api/user-settings/{$victim->id}", [
            'game_volume' => 0.7
        ]);

        $response->assertStatus(200);
    }

    public function test_db_connection_error_returns_custom_json()
    {
        // Gây ra lỗi DB bằng cách thiết lập host sai và cổng sai để throw PDOException/QueryException
        config(['database.default' => 'mysql']);
        config(['database.connections.mysql.host' => '127.0.0.99']);
        config(['database.connections.mysql.port' => '9999']);
        \Illuminate\Support\Facades\DB::purge('mysql');
        \Illuminate\Support\Facades\DB::purge('sqlite');

        try {
            // Gọi 1 API công khai có tương tác với DB (giả sử có Route get /api/beatmaps)
            $response = $this->getJson('/api/beatmaps'); 

            // Kiểm tra xem mã lỗi có đúng 500 và trả về cấu trúc JSON custom hay không
            $response->assertStatus(500);
            $response->assertJson([
                'error_code' => 'DATABASE_CONNECTION_ERROR'
            ]);
        } finally {
            config(['database.default' => 'sqlite']);
            \Illuminate\Support\Facades\DB::purge('mysql');
            \Illuminate\Support\Facades\DB::purge('sqlite');
        }
    }
}
