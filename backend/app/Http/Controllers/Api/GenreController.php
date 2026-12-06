<?php
/**
 * Назначение: Публичный список жанров, которые используются хотя бы одним опубликованным тайтлом.
 * Связи: файл вызывается Laravel или связанными маршрутами/моделями; конкретные точки входа описаны ниже.
 * Примечание: комментарии поясняют текущую реализацию и не меняют её поведение.
 */

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Genre;

/** Контроллер публичного справочника жанров. */
class GenreController extends Controller
{
    /**
     * Возвращает жанры, которые встречаются у опубликованных тайтлов, вместе с количеством таких тайтлов.
     */
    public function index()
    {
        $genres = Genre::query()
            ->whereHas('titles', fn ($query) => $query->where('is_published', true))
            ->withCount(['titles' => fn ($query) => $query->where('is_published', true)])
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        return response()->json(['data' => $genres]);
    }
}
