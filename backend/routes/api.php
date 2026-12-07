<?php
/**
 * Назначение: Единая карта HTTP API: публичные маршруты, маршруты авторизованного пользователя, автора и администратора.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

use App\Http\Controllers\Api\AdminChapterController;
use App\Http\Controllers\Api\AdminAuthorApplicationController;
use App\Http\Controllers\Api\AuthorApplicationController;
use App\Http\Controllers\Api\AuthorChapterController;
use App\Http\Controllers\Api\AuthorTitleController;
use App\Http\Controllers\Api\AdminTitleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\AdminCommentController;
use App\Http\Controllers\Api\GenreController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\MangaTitleController;
use App\Http\Controllers\Api\ReaderController;
use App\Http\Controllers\Api\AgeConfirmationController;
use App\Http\Controllers\Api\ChapterPageImageController;
use App\Http\Controllers\Api\MangaCoverImageController;
use Illuminate\Support\Facades\Route;

// Продуктовые/legal-процессы пока не представлены API-маршрутами: ToS/Privacy, takedown, экспорт и удаление данных аккаунта требуют отдельного дизайна.
// Не добавлены отдельные account-security flows: password reset/change, смена email, self-service account deletion и 2FA. Moderation actions пишутся в Laravel log, но UI audit-журнала нет.
// Публичная проверка API: не раскрывает сведения о базе или окружении.
Route::get('/health', HealthController::class);
Route::post('/age-confirmation', [AgeConfirmationController::class, 'store'])->middleware('throttle:10,1');
Route::get('/pages/{page}/image', [ChapterPageImageController::class, 'publicImage'])->middleware('throttle:public-images')->name('api.pages.image');
Route::get('/titles/{title}/cover', [MangaCoverImageController::class, 'publicImage'])->middleware('throttle:public-images');

// Регистрация и вход открыты; после входа /me, logout и заявки защищены Sanctum cookie-сессией.
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/author-application', [AuthorApplicationController::class, 'show']);
        Route::post('/author-application', [AuthorApplicationController::class, 'store'])->middleware('throttle:3,60');
    });
});

// Публичное чтение каталога и читалки: сами контроллеры дополнительно проверяют is_published.
// GET endpoints остаются read-only; счётчики и прогресс записываются отдельными POST маршрутами.
Route::get('/genres', [GenreController::class, 'index'])->middleware('throttle:public-read');
Route::get('/titles', [MangaTitleController::class, 'index'])->middleware('throttle:public-read');
Route::get('/titles/{slug}', [MangaTitleController::class, 'show'])->middleware('throttle:public-read');
Route::post('/titles/{title}/view', [MangaTitleController::class, 'recordView'])->middleware('throttle:30,1');
Route::get('/titles/{title}/comments', [CommentController::class, 'index'])->middleware('throttle:public-read');
Route::get('/chapters/{chapter}', [ReaderController::class, 'show'])->middleware('throttle:public-read');

// Эти маршруты доступны только вошедшим авторам; владение конкретным тайтлом дополнительно проверяет контроллер.
Route::middleware(['auth:sanctum', 'author'])->prefix('author')->group(function () {
    Route::get('/pages/{page}/image', [ChapterPageImageController::class, 'authorImage']);
    Route::get('/titles/{title}/cover', [MangaCoverImageController::class, 'authorImage']);
    Route::get('/titles', [AuthorTitleController::class, 'index']);
    Route::post('/titles', [AuthorTitleController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/titles/{title}', [AuthorTitleController::class, 'update'])->middleware('throttle:10,1');
    Route::delete('/titles/{title}', [AuthorTitleController::class, 'destroy'])->middleware('throttle:5,1');
    Route::get('/titles/{title}/chapters', [AuthorChapterController::class, 'index']);
    Route::post('/titles/{title}/chapters', [AuthorChapterController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/chapters/{chapter}/pages', [AuthorChapterController::class, 'uploadPages'])->middleware('throttle:10,1');
    Route::get('/chapters/{chapter}/pages', [AuthorChapterController::class, 'pages']);
    Route::put('/chapters/{chapter}/pages/reorder', [AuthorChapterController::class, 'reorderPages'])->middleware('throttle:20,1');
    Route::delete('/chapters/{chapter}/pages/{page}', [AuthorChapterController::class, 'destroyPage'])->middleware('throttle:20,1');
    Route::put('/chapters/{chapter}/pages/{page}', [AuthorChapterController::class, 'replacePage'])->middleware('throttle:10,1');
    Route::delete('/chapters/{chapter}', [AuthorChapterController::class, 'destroy'])->middleware('throttle:5,1');
});

// Личная библиотека и публикация комментариев требуют входа, но не роль автора/администратора.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/library', [LibraryController::class, 'index']);
    Route::get('/library/bookmarks/{title}/status', [LibraryController::class, 'bookmarkStatus']);
    Route::post('/library/bookmarks/{title}', [LibraryController::class, 'addBookmark'])->middleware('throttle:30,1');
    Route::delete('/library/bookmarks/{title}', [LibraryController::class, 'removeBookmark'])->middleware('throttle:30,1');
    Route::post('/reader/progress', [ReaderController::class, 'progress'])->middleware('throttle:30,1');
    // Пользовательские mutation endpoints требуют ownership; отдельные admin routes ниже разрешают модерацию по роли admin.
    Route::post('/titles/{title}/comments', [CommentController::class, 'store'])->middleware('throttle:10,1');
    Route::put('/comments/{comment}', [CommentController::class, 'update'])->middleware('throttle:20,1');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->middleware('throttle:10,1');

    // Административные маршруты требуют одновременно Sanctum-аутентификацию и роль admin.
    Route::prefix('admin')->middleware('admin')->group(function () {
        Route::get('/pages/{page}/image', [ChapterPageImageController::class, 'adminImage']);
        Route::get('/titles/{title}/cover', [MangaCoverImageController::class, 'adminImage']);
        Route::get('/comments', [AdminCommentController::class, 'index'])->middleware('throttle:60,1');
        Route::put('/comments/{comment}', [AdminCommentController::class, 'update'])->middleware('throttle:30,1');
        Route::delete('/comments/{comment}', [AdminCommentController::class, 'destroy'])->middleware('throttle:20,1');
        Route::get('/moderation/chapters', [AdminChapterController::class, 'moderationQueue']);
        Route::get('/author-applications', [AdminAuthorApplicationController::class, 'index']);
        Route::post('/author-applications/{application}/review', [AdminAuthorApplicationController::class, 'review'])->middleware('throttle:20,1');
        Route::post('/titles/{title}/review', [AdminTitleController::class, 'review'])->middleware('throttle:20,1');
        Route::get('/titles', [AdminTitleController::class, 'index']);
        Route::post('/titles', [AdminTitleController::class, 'store'])->middleware('throttle:10,1');
        Route::match(['put', 'post'], '/titles/{title}', [AdminTitleController::class, 'update'])->middleware('throttle:10,1');
        Route::delete('/titles/{title}', [AdminTitleController::class, 'destroy'])->middleware('throttle:5,1');
        Route::get('/titles/{title}/chapters', [AdminChapterController::class, 'index']);
        Route::post('/titles/{title}/chapters', [AdminChapterController::class, 'store'])->middleware('throttle:20,1');
        Route::put('/chapters/{chapter}', [AdminChapterController::class, 'update'])->middleware('throttle:20,1');
        Route::post('/chapters/{chapter}/pages', [AdminChapterController::class, 'uploadPages'])->middleware('throttle:10,1');
        Route::get('/chapters/{chapter}/pages', [AdminChapterController::class, 'pages']);
        Route::put('/chapters/{chapter}/pages/reorder', [AdminChapterController::class, 'reorderPages'])->middleware('throttle:20,1');
        Route::delete('/chapters/{chapter}/pages/{page}', [AdminChapterController::class, 'destroyPage'])->middleware('throttle:20,1');
        Route::put('/chapters/{chapter}/pages/{page}', [AdminChapterController::class, 'replacePage'])->middleware('throttle:10,1');
        Route::delete('/chapters/{chapter}', [AdminChapterController::class, 'destroy'])->middleware('throttle:10,1');
    });
});
