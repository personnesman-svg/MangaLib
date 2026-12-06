<?php
/**
 * MangaLib: Фабрика пользователей для автоматизированных тестов; не запускается сама.
 * Основа взята из официального skeleton Laravel 12.
 */

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Кеширует вычисленный password hash между созданными фабрикой пользователями: Hash::make дорогой и не нужен на каждом тестовом объекте.
     */
    protected static ?string $password;

    /**
     * Возвращает безопасную базовую запись пользователя для тестов; роль не задаётся фабрикой и остаётся default=user из миграции.
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Изменяет только email_verified_at; используется тестами сценариев, где подтверждение почты ещё не получено. */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
