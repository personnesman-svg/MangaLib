<?php
/**
 * MangaLib: Базовые пользователи, password_reset_tokens и sessions до миграций MangaLib.
 * Основа взята из официального skeleton Laravel 12.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Создаёт identity/session основу Laravel: users — учётные записи, password_reset_tokens — инфраструктура reset flow,
     * sessions — server-side SPA sessions Sanctum. Наличие таблицы reset tokens не означает, что UI/API сброса пароля уже реализован.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // Sanctum stateful SPA опирается на эту таблицу при SESSION_DRIVER=database; user_id nullable, чтобы хранить и гостевые сессии.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
