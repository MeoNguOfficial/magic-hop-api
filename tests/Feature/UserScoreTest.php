<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Beatmap;
use App\Models\UserScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserScoreTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $token;
    protected $beatmap;

    protected function setUp(): void
    {
        parent::setUp();

        // Create a test user
        $this->user = User::create([
            'id' => (string) \Illuminate\Support\Str::ulid(),
            'username' => 'score_tester_' . uniqid(),
            'email' => 'tester_' . uniqid() . '@magichop.com',
            'password' => Hash::make('password123'),
            'is_actived' => true,
        ]);
        $this->user->setting()->create();

        // Generate token
        $this->token = $this->user->createToken('TestToken')->plainTextToken;

        // Create a test beatmap
        $this->beatmap = Beatmap::create([
            'name' => 'Test Beatmap',
            'artist' => 'Test Artist',
            'url' => 'https://example.com/song.mp3',
            'beats' => ['beat1', 'beat2'],
        ]);
    }

    public function test_can_store_initial_scores()
    {
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
            'is_normal_mode_passed' => true,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.score', 600);
        $response->assertJsonPath('data.is_normal_mode_passed', true);
        $response->assertJsonMissingPath('data.hard_mode_score');

        $this->assertDatabaseHas('user_scores_hopper', [
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 600,
            'is_normal_mode_passed' => true,
        ]);
    }

    public function test_new_score_defaults_normal_pass_to_false()
    {
        UserScore::create([
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
        ]);

        $this->assertDatabaseHas('user_scores_hopper', [
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'is_normal_mode_passed' => false,
        ]);
    }

    public function test_game_mode_tables_store_independent_records(): void
    {
        foreach (['user_scores_hopper', 'user_scores_shooter', 'user_scores_piano'] as $table) {
            DB::table($table)->insert([
                'user_id' => $this->user->id,
                'beatmap_id' => $this->beatmap->id,
                'score' => 100,
            ]);
            $this->assertDatabaseHas($table, [
                'user_id' => $this->user->id,
                'beatmap_id' => $this->beatmap->id,
                'is_normal_mode_passed' => false,
            ]);
        }

        DB::table('user_scores_piano')->update(['score' => 200, 'is_normal_mode_passed' => true]);
        $this->assertDatabaseHas('user_scores_piano', ['score' => 200, 'is_normal_mode_passed' => true]);
        $this->assertDatabaseHas('user_scores_hopper', ['score' => 100, 'is_normal_mode_passed' => false]);
        $this->assertDatabaseHas('user_scores_shooter', ['score' => 100, 'is_normal_mode_passed' => false]);
    }

    public function test_score_api_keeps_game_modes_independent(): void
    {
        foreach (['shooter', 'piano'] as $mode) {
            $this->withToken($this->token)->postJson('/api/scores', [
                'beatmap_id' => $this->beatmap->id,
                'game_mode' => $mode,
                'score' => 100,
            ])->assertCreated()->assertJsonPath('data.game_mode', $mode)->assertJsonPath('data.score', 600);

            $this->withToken($this->token)->getJson("/api/scores?game_mode={$mode}")
                ->assertOk()->assertJsonCount(1, 'data');
            $this->withToken($this->token)->getJson("/api/beatmaps/{$this->beatmap->id}/leaderboard?game_mode={$mode}")
                ->assertOk()->assertJsonCount(1, 'data');
        }

        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'mode' => 'shooter',
            'score' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors(['mode']);

        $this->assertDatabaseCount('user_scores_hopper', 0);
        $this->assertDatabaseCount('user_scores_shooter', 1);
        $this->assertDatabaseCount('user_scores_piano', 1);
    }

    public function test_banned_user_cannot_save_scores_and_is_hidden_from_leaderboard(): void
    {
        UserScore::create([
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
        ]);
        $leaderboard = "/api/beatmaps/{$this->beatmap->id}/leaderboard";
        $payload = ['beatmap_id' => $this->beatmap->id, 'score' => 500];

        $this->user->update(['is_banned' => true, 'banned_until' => null, 'banned_reason' => 'Cheat']);
        $this->withToken($this->token)->postJson('/api/scores', $payload)
            ->assertForbidden()->assertJson(['is_banned' => true, 'reason' => 'Cheat']);
        $this->withToken($this->token)->getJson($leaderboard)->assertOk()->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('user_scores_hopper', ['user_id' => $this->user->id, 'score' => 100]);

        $this->user->update(['banned_until' => now()->subMinute()]);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->token)->getJson($leaderboard)->assertOk()->assertJsonCount(1, 'data');
        $this->withToken($this->token)->postJson('/api/scores', $payload)->assertOk();
    }

    public function test_store_updates_only_improved_scores()
    {
        // First, create the initial score
        UserScore::create([
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 600,
            'is_normal_mode_passed' => false,
        ]);

        // Scenario 1: Send worse scores
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 80,
            'is_normal_mode_passed' => true,
        ]);

        $response->assertStatus(200);
        // score remains unchanged, but normal pass flag should still be updated
        $response->assertJsonPath('data.score', 600);
        $response->assertJsonPath('data.is_normal_mode_passed', true);

        // Scenario 2: Send a better score from another mode
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 120,
            'mode' => 'hard',
            'is_normal_mode_passed' => true,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.score', 680);
        $response->assertJsonPath('data.is_normal_mode_passed', true);

        // Scenario 3: A worse score does not clear the pass flag
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 90,
            'is_normal_mode_passed' => false,
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.score', 680);
        $response->assertJsonPath('data.is_normal_mode_passed', true);
    }

    public function test_index_respects_request_limit()
    {
        UserScore::create([
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
            'is_normal_mode_passed' => true,
        ]);

        $user2 = User::create([
            'id' => (string) \Illuminate\Support\Str::ulid(),
            'username' => 'user_limit_' . uniqid(),
            'email' => 'user_limit_' . uniqid() . '@magichop.com',
            'password' => Hash::make('password123'),
            'is_actived' => true,
        ]);
        $user2->setting()->create();

        UserScore::create([
            'user_id' => $user2->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 90,
            'is_normal_mode_passed' => false,
        ]);

        $response = $this->withToken($this->token)->getJson('/api/scores?limit=1');

        $response->assertStatus(200);
        $response->assertJsonPath('meta.per_page', 1);
        $response->assertJsonPath('meta.count', 1);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_validation_rejects_removed_difficulty_fields()
    {
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
            'hard_mode_score' => 50,
            'is_easy_mode_passed' => true,
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['hard_mode_score', 'is_easy_mode_passed']);
    }

    public function test_leaderboard_sorts_single_score_and_rejects_old_mode_filters()
    {
        // Create another user
        $user2 = User::create([
            'id' => (string) \Illuminate\Support\Str::ulid(),
            'username' => 'user_two_' . uniqid(),
            'email' => 'user_two_' . uniqid() . '@magichop.com',
            'password' => Hash::make('password123'),
            'is_actived' => true,
        ]);
        $user2->setting()->create();

        UserScore::create([
            'user_id' => $this->user->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
            'is_normal_mode_passed' => true,
        ]);

        UserScore::create([
            'user_id' => $user2->id,
            'beatmap_id' => $this->beatmap->id,
            'score' => 50,
            'is_normal_mode_passed' => true,
        ]);

        $response = $this->withToken($this->token)->getJson("/api/beatmaps/{$this->beatmap->id}/leaderboard");
        $response->assertStatus(200);
        $this->assertEquals($this->user->id, $response->json('data.0.user.id'));
        $this->assertEquals($user2->id, $response->json('data.1.user.id'));

        $this->withToken($this->token)
            ->getJson("/api/beatmaps/{$this->beatmap->id}/leaderboard?mode=hard")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mode']);
    }

    public function test_score_verification_accepts_valid_score_within_beat_limit()
    {
        // 5 ones in beat array -> theoreticalMaxScore = (5 * 8) / 2 = 20, max allowed score = 20
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 20,
            'beat' => [1, 1, 1, 1, 1],
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.score', 520);
    }

    public function test_score_verification_calculates_score_without_endless_round_multiplier()
    {
        // 4 ones in beat array -> theoreticalMaxScore = (4 * 7) / 2 = 14, max allowed score = 14 (round_endless ignored)
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 14,
            'beat' => [1, 1, 1, 1],
            'round_endless' => 3,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.score', 514);
    }

    public function test_score_verification_rejects_score_exceeding_beat_limit()
    {
        // 2 ones in beat array -> theoreticalMaxScore = (2 * 5) / 2 = 5, max allowed score = 5. Sending score = 100 should fail.
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'score' => 100,
            'beat' => [1, 1, 0, 0],
        ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['score']);
    }

    public function test_score_verification_auto_calculates_score_when_score_omitted()
    {
        // 3 ones in beat array, no score provided -> calculated score = (3 * 6) / 2 = 9
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'beats' => [1, 1, 1],
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.score', 509);
    }

    public function test_score_from_another_mode_uses_the_same_record_and_beat_calculation()
    {
        $response = $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'mode' => 'hard',
            'beats' => array_fill(0, 20, 1),
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.score', 845)
            ->assertJsonPath('data.is_normal_mode_passed', false);
    }

    public function test_multipliers_stack_and_no_fail_does_not_mark_normal_passed(): void
    {
        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'piano',
            'score' => 100,
            'mode' => 'hard',
            'custom_speed' => 2,
            'is_invert_controls' => true,
            'is_last_chance' => true,
            'is_no_fail' => true,
            'is_normal_mode_passed' => true,
        ])->assertCreated()
            ->assertJsonPath('data.score', 613)
            ->assertJsonPath('data.ranked', true)
            ->assertJsonPath('data.is_normal_mode_passed', false);

        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'piano',
            'score' => 1,
            'is_normal_mode_passed' => true,
        ])->assertOk()
            ->assertJsonPath('data.score', 613)
            ->assertJsonPath('data.is_normal_mode_passed', true);
    }

    public function test_unranked_runs_do_not_change_records_or_leaderboards(): void
    {
        foreach (['is_relax_mode', 'is_bot_assist'] as $field) {
            $this->withToken($this->token)->postJson('/api/scores', [
                'beatmap_id' => $this->beatmap->id,
                'game_mode' => 'shooter',
                'score' => 100,
                'is_normal_mode_passed' => true,
                $field => true,
            ])->assertOk()->assertJsonPath('data.ranked', false)->assertJsonPath('data.score', 0);
        }
        $this->assertDatabaseCount('user_scores_shooter', 0);
        $this->withToken($this->token)->getJson("/api/beatmaps/{$this->beatmap->id}/leaderboard?game_mode=shooter")
            ->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_fractional_points_are_rounded_once_after_all_multipliers(): void
    {
        foreach (['hopper', 'shooter', 'piano'] as $mode) {
            $payload = [
                'beatmap_id' => $this->beatmap->id,
                'game_mode' => $mode,
                'score' => 1,
            ];
            $this->withToken($this->token)->postJson('/api/scores', $payload + [
                'custom_speed' => '1.98',
            ])->assertCreated()->assertJsonPath('data.score', 501);

            $this->withToken($this->token)->postJson('/api/scores', $payload + [
                'custom_speed' => '2.00',
            ])->assertOk()->assertJsonPath('data.score', 502);

            $this->assertDatabaseHas("user_scores_{$mode}", [
                'user_id' => $this->user->id,
                'beatmap_id' => $this->beatmap->id,
                'score' => 502,
            ]);
        }
    }

    public function test_zero_score_receives_bonus_and_custom_speed_maximum_doubles_raw_score(): void
    {
        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'shooter',
            'score' => 0,
            'is_no_fail' => true,
        ])->assertCreated()->assertJsonPath('data.score', 500);

        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'shooter',
            'score' => 100,
            'custom_speed' => 3,
        ])->assertOk()->assertJsonPath('data.score', 700);
    }

    public function test_unranked_run_does_not_change_existing_personal_best(): void
    {
        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'piano',
            'score' => 100,
        ])->assertCreated();
        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'piano',
            'score' => 500,
            'is_relax_mode' => true,
            'is_normal_mode_passed' => true,
        ])->assertOk()->assertJsonPath('data.ranked', false);
        $this->assertDatabaseHas('user_scores_piano', [
            'user_id' => $this->user->id,
            'score' => 600,
            'is_normal_mode_passed' => false,
        ]);
    }

    public function test_admin_multiplier_changes_apply_only_to_future_scores(): void
    {
        DB::table('score_factors')->where('category', 'difficulty')->where('key', 'hard')
            ->update(['multiplier' => 1.75]);

        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'shooter',
            'score' => 101,
            'mode' => 'hard',
        ])->assertCreated()->assertJsonPath('data.score', 677);
    }

    public function test_admin_can_delete_one_game_modes_record(): void
    {
        $this->user->update(['is_admin' => true]);
        foreach (['hopper', 'shooter'] as $mode) {
            $this->withToken($this->token)->postJson('/api/scores', [
                'beatmap_id' => $this->beatmap->id,
                'game_mode' => $mode,
                'score' => 100,
            ])->assertCreated();
        }

        $id = DB::table('user_scores_shooter')->value('id');
        $this->withToken($this->token)->deleteJson("/api/scores/{$id}?game_mode=shooter")->assertOk();
        $this->assertDatabaseCount('user_scores_shooter', 0);
        $this->assertDatabaseCount('user_scores_hopper', 1);
    }

    public function test_reset_command_only_resets_the_selected_game_mode(): void
    {
        foreach (['user_scores_hopper', 'user_scores_shooter'] as $table) {
            DB::table($table)->insert([
                'user_id' => $this->user->id,
                'beatmap_id' => $this->beatmap->id,
                'score' => 600,
            ]);
        }

        $this->artisan('leaderboard:reset', ['beatmap_id' => $this->beatmap->id, 'game_mode' => 'shooter'])
            ->assertSuccessful();
        $this->assertDatabaseCount('user_scores_shooter', 0);
        $this->assertDatabaseCount('user_scores_hopper', 1);
    }

    public function test_invalid_modes_and_speed_are_rejected(): void
    {
        foreach ([
            ['game_mode' => 'hopper', 'is_no_fail' => true],
            ['game_mode' => 'piano', 'custom_speed' => 3.01],
            ['game_mode' => 'piano', 'custom_speed' => 2, 'is_endless' => true],
            ['game_mode' => 'piano', 'custom_speed' => 2, 'round_endless' => 3],
            ['mode' => 'hard', 'is_easy_mode' => true],
        ] as $invalid) {
            $this->withToken($this->token)->postJson('/api/scores', $invalid + [
                'beatmap_id' => $this->beatmap->id,
                'score' => 100,
            ])->assertUnprocessable();
        }

        $this->beatmap->update(['is_beatmap_can_use_with_piano' => false, 'beats_for_piano' => null]);
        $this->withToken($this->token)->postJson('/api/scores', [
            'beatmap_id' => $this->beatmap->id,
            'game_mode' => 'piano',
            'score' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors(['game_mode']);
    }
}
