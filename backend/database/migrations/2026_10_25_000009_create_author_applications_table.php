<?php
/**
 * Назначение: Создаёт таблицу заявок пользователей на роль автора, заметки и сведения о модераторе. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Создаёт очередь заявок на авторство с applicant, статусом, мотивацией и optional reviewer. Индексы по (user_id, created_at) и (status, created_at) поддерживают кабинет пользователя и административную очередь; удаление аккаунта удаляет заявку, удаление reviewer сохраняет заявку.
     */
    public function up(): void
    {
        Schema::create('author_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pen_name', 120);
            $table->string('portfolio_url', 2048)->nullable();
            $table->text('social_links')->nullable();
            $table->text('motivation');
            $table->string('status', 20)->default('pending')->index();
            $table->text('admin_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void
    {
        Schema::dropIfExists('author_applications');
    }
};
