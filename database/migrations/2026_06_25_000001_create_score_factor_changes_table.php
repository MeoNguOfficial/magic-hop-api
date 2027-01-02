<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('score_factor_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('score_factor_id')->constrained()->restrictOnDelete();
            $table->ulid('admin_id');
            $table->decimal('old_multiplier', 4, 2);
            $table->decimal('new_multiplier', 4, 2);
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('score_factor_changes');
    }
};
