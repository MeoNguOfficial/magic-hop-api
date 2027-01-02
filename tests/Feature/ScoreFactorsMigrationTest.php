<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScoreFactorsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_score_factors_match_the_reference_table(): void
    {
        $expected = [
            ['game_mode', 'hopper', 'Beat Hopper', '1.00', true],
            ['game_mode', 'shooter', 'Beat Shooter', '1.00', true],
            ['game_mode', 'piano', 'Beat Piano (4K)', '1.00', true],
            ['difficulty', 'easy', 'Dễ', '0.75', true],
            ['difficulty', 'normal', 'Thường', '1.00', true],
            ['difficulty', 'hard', 'Khó', '1.50', true],
            ['difficulty', 'asian', 'Asian', '2.00', true],
            ['relax', 'relax_mode', 'Relax Mode', '0.00', false],
            ['modifier', 'bot_assist', 'Bot Assist (botAssistEnabled)', '0.00', false],
            ['modifier', 'invert_controls', 'Đảo điều khiển (invertControlsEnabled)', '1.25', true],
            ['modifier', 'last_chance', 'Last Chance (lastChanceEnabled)', '0.80', true],
            ['modifier', 'no_fail', 'No Fail', '0.50', true],
        ];

        $actual = DB::table('score_factors')->orderBy('id')->get()->map(fn ($row) => [
            $row->category,
            $row->key,
            $row->display_name,
            number_format((float) $row->multiplier, 2, '.', ''),
            (bool) $row->save_to_leaderboard,
        ])->all();

        $this->assertSame($expected, $actual);
    }

    public function test_only_admins_can_access_score_factor_management(): void
    {
        $factorId = DB::table('score_factors')->where('key', 'easy')->value('id');
        $user = User::create([
            'username' => 'player',
            'email' => 'player@example.com',
            'password' => 'password123',
        ]);

        $this->getJson('/api/admin/score-factors')->assertUnauthorized();
        $this->actingAs($user)->getJson('/api/admin/score-factors')->assertForbidden();
        $this->actingAs($user)->putJson("/api/admin/score-factors/{$factorId}", [
            'multiplier' => 1.25,
        ])->assertForbidden();
        $this->actingAs($user)->getJson("/api/admin/score-factors/{$factorId}/history")->assertForbidden();
        $this->assertDatabaseCount('score_factor_changes', 0);
    }

    public function test_admin_can_update_and_view_history_without_recording_noops(): void
    {
        $admin = User::create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'is_admin' => true,
        ]);
        $factorId = DB::table('score_factors')->where('key', 'easy')->value('id');

        $this->actingAs($admin)->getJson('/api/admin/score-factors')
            ->assertOk()->assertJsonCount(12, 'data');

        $this->actingAs($admin)->putJson("/api/admin/score-factors/{$factorId}", [
            'multiplier' => '1.25',
        ])->assertOk()
            ->assertJsonPath('data.multiplier', '1.25')
            ->assertJsonPath('data.save_to_leaderboard', true);

        $this->assertDatabaseHas('score_factor_changes', [
            'score_factor_id' => $factorId,
            'admin_id' => $admin->id,
            'old_multiplier' => 0.75,
            'new_multiplier' => 1.25,
        ]);

        $this->actingAs($admin)->putJson("/api/admin/score-factors/{$factorId}", [
            'multiplier' => 1.25,
        ])->assertOk();
        $this->assertDatabaseCount('score_factor_changes', 1);

        $this->actingAs($admin)->getJson("/api/admin/score-factors/{$factorId}/history")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.admin_id', $admin->id)
            ->assertJsonPath('data.0.old_multiplier', '0.75')
            ->assertJsonPath('data.0.new_multiplier', '1.25')
            ->assertJsonStructure(['data' => [['changed_at']]]);
    }

    public function test_update_rejects_invalid_values_and_other_fields(): void
    {
        $admin = User::create([
            'username' => 'admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'is_admin' => true,
        ]);
        $factorId = DB::table('score_factors')->where('key', 'easy')->value('id');

        foreach ([-1, 100, '1.001', 'invalid'] as $value) {
            $this->actingAs($admin)->putJson("/api/admin/score-factors/{$factorId}", [
                'multiplier' => $value,
            ])->assertUnprocessable()->assertJsonValidationErrors(['multiplier']);
        }

        $this->actingAs($admin)->putJson("/api/admin/score-factors/{$factorId}", [
            'multiplier' => 1,
            'save_to_leaderboard' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors(['save_to_leaderboard']);

        $this->actingAs($admin)->putJson('/api/admin/score-factors/999999', [
            'multiplier' => 1,
        ])->assertNotFound();

        $this->assertDatabaseHas('score_factors', ['id' => $factorId, 'multiplier' => 0.75]);
        $this->assertDatabaseCount('score_factor_changes', 0);
    }
}
