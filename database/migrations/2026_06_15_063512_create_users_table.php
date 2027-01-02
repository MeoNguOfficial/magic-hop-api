<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            // ==========================================
            // 1. ĐỊNH DANH & XÁC THỰC (AUTH)
            // ==========================================
            $table->ulid('id')->primary();

            $table->string('username')->unique();
            $table->string('password');
            $table->string('email')->nullable()->unique();
            $table->string('phone')->nullable()->unique();

            // ==========================================
            // 2. HỒ SƠ CÁ NHÂN (PROFILE)
            // ==========================================
            $table->string('realname')->nullable();
            $table->date('birthday')->nullable();
            $table->string('avatar')->nullable(); // URL ảnh đại diện
            $table->text('bio')->nullable();      // Tiểu sử

            // ==========================================
            // 3. XÁC MINH DANH TÍNH & ĐỘ TUỔI (KYC / AGE)
            // ==========================================
            $table->string('identity_type', 20)->nullable(); // 'cccd', 'cmnd', 'passport'
            $table->string('identity_hash', 64)->nullable()->unique(); // HMAC-SHA256 (chống trùng lặp)
            $table->unsignedTinyInteger('identity_pepper_version')->default(1)->index();
            $table->text('identity_number')->nullable(); // Tùy chọn: chỉ lưu nếu cần giải mã xem lại bằng cast 'encrypted'

            $table->boolean('is_of_age')->default(false);
            $table->timestamp('age_verified_at')->nullable();

            // ==========================================
            // 4. PHÂN QUYỀN & TRẠNG THÁI (ROLES & STATUS)
            // ==========================================
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_moderator')->default(false);
            $table->boolean('is_supporter')->default(false);
            $table->boolean('is_actived')->default(true); // Sẽ đổi false khi bật kích hoạt qua email

            // ==========================================
            // 5. BẢO MẬT ĐĂNG NHẬP (LOGIN LOCK)
            // ==========================================
            $table->unsignedInteger('login_attempts')->default(0);
            $table->boolean('is_locked')->default(false);
            $table->timestamp('locked_until')->nullable();

            // ==========================================
            // 6. XỬ LÝ VI PHẠM / ANTI-CHEAT (BAN)
            // ==========================================
            $table->boolean('is_banned')->default(false);
            $table->timestamp('banned_until')->nullable();
            $table->string('banned_reason')->nullable();

            // ==========================================
            // 7. TIMESTAMPS
            // ==========================================
            $table->timestamps();
        });

        Schema::create('identity_pepper_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('active_version')->nullable();
            $table->string('key_verifier', 64)->nullable();
            $table->unsignedTinyInteger('previous_version')->nullable();
            $table->string('previous_key_verifier', 64)->nullable();
        });
        DB::table('identity_pepper_state')->insert(['id' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('identity_pepper_state');
        Schema::dropIfExists('users');
    }
};
