<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('score_factors', function (Blueprint $table) {
            $table->id();
            $table->string('category', 30);
            $table->string('key', 50);
            $table->string('display_name');
            $table->decimal('multiplier', 4, 2);
            $table->boolean('save_to_leaderboard');
            $table->unique(['category', 'key']);
        });

        DB::table('score_factors')->insert([
            ['category' => 'game_mode', 'key' => 'hopper', 'display_name' => 'Beat Hopper', 'multiplier' => '1.00', 'save_to_leaderboard' => true],
            ['category' => 'game_mode', 'key' => 'shooter', 'display_name' => 'Beat Shooter', 'multiplier' => '1.00', 'save_to_leaderboard' => true],
            ['category' => 'game_mode', 'key' => 'piano', 'display_name' => 'Beat Piano (4K)', 'multiplier' => '1.00', 'save_to_leaderboard' => true],
            ['category' => 'difficulty', 'key' => 'easy', 'display_name' => 'Dễ', 'multiplier' => '0.75', 'save_to_leaderboard' => true],
            ['category' => 'difficulty', 'key' => 'normal', 'display_name' => 'Thường', 'multiplier' => '1.00', 'save_to_leaderboard' => true],
            ['category' => 'difficulty', 'key' => 'hard', 'display_name' => 'Khó', 'multiplier' => '1.50', 'save_to_leaderboard' => true],
            ['category' => 'difficulty', 'key' => 'asian', 'display_name' => 'Asian', 'multiplier' => '2.00', 'save_to_leaderboard' => true],
            ['category' => 'relax', 'key' => 'relax_mode', 'display_name' => 'Relax Mode', 'multiplier' => '0.00', 'save_to_leaderboard' => false],
            ['category' => 'modifier', 'key' => 'bot_assist', 'display_name' => 'Bot Assist (botAssistEnabled)', 'multiplier' => '0.00', 'save_to_leaderboard' => false],
            ['category' => 'modifier', 'key' => 'invert_controls', 'display_name' => 'Đảo điều khiển (invertControlsEnabled)', 'multiplier' => '1.25', 'save_to_leaderboard' => true],
            ['category' => 'modifier', 'key' => 'last_chance', 'display_name' => 'Last Chance (lastChanceEnabled)', 'multiplier' => '0.80', 'save_to_leaderboard' => true],
            ['category' => 'modifier', 'key' => 'no_fail', 'display_name' => 'No Fail', 'multiplier' => '0.50', 'save_to_leaderboard' => true],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('score_factors');
    }
};
