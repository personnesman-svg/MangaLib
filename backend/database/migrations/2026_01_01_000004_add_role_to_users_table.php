<?php
/**
 * Назначение: Добавляет пользователям поле role; новым и существующим строкам по умолчанию назначается роль user. Метод up() применяет изменение; down() пытается его отменить.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Анонимная миграция, которую Laravel запускает по имени файла и записывает в таблицу migrations. */
return new class extends Migration {
    /**
     * Добавляет индексированную роль с default=user: существующие и новые аккаунты остаются обычными пользователями, пока доверенный административный процесс не повысит роль.
     */
    public function up(): void {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default('user')->index();
        });
    }
    /**
     * Откатывает изменение схемы. Удаление столбцов/таблиц приводит к потере данных, хранившихся только в них.
     */
    public function down(): void {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
    }
};
