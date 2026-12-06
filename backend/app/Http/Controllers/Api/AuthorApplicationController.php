<?php
/**
 * Назначение: API подачи заявки обычным пользователем на роль автора и получения последней заявки текущего пользователя.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuthorApplication;
use Illuminate\Http\Request;

/** Контроллер заявки пользователя на роль автора. */
class AuthorApplicationController extends Controller
{
    /**
     * Возвращает последнюю заявку текущего пользователя либо null, если заявок ещё не было.
     */
    public function show(Request $request)
    {
        $user = $request->user();
        $application = $user->authorApplications()->latest()->first();

        return response()->json(['data' => $application ? $this->applicationData($application) : null]);
    }

    /**
     * Разрешает подачу заявки только обычному пользователю без ожидающей заявки; сохраняет введённые данные со статусом pending.
     */
    public function store(Request $request)
    {
        abort_if($request->user()->role !== 'user', 403, 'Only regular accounts can apply to become an author.');
        abort_if($request->user()->authorApplications()->where('status', 'pending')->exists(), 409, 'У тебя уже есть заявка на рассмотрении.');

        $data = $request->validate([
            'pen_name' => ['required', 'string', 'min:2', 'max:120'],
            // Только веб-ссылки: не допускаем javascript:, data: и другие схемы в ссылке админской панели.
            'portfolio_url' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links' => ['nullable', 'string', 'max:4000'],
            'motivation' => ['required', 'string', 'min:30', 'max:5000'],
        ]);

        $application = $request->user()->authorApplications()->create([
            ...$data,
            'status' => 'pending',
        ]);

        return response()->json(['data' => $this->applicationData($application)], 201);
    }

    /**
     * Преобразует модель заявки в JSON-структуру для кабинета пользователя, включая дату и решение модератора.
     */
    private function applicationData(AuthorApplication $application): array
    {
        return [
            'id' => $application->id,
            'pen_name' => $application->pen_name,
            'portfolio_url' => $application->portfolio_url,
            'social_links' => $application->social_links,
            'motivation' => $application->motivation,
            'status' => $application->status,
            'admin_note' => $application->admin_note,
            'reviewed_at' => $application->reviewed_at?->toISOString(),
            'created_at' => $application->created_at?->toISOString(),
        ];
    }
}
