<?php
/**
 * Назначение: центральная точка запуска сидеров Laravel.
 * По требованиям MangaLib база после migrate:fresh --seed остаётся пустой: демонстрационные аккаунты и контент не создаются.
 */

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Оставляет базу пустой: рабочие аккаунты и контент создаются явно через административный интерфейс/команду. */
    public function run(): void
    {
        // Намеренно пусто: администратор создаётся отдельной командой manga:admin-create.
    }
}
