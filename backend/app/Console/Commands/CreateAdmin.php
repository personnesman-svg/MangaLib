<?php
/**
 * Назначение: Artisan-команда manga:admin-create: создаёт нового администратора или повышает пользователя с указанным email. Пароль запрашивается интерактивно и сохраняется в виде хеша.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/** Консольная команда, вызываемая оператором сервера для подготовки учётной записи администратора. */
class CreateAdmin extends Command
{
    protected $signature = 'manga:admin-create {email : Admin email} {name : Display name}';
    protected $description = 'Create or promote a user as site administrator';

    /**
     * Валидирует email и пароль из интерактивного ввода, затем создаёт пользователя или обновляет найденную запись и назначает ей роль admin. Побочный эффект — запись/обновление строки users.
     */
    public function handle(): int
    {
        $email = mb_strtolower((string) $this->argument('email'));
        $name = (string) $this->argument('name');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->error('Invalid email address.'); return self::FAILURE; }
        $password = $this->secret('Enter a strong password (at least 12 characters)');
        if (!is_string($password) || mb_strlen($password) < 12) { $this->error('Password must be at least 12 characters.'); return self::FAILURE; }
        $user = User::firstOrNew(['email' => $email]);
        $user->name = $name;
        $user->password = Hash::make($password);
        $user->role = 'admin';
        $user->email_verified_at = now();
        $user->save();
        $this->info("Administrator {$email} is ready.");
        return self::SUCCESS;
    }
}
