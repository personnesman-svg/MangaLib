<?php
/**
 * Назначение: Artisan-команда manga:admin-create: создаёт администратора или явно повышает существующую учётную запись без изменения её пароля/имени.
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
    protected $description = 'Create an administrator or explicitly promote an existing account';

    /**
     * Создаёт новую админскую учётную запись или после явного подтверждения повышает найденного пользователя,
     * сохраняя его пароль, имя и статус подтверждения email.
     */
    public function handle(): int
    {
        $email = mb_strtolower((string) $this->argument('email'));
        $name = (string) $this->argument('name');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Invalid email address.');
            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();
        if ($existing) {
            if ($existing->role === 'admin') {
                $this->info("{$email} is already an administrator. No changes were made.");
                return self::SUCCESS;
            }

            if (!$this->confirm("Promote existing account {$email} to administrator? Its current password and profile will be preserved.", false)) {
                $this->warn('Promotion cancelled. No changes were made.');
                return self::SUCCESS;
            }

            $existing->forceFill(['role' => 'admin'])->save();
            $this->info("Administrator access granted to {$email}; existing credentials were preserved.");
            return self::SUCCESS;
        }

        $password = $this->secret('Enter a strong password (at least 12 characters)');
        if (!is_string($password) || mb_strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');
            return self::FAILURE;
        }

        $user = new User();
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->role = 'admin';
        $user->email_verified_at = now();
        $user->save();

        $this->info("Administrator {$email} is ready.");
        return self::SUCCESS;
    }
}
