<?php
/**
 * Назначение: API регистрации, входа, выхода и получения текущего пользователя. Использует Laravel session guard, Sanctum SPA-cookie и CSRF-защиту.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Контроллер сессии и учётной записи пользователя. */
class AuthController extends Controller
{
    /**
     * Проверяет имя, email и пароль, создаёт пользователя, авторизует его и обновляет идентификатор сессии.
     */
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            // AUDIT: SEC-01 — правило unique раскрывает, занят ли email, через различающуюся ошибку валидации.
            // AUDIT: SEC-01 — регистрация не требует подтверждения email, а проверка уникальности сообщает о существовании адреса.
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'password' => Hash::make($data['password']),
        ]);
        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['user' => $this->userData($user)], 201);
    }

    /**
     * Проверяет credentials, пытается войти через Laravel Auth и пересоздаёт session id после успешного входа.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);
        $credentials['email'] = mb_strtolower($credentials['email']);

        if (!Auth::attempt($credentials, (bool) $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => ['Неверный email или пароль.']]);
        }

        $request->session()->regenerate();
        return response()->json(['user' => $this->userData($request->user())]);
    }

    /**
     * Завершает web-сессию, инвалидирует её и генерирует новый CSRF-токен.
     */
    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['message' => 'Вы вышли из аккаунта.']);
    }

    /**
     * Возвращает безопасный набор полей текущего авторизованного пользователя.
     */
    public function me(Request $request)
    {
        return response()->json(['user' => $this->userData($request->user())]);
    }

    /**
     * Формирует публичное представление пользователя без пароля и других секретных полей.
     */
    private function userData(User $user): array
    {
        return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role ?? 'user'];
    }
}
