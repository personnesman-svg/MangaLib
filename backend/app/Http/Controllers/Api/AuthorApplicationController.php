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
use Illuminate\Support\Facades\DB;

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
        // Сначала проверяем роль, чтобы сохранить 403 для аккаунтов без права подачи заявки даже при ошибочных полях формы.
        abort_if(
            $request->user()->role !== 'user',
            403,
            'Подать заявку может только обычный пользователь.',
        );

        $data = $request->validate([
            'pen_name' => ['required', 'string', 'min:2', 'max:120'],
            // Только веб-ссылки: не допускаем javascript:, data: и другие схемы в ссылке админской панели.
            'portfolio_url' => ['nullable', 'url:http,https', 'max:2048'],
            'social_links' => ['nullable', 'string', 'max:4000'],
            'motivation' => ['required', 'string', 'min:30', 'max:5000'],
        ]);

        $user = $request->user();

        $application = DB::transaction(function () use ($user, $data) {
            // Блокировка родительской строки сериализует две одновременные заявки одного пользователя.
            // Проверка pending без этой блокировки могла бы пройти сразу в двух параллельных транзакциях.
            $lockedUser = $user->newQuery()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            abort_if(
                $lockedUser->role !== 'user',
                403,
                'Подать заявку может только обычный пользователь.',
            );
            abort_if(
                $lockedUser->authorApplications()->where('status', 'pending')->exists(),
                409,
                'У тебя уже есть заявка на рассмотрении.',
            );

            return $lockedUser->authorApplications()->create([
                ...$data,
                'status' => 'pending',
            ]);
        });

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
