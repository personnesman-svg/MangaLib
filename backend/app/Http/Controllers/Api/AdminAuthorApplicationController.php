<?php
/**
 * Назначение: API администрирования заявок на роль автора: выдаёт список заявок и сохраняет решение модератора.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuthorApplication;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Контроллер административной модерации заявок авторов. */
class AdminAuthorApplicationController extends Controller
{
    /**
     * Возвращает заявки с данными заявителя и модератора. Фильтр status ограничивает выборку, per_page ограничивается диапазоном 1–100.
     */
    public function index(Request $request)
    {
        $status = $request->query('status', 'pending');
        abort_unless(in_array($status, ['pending', 'approved', 'rejected', 'all'], true), 422, 'Invalid application status.');

        $query = AuthorApplication::query()->with(['user:id,name,email', 'reviewer:id,name'])->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")->latest();
        if ($status !== 'all') $query->where('status', $status);

        $perPage = min(max((int) $request->query('per_page', 30), 1), 100);
        $applications = $query->paginate($perPage)->through(fn (AuthorApplication $application) => [
            'id' => $application->id,
            'user_id' => $application->user_id,
            'user_name' => $application->user?->name,
            'user_email' => $application->user?->email,
            'pen_name' => $application->pen_name,
            'portfolio_url' => $application->portfolio_url,
            'social_links' => $application->social_links,
            'motivation' => $application->motivation,
            'status' => $application->status,
            'admin_note' => $application->admin_note,
            'reviewer_name' => $application->reviewer?->name,
            'reviewed_at' => $application->reviewed_at?->toISOString(),
            'created_at' => $application->created_at?->toISOString(),
        ]);

        return response()->json($applications);
    }

    /**
     * Блокирует заявку и заявителя на время решения, не допускает повторной обработки
     * и никогда не понижает существующую роль author/admin.
     */
    public function review(Request $request, AuthorApplication $application)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['approved', 'rejected'])],
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ]);

        $reviewedApplication = DB::transaction(function () use ($request, $application, $data) {
            $lockedApplication = AuthorApplication::query()
                ->lockForUpdate()
                ->findOrFail($application->id);

            abort_unless($lockedApplication->status === 'pending', 409, 'Эта заявка уже рассмотрена.');

            $applicant = User::query()
                ->lockForUpdate()
                ->findOrFail($lockedApplication->user_id);

            $lockedApplication->update([
                'status' => $data['status'],
                'admin_note' => $data['admin_note'] ?? null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ]);

            // Only promote a regular user. An administrator or an existing author must never be downgraded.
            if ($data['status'] === 'approved' && $applicant->role === 'user') {
                $applicant->forceFill(['role' => 'author'])->save();
            }

            return $lockedApplication->fresh();
        });

        return response()->json(['data' => [
            'id' => $reviewedApplication->id,
            'status' => $reviewedApplication->status,
        ]]);
    }
}
