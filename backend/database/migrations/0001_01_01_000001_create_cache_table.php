<?php
/**
 * MangaLib: Таблицы cache/cache_locks для database cache и rate limiting.
 * Основа взята из официального skeleton Laravel 12.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Создаёт таблицы cache и cache_locks для Laravel database cache/atomic locks.
     * Production Compose использует Redis store, но структура остаётся полезной для локального fallback и отдельных окружений.
     */
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration')->index();
        });

        // Lock хранит владельца и expiration; owner нужен, чтобы release не снял чужую блокировку.
        Schema::create('cache_locks', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cache');
        Schema::dropIfExists('cache_locks');
    }
};
