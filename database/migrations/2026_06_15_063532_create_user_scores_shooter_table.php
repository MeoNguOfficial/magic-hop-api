<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_scores_shooter', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('beatmap_id')->constrained('beatmaps')->onDelete('cascade');
            $table->bigInteger('score');
            $table->boolean('is_normal_mode_passed')->default(false);
            $table->unique(['user_id', 'beatmap_id']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_scores_shooter');
    }
};
