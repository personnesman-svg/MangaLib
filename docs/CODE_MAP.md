# MangaLib — карта проекта и пояснения кода

**Источник:** `MangaLib-main.zip` и `MangaLib_Audit.md`, полученные в текущем разговоре.  
**История:** на этапе 0 исходники были прочитаны без изменений; на этапе 1 к исходникам добавлены только комментарии. Логика приложения, маршруты и конфигурационные значения не менялись.

## 1. Краткое описание архитектуры

Это SPA-библиотека манги. Пользовательский интерфейс — React 19 + TypeScript + Vite + Ant Design. Он обращается к Laravel API через Axios. Backend использует Laravel 12, PHP 8.4 и Eloquent. Данные и связи хранятся в MySQL 8.4. Docker Compose поднимает backend, Nginx и MySQL; в production overlay добавляет Caddy для HTTPS.

Важное ограничение репозитория: каталог `backend/` содержит прикладной код Laravel, но не полный Laravel-проект. При сборке `backend/Dockerfile` скачивает новый Laravel через `composer create-project`, а затем заменяет в нём несколько каталогов файлами из репозитория. Поэтому точная версия framework-каркаса и его стандартных файлов сейчас не закреплена самим репозиторием.

## 2. Дерево файлов — назначение каждого файла

В архиве **77 файлов**. Ниже перечислены все файлы, а не только исходники.

```text
MangaLib-main/
├── .dockerignore                         # Исключает секреты, зависимости и артефакты из Docker build context.
├── .env.example                          # Шаблон переменных Compose для локального запуска.
├── .gitignore                            # Не даёт добавить .env, зависимости, сборки и бэкапы в Git.
├── README.md                              # Инструкция по локальному запуску, production-деплою и резервному копированию.
├── VERIFICATION.md                        # Отчёт предыдущей статической проверки и перечень непроверенных runtime-сценариев.
├── docker-compose.yml                     # Основной стек: backend, MySQL, Nginx, volumes и внутренняя сеть.
├── docker-compose.override.yml            # Локально публикует Nginx на 127.0.0.1:8080.
├── docker-compose.prod.yml                # Production overlay: Caddy, публичные 80/443 и TLS-volumes.
├── backend/
│   ├── .dockerignore                      # Исключает env, vendor, Git и логи из backend build context.
│   ├── .env.example                       # Пример Laravel-переменных; Compose в основном передаёт их из корневого .env.
│   ├── .gitignore                         # Исключает backend .env, vendor и локальные ключи.
│   ├── Dockerfile                         # На этапе build генерирует Laravel 12, копирует приложение и собирает PHP-FPM образ.
│   ├── app/
│   │   ├── Console/Commands/CreateAdmin.php        # Artisan-команда создания/повышения пользователя до admin.
│   │   ├── Http/Controllers/Api/
│   │   │   ├── AuthController.php                  # Регистрация, вход, выход и получение текущего пользователя.
│   │   │   ├── AuthorApplicationController.php     # Подача заявки обычным пользователем и просмотр её статуса.
│   │   │   ├── AdminAuthorApplicationController.php# Список заявок автора и их одобрение/отклонение администратором.
│   │   │   ├── AdminTitleController.php             # CRUD тайтлов, поиск/пагинация и модерация тайтлов.
│   │   │   ├── AdminChapterController.php           # Управление главами и публикация страниц администратором.
│   │   │   ├── AuthorTitleController.php            # Создание и изменение собственных тайтлов автором.
│   │   │   ├── AuthorChapterController.php          # Создание глав, загрузка страниц и удаление своих черновиков.
│   │   │   ├── MangaTitleController.php             # Публичный каталог, фильтры, сортировка и карточка тайтла.
│   │   │   ├── GenreController.php                  # Список жанров, используемых опубликованными тайтлами.
│   │   │   ├── ReaderController.php                 # Чтение опубликованной главы и запись прогресса чтения.
│   │   │   ├── CommentController.php                # Публичный список комментариев и создание комментария/ответа.
│   │   │   └── LibraryController.php                # Закладки пользователя и история чтения.
│   │   ├── Http/Middleware/
│   │   │   ├── EnsureAdmin.php                      # Пропускает только пользователя с role=admin.
│   │   │   └── EnsureAuthor.php                     # Пропускает только пользователя с role=author.
│   │   └── Models/
│   │       ├── User.php                             # Пользователь, роль, закладки, чтение, комментарии и заявки.
│   │       ├── MangaTitle.php                       # Тайтл манги и связи с владельцем, жанрами, главами и комментариями.
│   │       ├── MangaChapter.php                     # Глава тайтла, её статус публикации и страницы.
│   │       ├── ChapterPage.php                      # Одна страница главы и путь к картинке в хранилище.
│   │       ├── Genre.php                            # Справочник жанров и связь many-to-many с тайтлами.
│   │       ├── Comment.php                          # Комментарий или ответ, его автор, тайтл и видимость.
│   │       ├── ReadingProgress.php                  # Последняя прочитанная глава/страница пользователя для тайтла.
│   │       └── AuthorApplication.php                # Заявка пользователя на получение роли автора.
│   ├── bootstrap/app.php                 # Настраивает Laravel routes, stateful Sanctum, доверенные прокси и aliases middleware.
│   ├── routes/
│   │   ├── api.php                       # Все HTTP API-маршруты и их middleware.
│   │   ├── web.php                       # Один web-маршрут `/_backend-health`.
│   │   └── console.php                   # Дополнительная Artisan-команда `manga:about`.
│   └── database/migrations/
│       ├── 2026_01_01_000001_create_manga_titles_table.php              # Создаёт таблицу manga_titles и FULLTEXT/обычные индексы.
│       ├── 2026_01_01_000002_create_genres_and_pivot_table.php          # Создаёт genres и pivot genre_manga_title.
│       ├── 2026_01_01_000003_create_chapters_and_pages_tables.php      # Создаёт manga_chapters и chapter_pages.
│       ├── 2026_01_01_000004_add_role_to_users_table.php                # Добавляет users.role с default=user.
│       ├── 2026_01_01_000005_add_view_count_to_manga_titles.php        # Добавляет счётчик просмотров тайтла.
│       ├── 2026_01_01_000006_create_library_and_comment_tables.php     # Создаёт bookmarks, reading_progress и comments.
│       ├── 2026_01_01_000007_add_manga_metadata_fields.php              # Добавляет имена, метаданные, тип, возрастной рейтинг и цветность.
│       ├── 2026_10_25_000008_add_author_ownership_and_moderation_to_manga_titles.php # Добавляет владельца и поля модерации тайтла.
│       └── 2026_10_25_000009_create_author_applications_table.php      # Создаёт заявки на роль автора.
├── deploy/
│   ├── Caddyfile                           # TLS reverse proxy и базовые HTTP security headers.
│   ├── Dockerfile                          # Собирает React SPA и копирует dist вместе с конфигом в Nginx image.
│   └── nginx.conf                          # Раздаёт SPA/storage и отправляет API/Sanctum в PHP-FPM через FastCGI.
├── frontend/
│   ├── index.html                          # HTML-точка входа React SPA.
│   ├── package.json                        # Зависимости и команды frontend-проекта.
│   ├── package-lock.json                   # Зафиксированное дерево npm-зависимостей (JSON lock-файл).
│   ├── tsconfig.json                       # Корневой TypeScript project references.
│   ├── tsconfig.app.json                   # Строгие настройки проверки frontend source.
│   ├── tsconfig.node.json                  # Настройки TypeScript для Vite config.
│   ├── vite.config.ts                      # Vite React plugin, dev server и proxy API/storage в локальный Nginx.
│   └── src/
│       ├── api/client.ts                   # Общий Axios-клиент, CSRF-запрос, API-функции и frontend-типы.
│       ├── auth/AuthProvider.tsx           # React-контекст сессии, login/register/logout и обновлением `/auth/me`.
│       ├── main.tsx                        # Подключает React, Ant Design theme, React Query и AuthProvider.
│       ├── router.tsx                      # Клиентские страницы и маршруты SPA.
│       ├── styles.css                      # Стили каталога, карточек, читалки, админки и кабинета автора.
│       ├── vite-env.d.ts                   # Подключает типы окружения Vite.
│       └── ui/
│           ├── AppShell.tsx                # Общая шапка, поиск, меню пользователя и выход.
│           ├── CatalogPage.tsx             # Каталог, фильтры, сортировка и клиентская пагинация.
│           ├── TitlePage.tsx               # Страница тайтла, список глав, закладки и комментарии.
│           ├── ReaderPage.tsx              # Вертикальная/постраничная читалка и отправка прогресса.
│           ├── AuthPage.tsx                # Форма регистрации и входа.
│           ├── LibraryPage.tsx             # Закладки и история текущего пользователя.
│           ├── AdminPage.tsx               # Админка тайтлов, модерация, создание глав.
│           ├── AuthorPage.tsx              # Заявка на роль автора и кабинет уже одобренного автора.
│           ├── AuthorApplicationsPanel.tsx # Таблица заявок авторов и UI одобрения/отклонения.
│           ├── ChapterManager.tsx           # Общий список глав и управление загрузкой страниц.
│           ├── ProtectedRoute.tsx           # Клиентская проверка входа и (опционально) роли admin.
│           └── NotFoundPage.tsx             # UI для неизвестного клиентского URL.
└── scripts/
    └── backup.sh                           # Сохраняет дамп MySQL и upload volume, проверяет архивы и считает SHA256.
```

## 3. Путь запроса от браузера до MySQL

### Схема компонентов

```text
Браузер (React SPA)
   │ HTTPS в production
   ▼
Caddy (только production overlay; TLS, reverse proxy)
   │ HTTP внутри Docker-сети
   ▼
Nginx
   ├── / и frontend assets ───────────────► React SPA (index.html / dist)
   ├── /storage/* ────────────────────────► upload volume напрямую
   └── /api/* и /sanctum/* ── FastCGI ───► PHP-FPM (backend:9000)
                                                │
                                                ▼
                                         Laravel application
                                         ├── routes/api.php
                                         ├── middleware (Sanctum / role)
                                         ├── controller
                                         ├── Eloquent model/query
                                         └── MySQL service (db:3306)
```

В локальном Compose-профиле `docker-compose.override.yml` публикует Nginx на `127.0.0.1:8080`, поэтому Caddy в локальном маршруте не участвует. Caddy добавляется только файлом `docker-compose.prod.yml`.

### Пример: пользователь открыл тайтл и читает главу

1. Браузер загружает React SPA с Nginx. На dev-машине можно запустить Vite; его proxy пересылает `/api`, `/sanctum` и `/storage` на `http://localhost:8080`.
2. `TitlePage.tsx` вызывает `getTitle(slug)` из `frontend/src/api/client.ts`. Axios отправляет `GET /api/titles/{slug}` с `Accept: application/json` и `withCredentials: true`.
3. Nginx направляет `/api/*` в PHP-FPM через FastCGI. Laravel выбирает маршрут `MangaTitleController@show`.
4. Контроллер находит только `manga_titles.is_published=true`, загружает жанры и опубликованные главы. Eloquent выполняет SQL-запросы к MySQL. Сейчас контроллер также делает `increment('view_count')` на GET страницы тайтла.
5. Ответ с данными тайтла и списком глав возвращается в браузер в JSON. React Query кэширует ответ на клиенте.
6. При нажатии «Читать» `ReaderPage.tsx` вызывает `GET /api/chapters/{chapter}`. `ReaderController@show` проверяет публикацию главы и родительского тайтла, загружает страницы и вычисляет соседние главы.
7. Для авторизованного пользователя `ReaderController@show` дополнительно читает/создаёт/обновляет `reading_progress`. То есть сейчас GET главы имеет побочный эффект — запись прогресса.
8. Контроллер возвращает URL изображений вида `/storage/...`. Отдельные запросы браузера за картинками принимает Nginx location `/storage/`, который читает общий Docker volume `manga_uploads` напрямую. Эти запросы не проходят через Laravel и не проверяют статус публикации.
9. Когда пользователь листает главу, frontend дополнительно отправляет `POST /api/reader/progress` с `chapter_id` и `page_number` (для авторизованных пользователей).

### Что важно помнить о сессии и CSRF

- `bootstrap/app.php` включает `statefulApi()` для Sanctum SPA.
- В Axios заданы `withCredentials: true` и `withXSRFToken: true`.
- Перед некоторыми действиями frontend вызывает `/sanctum/csrf-cookie`; сервер устанавливает cookie XSRF, а браузер/axios отправляет CSRF-токен в заголовке.
- Cookie-сессия авторизует пользователя на API-запросах. В проекте не видно frontend-сценария с Bearer-токенами.
- В `docker-compose.yml` `SESSION_DRIVER=database`, поэтому для сессий требуется Laravel-таблица sessions, которую создаёт генерируемый Laravel-каркас, а не миграции из репозитория.

## 4. Роли и жизненный цикл контента

### Роли

| Роль | Как появляется | Что может по текущему коду |
|---|---|---|
| `guest` | Не вошёл в аккаунт | Читать опубликованный каталог/тайтлы/главы и видимые комментарии; читать `/api/health` и `/api/genres`. Не может писать комментарии, сохранять библиотеку или управлять контентом. |
| `user` | Регистрация; миграция задаёт `role=user` по умолчанию | Всё публичное; собственная библиотека, закладки, история/прогресс чтения, комментарии; подача одной активной заявки автора (проверка `pending` есть в контроллере, но не закреплена уникальным индексом). |
| `author` | Администратор одобрил заявку и поменял роль на `author` | API кабинета автора: свои тайтлы и главы; создание/редактирование тайтла; загрузка страниц; удаление своих неопубликованных материалов. Сам автор не может опубликовать тайтл/главу напрямую. |
| `admin` | Artisan-команда `manga:admin-create` | Отдельные admin API: управлять всеми тайтлами и главами, публиковать/снимать их, рассматривать заявки авторов. В `EnsureAuthor` администратор не считается автором: middleware требует точное `role=author`. |

Клиентский маршрут `/author` защищён только требованием войти. На этой странице обычный user видит заявку, author — рабочее пространство, admin — ссылку на админку. Реальную защиту author API обеспечивает Laravel middleware `auth:sanctum` + `author`; клиентская проверка не заменяет серверную.

### Заявка на автора

```text
user регистрируется (role=user)
  │
  ├─ POST /api/auth/author-application
  │     проверяется role=user и отсутствие pending-заявки
  ▼
author_applications.status = pending
  │
  ├─ admin: POST /api/admin/author-applications/{id}/review
  │      ├─ approved → заявка approved, user.role = author
  │      └─ rejected → заявка rejected, сохраняется admin_note
  ▼
author получает доступ к /api/author/*
```

Статически подтверждённая проблема `SEC-02`: при одобрении контроллер безусловно меняет роль пользователя на `author`; если роль пользователя успела стать `admin`, код может понизить администратора. Проверка статуса заявки выполняется до транзакции и не блокирует строку, поэтому есть и риск параллельного двойного review.

### Жизненный цикл тайтла

```text
Автор создаёт тайтл
  └─ is_published=false, review_status=pending
       │
       ▼
Администратор рассматривает
  ├─ approved → is_published=true, review_status=approved
  └─ rejected → is_published=false, review_status=rejected, review_note
```

- При создании тайтла автором `owner_user_id` устанавливается в ID текущего пользователя.
- Любое редактирование автором принудительно снимает тайтл с публикации и возвращает его на модерацию.
- Автор может менять slug существующего тайтла; redirect/slug history не реализованы.
- Администратор может создавать, редактировать, напрямую публиковать, рассматривать и удалять тайтлы.
- Для публикации через `review()` у тайтла должна быть обложка.
- Автор не может удалить тайтл, если он уже публиковался (`first_published_at` заполнен); удалить его может администратор.

### Жизненный цикл главы

- Автор создаёт главу со статусом `is_published=false`; страницы загружаются в эту главу, автор не может выставить `is_published=true`.
- Администратор создаёт главу; при создании может сразу опубликовать её, но только если прикреплены страницы. Также администратор может отдельно переключать публикацию через `PUT /api/admin/chapters/{chapter}`.
- Добавление страниц автором в уже опубликованную главу снимает главу с публикации. Это явно сделано в `AuthorChapterController@uploadPages`.
- У глав нет отдельного `review_status`: модерация реализована фактическим переключением статуса публикации администратором.
- Удаление автором запрещено для опубликованной главы; администратор может удалять главы.

### Комментарии

Любой авторизованный пользователь может создать комментарий/ответ на корневой комментарий того же опубликованного тайтла. `is_visible` читается при выдаче списка и выставляется `true` при создании. В репозитории нет API для скрытия, жалобы или удаления комментария, поэтому полноценной модерации комментариев сейчас нет.

## 5. Схема БД по миграциям репозитория

Ниже — таблицы, которые прямо создаются/изменяются **девятью миграциями в ZIP**. Laravel-базовые таблицы, которые генерируются Dockerfile из внешнего Laravel-каркаса, отдельно отмечены в разделе 8: их точная схема не закреплена текущим репозиторием.

### ER-связи

```mermaid
erDiagram
    users ||--o{ manga_titles : owns
    users ||--o{ author_applications : submits
    users ||--o{ author_applications : reviews
    users ||--o{ comments : writes
    users ||--o{ bookmarks : saves
    users ||--o{ reading_progress : tracks
    users ||--o{ manga_titles : reviews
    manga_titles ||--o{ manga_chapters : contains
    manga_titles ||--o{ comments : has
    manga_titles ||--o{ bookmarks : bookmarked_in
    manga_titles ||--o{ reading_progress : progress_for
    manga_titles ||--o{ genre_manga_title : tagged
    genres ||--o{ genre_manga_title : assigned
    manga_chapters ||--o{ chapter_pages : contains
    manga_chapters ||--o{ reading_progress : current_chapter
    comments ||--o{ comments : replies
```

### Таблицы и важные поля

| Таблица | Важные поля и ограничения | Связи / назначение |
|---|---|---|
| `users` | Laravel-каркас создаёт стандартную таблицу; миграция проекта добавляет `role VARCHAR(20) DEFAULT 'user'` + индекс. | Пользователи и роли. Базовая миграция `users` отсутствует в Git-репозитории, она появляется из `composer create-project` при Docker build. |
| `manga_titles` | `slug UNIQUE`; `status ENUM(ongoing,completed,hiatus,cancelled)`; `is_published` + индекс; индекс `(is_published, updated_at)`; FULLTEXT `(name, description)`; `view_count` + индекс; `release_year` + индекс; `content_type` + индекс; `age_rating`; `alternative_names JSON`; `is_colored`; `owner_user_id` nullable FK; `review_status` + индекс; `first_published_at` + индекс; `reviewed_by` nullable FK. | Основной объект контента. Владелец и модератор ссылаются на `users`; удаление пользователя не удаляет тайтл, а ставит FK в NULL. |
| `genres` | `name UNIQUE`, `slug UNIQUE`. | Справочник жанров. |
| `genre_manga_title` | Составной PK `(manga_title_id, genre_id)`; оба FK с `cascadeOnDelete`. | Pivot many-to-many между тайтлами и жанрами. |
| `manga_chapters` | `number DECIMAL(10,3)`; `is_published` + индекс; `published_at`; UNIQUE `(manga_title_id, number)`. | Принадлежит `manga_titles`; удаляется каскадно при удалении тайтла. |
| `chapter_pages` | `page_number UNSIGNED`; `image_path`; UNIQUE `(manga_chapter_id, page_number)`. | Страницы принадлежат главе; удаляются каскадно. |
| `bookmarks` | Составной PK `(user_id, manga_title_id)`; timestamps. | Связь user↔title; оба FK с каскадным удалением. |
| `reading_progress` | UNIQUE `(user_id, manga_title_id)`; `page_number DEFAULT 1`; `last_read_at` + индекс; `manga_chapter_id` nullable FK с `nullOnDelete`. | Один текущий прогресс на пользователя и тайтл. При удалении главы прогресс сохраняется, `manga_chapter_id` становится NULL. |
| `comments` | `content TEXT`; `is_visible DEFAULT true` + индекс; индекс `(manga_title_id, created_at)`; `parent_id` nullable self-FK с каскадным удалением. | Комментарии/ответы; FK пользователя и тайтла с каскадным удалением. |
| `author_applications` | `status DEFAULT pending` + индекс; индексы `(user_id, created_at)` и `(status, created_at)`; nullable `reviewed_by` FK; `reviewed_at`. | Заявки пользователя. Удаление пользователя удаляет его заявки; удаление reviewer ставит `reviewed_by=NULL`. |

### Индексы и ограничения, особенно важные для поведения

- `manga_titles.slug` — уникальность URL тайтла.
- `manga_chapters(manga_title_id, number)` — уникальный номер главы в пределах тайтла.
- `chapter_pages(manga_chapter_id, page_number)` — уникальный номер страницы в пределах главы.
- `reading_progress(user_id, manga_title_id)` — одна запись прогресса на тайтл пользователя.
- `bookmarks(user_id, manga_title_id)` — составной первичный ключ запрещает дубли закладок.
- `genre_manga_title(manga_title_id, genre_id)` — составной первичный ключ запрещает дубли связи.
- `comments(manga_title_id, created_at)` — вспомогательный индекс для списка комментариев.
- Для `author_applications` **нет** уникального индекса, который гарантировал бы только одну pending-заявку на пользователя; сейчас это проверяется обычным SELECT перед INSERT.
- Для нумерации страниц есть уникальный индекс, но контроллер вычисляет `MAX(page_number)+1` до блокировки строки главы — потенциальная гонка.

## 6. Полный список API-маршрутов

Префикс `/api` добавляется Laravel из API routing. В таблице показаны полные URL, видимые клиенту. `auth:sanctum` означает авторизованную cookie-сессию SPA. `author` и `admin` — aliases middleware, настроенные в `bootstrap/app.php`.

**Публичные и аутентификационные маршруты**

| Метод | URL | Доступ | Контроллер / обработчик |
|---|---|---|---|
| GET | `/api/health` | Все, включая guest | Closure в `routes/api.php` |
| POST | `/api/auth/register` | Guest; `throttle:5,1` | `AuthController@register` |
| POST | `/api/auth/login` | Guest; `throttle:10,1` | `AuthController@login` |
| GET | `/api/auth/me` | `auth:sanctum` | `AuthController@me` |
| POST | `/api/auth/logout` | `auth:sanctum` | `AuthController@logout` |
| GET | `/api/auth/author-application` | `auth:sanctum` | `AuthorApplicationController@show` |
| POST | `/api/auth/author-application` | `auth:sanctum`; `throttle:3,60`; в контроллере только `role=user` | `AuthorApplicationController@store` |
| GET | `/api/genres` | Все | `GenreController@index` |
| GET | `/api/titles` | Все; только опубликованные тайтлы | `MangaTitleController@index` |
| GET | `/api/titles/{slug}` | Все; только опубликованный тайтл | `MangaTitleController@show` |
| GET | `/api/titles/{title}/comments` | Все; только опубликованный тайтл, только `is_visible=true` | `CommentController@index` |
| GET | `/api/chapters/{chapter}` | Все; только опубликованная глава и опубликованный родительский тайтл | `ReaderController@show` |

**Маршруты автора** — все требуют `auth:sanctum` + `author`

| Метод | URL | Дополнительные ограничения | Контроллер / обработчик |
|---|---|---|---|
| GET | `/api/author/titles` | Только собственные тайтлы | `AuthorTitleController@index` |
| POST | `/api/author/titles` | Новый тайтл владельца текущей сессии | `AuthorTitleController@store` |
| POST | `/api/author/titles/{title}` | Проверка owner_user_id; обновление отправляет тайтл на модерацию | `AuthorTitleController@update` |
| DELETE | `/api/author/titles/{title}` | Свой тайтл; уже публиковавшийся удалить нельзя | `AuthorTitleController@destroy` |
| GET | `/api/author/titles/{title}/chapters` | Проверка владельца тайтла | `AuthorChapterController@index` |
| POST | `/api/author/titles/{title}/chapters` | Проверка владельца; новая глава не опубликована; до 30 страниц | `AuthorChapterController@store` |
| POST | `/api/author/chapters/{chapter}/pages` | Проверка владельца через родительский тайтл; до 30 страниц | `AuthorChapterController@uploadPages` |
| DELETE | `/api/author/chapters/{chapter}` | Только своя неопубликованная глава | `AuthorChapterController@destroy` |

**Маршруты обычного авторизованного пользователя** — `auth:sanctum`

| Метод | URL | Дополнительные ограничения | Контроллер / обработчик |
|---|---|---|---|
| GET | `/api/library` | Только текущий пользователь | `LibraryController@index` |
| POST | `/api/library/bookmarks/{title}` | Тайтл должен быть опубликован | `LibraryController@addBookmark` |
| DELETE | `/api/library/bookmarks/{title}` | Удаляется закладка текущего пользователя | `LibraryController@removeBookmark` |
| POST | `/api/reader/progress` | Проверка опубликованной главы и тайтла | `ReaderController@progress` |
| POST | `/api/titles/{title}/comments` | Тайтл должен быть опубликован; `throttle:10,1` | `CommentController@store` |

**Маршруты администратора** — `auth:sanctum` + `admin`

| Метод | URL | Контроллер / обработчик |
|---|---|---|
| GET | `/api/admin/author-applications` | `AdminAuthorApplicationController@index` |
| POST | `/api/admin/author-applications/{application}/review` | `AdminAuthorApplicationController@review` |
| POST | `/api/admin/titles/{title}/review` | `AdminTitleController@review` |
| GET | `/api/admin/titles` | `AdminTitleController@index` |
| POST | `/api/admin/titles` | `AdminTitleController@store` |
| PUT или POST | `/api/admin/titles/{title}` | `AdminTitleController@update` |
| DELETE | `/api/admin/titles/{title}` | `AdminTitleController@destroy` |
| GET | `/api/admin/titles/{title}/chapters` | `AdminChapterController@index` |
| POST | `/api/admin/titles/{title}/chapters` | `AdminChapterController@store` |
| PUT | `/api/admin/chapters/{chapter}` | `AdminChapterController@update` |
| POST | `/api/admin/chapters/{chapter}/pages` | `AdminChapterController@uploadPages` |
| DELETE | `/api/admin/chapters/{chapter}` | `AdminChapterController@destroy` |

Итого: **37 объявлений маршрутов**. У `PUT или POST /api/admin/titles/{title}` две HTTP-формы, поэтому при подсчёте method+URL комбинаций получится 38.

## 7. Словарь терминов — только то, что встречается в проекте

| Термин | Простое объяснение применительно к MangaLib |
|---|---|
| SPA | Одностраничное приложение: React загружается один раз, а React Router переключает страницы без полной перезагрузки браузера. |
| API | HTTP-интерфейс backend. Например, frontend вызывает `GET /api/titles` и получает JSON. |
| Laravel | PHP-фреймворк, который принимает HTTP-запросы, запускает middleware и контроллеры, валидирует данные и работает с БД. |
| Sanctum | Laravel-механизм аутентификации. Здесь настроен режим stateful SPA на cookies, а не frontend Bearer-token. |
| CSRF | Защита от подделки межсайтового запроса. Для изменяющих запросов frontend получает CSRF-cookie и отправляет соответствующий токен. |
| Middleware | Промежуточная проверка перед контроллером. В проекте `auth:sanctum`, `author` и `admin` проверяют вход и роль. |
| Controller | PHP-класс, который получает запрос, валидирует ввод, обращается к моделям и возвращает JSON/HTTP-ответ. |
| Eloquent | ORM Laravel: позволяет работать с таблицами через модели `MangaTitle`, `MangaChapter`, `User` и связи `belongsTo/hasMany`. |
| Model | PHP-класс таблицы и её связей/преобразований. Например, `MangaChapter` соответствует таблице `manga_chapters`. |
| Migration | Версионируемое описание изменения структуры БД. `up()` добавляет таблицы/поля, `down()` откатывает изменение. |
| Foreign key (FK) | Ограничение БД, которое связывает записи. Например, `manga_chapters.manga_title_id` ссылается на `manga_titles.id`. |
| Index | Структура БД для ускорения поиска/сортировки или обеспечения уникальности. Уникальный индекс ещё и запрещает дубли. |
| Transaction | Группа SQL-операций, которая фиксируется целиком или откатывается. В проекте используется `DB::transaction`; операции с файлами на диске автоматически в эту транзакцию не входят. |
| Mass assignment / `$fillable` | Механизм Eloquent, определяющий, какие поля модели разрешено массово заполнять из массива. У `User` роль исключена из `$fillable`; у `MangaTitle` список шире. |
| Rate limit / `throttle` | Ограничение частоты запросов. Применяется к регистрации, логину, заявке автора и комментированию. |
| React | UI-библиотека, из компонентов которой построены страницы. |
| TypeScript | JavaScript с типами; типы API-ответов лежат, например, в `api/client.ts`. |
| Vite | Dev-сервер frontend и сборщик production-файлов в `dist/`. |
| Axios | HTTP-клиент, который frontend использует для запросов к Laravel API. |
| React Query (`@tanstack/react-query`) | Управляет загрузкой, кэшем, состоянием запросов и обновлением данных после mutations. |
| Ant Design (`antd`) | UI-компоненты: Form, Table, Modal, Button, Upload, Alert и другие. |
| `FormData` | Формат multipart/form-data, которым frontend отправляет обложки и пачки изображений. |
| Docker Compose | Описывает несколько контейнеров, сети, volumes и порядок старта. |
| Volume | Постоянное хранилище Docker. Здесь `mysql_data` сохраняет БД, `manga_uploads` — обложки и страницы. |
| Nginx | HTTP-сервер: раздаёт SPA и загруженные файлы, а API пересылает PHP-FPM через FastCGI. |
| Caddy | В production принимает HTTPS, автоматически обслуживает TLS и проксирует запросы в Nginx. |
| PHP-FPM | Менеджер PHP-процессов; принимает FastCGI-запросы от Nginx и исполняет Laravel. |
| FastCGI | Протокол взаимодействия Nginx с PHP-FPM; это не обычный HTTP-запрос к backend-контейнеру. |
| `slug` | Человекочитаемый идентификатор тайтла в URL, например `/title/my-manga`. |
| Review / moderation | Процесс проверки администратором. Для тайтла хранятся `review_status`, `review_note`, `reviewed_by`, `reviewed_at`. |
| Healthcheck | Проверка готовности сервиса. В текущем Compose healthcheck есть у MySQL; у backend и Nginx нет. |

## 8. Чего не хватает в репозитории для воспроизводимого запуска и разработки

### Критично для backend

В `backend/` не находятся следующие файлы/каталоги Laravel-каркаса:

- `composer.json` и `composer.lock` — манифест и зафиксированный набор PHP-зависимостей.
- `artisan` — CLI-точка входа для `php artisan migrate`, `route:list`, `test` и `manga:admin-create`.
- `config/` — конфигурация app/auth/database/session/cache/filesystem/logging/sanctum/cors и других частей Laravel.
- `public/index.php` — web front controller, на который настроен Nginx `SCRIPT_FILENAME`.
- `app/Http/Controllers/Controller.php` — базовый контроллер Laravel, от которого наследуются API-контроллеры.
- стандартные файлы `bootstrap/`, `resources/`, `storage/`, `database/factories/`, `database/seeders/` и другие элементы полного проекта.
- `phpunit.xml` и `tests/` — нет тестового каркаса и тестов.
- `vendor/` не включён в архив (обычно и не должен коммититься), его нужно получить через Composer.

Сейчас Dockerfile генерирует Laravel при каждой сборке через `composer create-project laravel/laravel:^12.0`. Без сети эта сборка не воспроизводится; без `composer.lock` версии PHP-зависимостей не зафиксированы. Кроме того, README ожидает `php artisan`, но файла `artisan` в самом репозитории нет — он появляется только внутри собранного образа.

### Frontend и качество

- В репозитории есть `package.json` и `package-lock.json`, то есть npm-зависимости frontend зафиксированы lock-файлом.
- Нет `node_modules/` — это нормально для Git, но `npm ci` должен установить зависимости.
- Нет ESLint-конфигурации и зависимости/скрипта ESLint.
- Нет Vitest, Testing Library, Playwright и тестов frontend.
- Нет `.github/workflows/` и CI pipeline.
- Нет документа `docs/CODE_MAP.md`.

### Инфраструктура и окружение

- Нет `.env.prod.example`, хотя README и ignore-файлы на него ссылаются.
- Не закреплены Docker-образы по digest; в Compose/Dockerfile используются плавающие теги (`mysql:8.4`, `caddy:2-alpine`, `php:8.4-fpm-alpine`, `node:22-alpine` и др.).
- В `docker-compose.yml` нет healthcheck для backend и Nginx; нет ротации логов Compose.
- Redis, queue worker и scheduler в текущем Compose не заведены.
- Нет конфигурации обработки/оптимизации изображений и отдельного приватного media-serving endpoint.
- Нет автоматического off-site backup/восстановления; скрипт создаёт локальные файлы и напоминает скопировать их с VPS.

### Что уже есть

- Frontend `package-lock.json` (lockfileVersion 3).
- Три Compose-файла, Dockerfile backend/frontend, Nginx config, Caddyfile.
- Девять миграций приложения, модели и API-контроллеры.
- `.env.example` в корне и `backend/.env.example`.
- Скрипт `scripts/backup.sh`.
- `README.md` и `VERIFICATION.md`.

## 9. Сверка аудита с фактическим архивом

### Несовпадение количества файлов

Аудит в строке 4 заявляет **98 файлов** и разбивку `backend 40, frontend 33, infra 12, docs 4`. Фактически ZIP содержит **77 файлов**: `backend/` — 40, `frontend/` — 25, `deploy/` — 3, корень — 8 и `scripts/` — 1. Кроме того, сумма четырёх категорий, прямо перечисленных в аудите, равна 89, а не 98. Следовательно, аудит и приложенный ZIP не совпадают по заявленному объёму; перед следующими этапами это стоит считать ограничением источника, а не пытаться придумать недостающие файлы.

### Находки, которые подтверждаются чтением исходников

- `ARCH-01`: backend Dockerfile запускает `composer create-project`; Laravel-каркас и Composer lock отсутствуют в Git-архиве.
- `INF-01`: общий Nginx лимит `512m`, PHP `post_max_size=512M`, `max_file_uploads=501`; это задано в конфигурациях. Значение `pm.max_children=5`, упомянутое в аудите, в репозитории явно не задано и зависит от базовой FPM-конфигурации образа.
- `FE-01`: общий Axios timeout равен 30 секундам; загрузки изображений используют тот же клиент.
- `BE-01`: есть чтение `is_visible`, но нет API-роутов для жалоб/скрытия/удаления комментариев; `User` не реализует `MustVerifyEmail`.
- `BE-02`: каталог сортирует по `manga_titles.updated_at`; модель главы не объявляет `$touches`, а публикация главы не обновляет специальное поле времени последней публикации.
- `BE-03`: `MangaTitleController@show` увеличивает `view_count` при GET.
- `ARCH-02`: в ZIP нет tests, CI и frontend lint/test конфигурации.
- `SEC-01`: регистрация валидирует email через `unique`; middleware throttle задан на маршруте, отдельного лимита по email в коде нет; `MustVerifyEmail` не найден.
- `SEC-02`: review заявки меняет роль пользователя на `author` без проверки текущей роли и блокировки строки заявки.
- `SEC-03`: age_rating возвращается клиенту как metadata, но публичные запросы не фильтруют/не блокируют 18+; `/storage/` обслуживается Nginx напрямую.
- `BE-04`—`BE-08`: соответствующие сценарии видны в AuthorTitleController, AuthorChapterController, миграциях, моделях и LibraryController.
- `BE-09`: в публичном списке возвращается description; главы тайтла загружаются без пагинации; поиск использует LIKE; TitlePage подгружает весь `/library` для отметки закладки.
- `BE-10`: в Dockerfile не устанавливаются GD/Imagick и код не обрабатывает EXIF/размеры/превью.
- `INF-03`: `fastcgi_pass backend:9000` указан как hostname напрямую, без resolver-переменной.
- `INF-04`: `SESSION_SECURE_COOKIE` в основном Compose имеет fallback `false`; `.env.prod.example` отсутствует.
- `INF-05`: нет `php.ini-production`, настройки opcache, запуска `artisan optimize` или worker/scheduler в Compose.
- `INF-06`: frontend Dockerfile запускает `npm install`, а не `npm ci`; образы используют плавающие теги.
- `FE-02`: backend admin list имеет `paginate(30)`, frontend загружает только первую серверную страницу и делает локальную пагинацию таблицы.
- `FE-03`: lockfile фиксирует React `19.3.1` и antd `5.29.3`; `@ant-design/v5-patch-for-react-19` в package-lock не найден. Фактическое влияние на уведомления/тему нужно проверять браузером.
- `FE-04`: у Axios нет response interceptors для 401/419; CSRF вызывается из отдельных действий, но не универсально перед всеми mutation.
- `LEGAL-01`, `FE-06`, `SEC-06`: соответствующих страниц/маршрутов/механизмов в файлах архива не обнаружено.
- `FE-05`, `FE-07`, `SEC-04`, `SEC-05`, `BE-11`, `BE-12`, `INF-07`, `INF-08`, `FE-08`: видимые в аудите детали подтверждаются соответствующими кодом/конфигурациями; см. конкретные файлы в дереве выше.

### Что по статическому чтению подтвердить нельзя

- Реальный успех `docker compose build/up`, готовность MySQL/PHP-FPM/Nginx и HTTP-запрос `/api/health`.
- Устанавливаются ли все PHP-расширения в `backend/Dockerfile` для выбранного базового образа.
- Реальные defaults PHP-FPM (включая число workers) именно в получившемся образе.
- Совместимость React 19.3.1 + antd 5.29.3 на реальной странице и отображение static `message.*`.
- Runtime-работа Laravel Sanctum/CSRF/cookie на конкретном домене и настройках браузера.
- Гонки конкурентных запросов, поведение файловой системы при rollback и фактическая производительность MySQL под нагрузкой.
- Достаточность возрастного/правового режима для конкретных юрисдикций.

Аудит сам указывает, что `npm audit`, `composer audit`, тесты и Docker не выполнялись. Его статические выводы полезны, но не заменяют runtime-проверки.

## 10. Что проверено на этапе 0

- `unzip -t MangaLib-main.zip` — архив целостен, ошибок ZIP не обнаружено.
- Архив извлечён; файловая инвентаризация показала 77 файлов.
- Прочитаны исходники backend, frontend, Docker/Nginx/Caddy, Compose, README, verification и env-шаблоны.
- `frontend/package-lock.json` полностью прочитан как JSON; `lockfileVersion=3`, 225 package entries.
- Версии из lockfile: React `19.3.1`, React DOM `19.3.1`, antd `5.29.3`, React Query `5.104.5`, Axios `1.20.0`, React Router `7.18.4`, Vite `6.4.5`, TypeScript `5.8.3`.
- Все три Compose YAML-файла успешно разбираются PyYAML; JSON manifest/tsconfig/lockfile корректно разбираются JSON parser.
- `bash -n scripts/backup.sh` — успешно.

## 11. Что не было проверено на этапе 0

В текущем окружении есть Node.js `22.16.0` и npm, но нет PHP CLI, Composer и Docker CLI; `frontend/node_modules` отсутствует.

| Команда / проверка | Статус | Почему |
|---|---|---|
| `php -l` по PHP-файлам | Не выполнено | В окружении не установлен PHP CLI. В `VERIFICATION.md` есть отчёт предыдущей проверки, но я его здесь не повторил. |
| `composer validate --strict`, `composer audit` | Не выполнено | Нет Composer и нет `backend/composer.json` / `composer.lock` в репозитории. |
| `php artisan route:list`, `migrate:status`, `migrate:fresh` | Не выполнено | `artisan` отсутствует в архиве и появляется только при Docker build; нет PHP/Composer и БД. |
| `npx tsc -b`, `npm run build`, ESLint, Vitest | Не выполнено | `node_modules` отсутствует; установка npm dependencies не запускалась на этом этапе. |
| `docker compose config` | Не выполнено | Docker CLI отсутствует. Вместо этого проверен YAML-синтаксис всех трёх Compose файлов — это не эквивалент `docker compose config`. |
| `docker compose build/up`, `ps`, logs | Не выполнено | Docker CLI/daemon недоступны. |
| curl `/api/health`, auth, upload, пересоздание backend | Не выполнено | Контейнеры не запущены. |
| MySQL schema/runtime/route permission matrix | Не выполнено | Нет запущенного Laravel и MySQL; анализ схемы выполнен по миграциям, маршрутов — по `routes/api.php`. |
| Playwright smoke / браузерные cookies | Не выполнено | Нет запущенного приложения/браузерного стенда и Playwright-конфигурации в репозитории. |


## 12. Где искать ошибки — практическая инструкция

### Сначала зафиксируй, на каком уровне ошибка

1. Повтори действие и открой DevTools браузера (`F12`). Во вкладке **Network** выбери запрос `/api/...`: посмотри HTTP status, Request Payload, Response и Request/Response Headers. Так станет понятно, отправил ли браузер нужные данные и что вернул сервер.
2. Если ответ API — ошибка, сразу проверь логи соответствующего контейнера:

```bash
# Локально: backend, nginx и база данных
 docker compose logs -f backend nginx db

# Production: дополнительно Caddy
 docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f backend nginx db caddy
```

3. Если Laravel/backend не показывает причину, проверь Nginx и MySQL отдельно:

```bash
docker compose logs --tail=200 nginx
docker compose logs --tail=200 db
```

4. Для проблем с сессией проверь DevTools → **Application → Cookies**. Смотри `XSRF-TOKEN` и session cookie, а также атрибуты `Secure`, `HttpOnly`, `SameSite`, `Domain`.
5. Для frontend-исключений открой DevTools → **Console**. TypeScript ошибки сборки, напротив, будут в выводе `npx tsc -b`/`npm run build`, а не в браузере.

### Что означают типичные статусы именно в этом проекте

| Статус | Простое значение | Что смотреть |
|---|---|---|
| `401` | Нет действующей авторизации или сессия истекла. | Network: cookie отправлена ли; `backend` logs; `AuthProvider` вызывает ли `/auth/me`. |
| `403` | Пользователь вошёл, но роль/право не подходят. | `EnsureAdmin`, `EnsureAuthor`, проверки владельца и роль `users.role`. |
| `404` | Ресурс не найден или намеренно скрыт проверкой публикации/владения. | Контроллер: `firstOrFail`, `abort_unless`, `is_published`; для автора чужой ресурс специально может выглядеть как 404. |
| `419` | CSRF-токен отсутствует, неверен или сессия не совпала. | Cookies `XSRF-TOKEN`/session, Network headers `X-XSRF-TOKEN`, вызов `/sanctum/csrf-cookie`, домен и SameSite. |
| `422` | Laravel не принял введённые данные: валидация или конфликт, возвращённый как validation-like error. | Network → Response → `errors` / `message`; правила `$request->validate(...)`. |
| `429` | Сработал rate limit (`throttle`). | Маршрут и лимит; повторять запросы реже, не отключая защиту в production. |
| `413` | Тело запроса слишком большое для лимита Nginx/PHP. | Nginx `client_max_body_size`, PHP `post_max_size` и фактический размер партии файлов. |
| `500` | Исключение в Laravel/PHP либо необработанная ошибка БД. | `docker compose logs backend`; при SQL-проблеме также `db`; сверить валидацию и FK/UNIQUE. |
| `502` | Nginx не смог соединиться с PHP-FPM backend. | `docker compose logs nginx backend`; проверить, жив ли backend и не устарел ли IP hostname `backend`. |
| `504` | Nginx не дождался ответа upstream вовремя. | `nginx` и `backend` logs; время загрузки, размеры multipart, FPM worker availability и таймауты. |

### Laravel и режим отладки

- В текущем Compose задано `LOG_CHANNEL=stderr`. Это означает, что Laravel пишет логи в stderr контейнера; смотреть их нужно командой `docker compose logs backend`.
- `APP_DEBUG=true` разрешено включать **только локально** для получения подробностей исключения. На production всегда оставлять `APP_DEBUG=false`: debug-страницы могут раскрывать внутренние пути, SQL и конфигурацию.
- В MySQL можно зайти так:

```bash
docker compose exec db mysql -uroot -p
# Ввести DB_ROOT_PASSWORD из локального .env, не вставляя пароль в команду.
USE manga;
SHOW TABLES;
DESCRIBE manga_titles;
SELECT id, slug, is_published, review_status FROM manga_titles LIMIT 10;
```

Если в `.env` переопределено `DB_DATABASE`, вместо `manga` используй его значение.

### Что прислать для разбора одной конкретной ошибки

Не публикуй пароль, APP_KEY, session cookie, XSRF token или полный `.env`. Достаточно: шаги воспроизведения; URL и HTTP status; очищенный Request Payload; Response body; 20–50 строк логов около времени ошибки; название страницы/кнопки. После этого разбор можно вести по цепочке: браузер → Nginx → PHP-FPM/Laravel → MySQL или файловый volume.


## 13. Пояснения этапа 1

На этапе 1 рядом с реализацией добавлены русскоязычные комментарии. Маркер `AUDIT: ID` указывает на существующую находку из `MangaLib_Audit.md`; он не означает, что исправление уже сделано. До этапа 2 поведение остаётся прежним.

JSON-файлы не содержат комментариев, потому что комментарии не входят в стандартный синтаксис JSON. Их назначение описано в [JSON_AND_LOCK_FILES.md](JSON_AND_LOCK_FILES.md). Список изменённых файлов находится в [STAGE1_CHANGED_FILES.md](STAGE1_CHANGED_FILES.md).

### Ссылки на исходные файлы

Дерево выше содержит назначение всех файлов. Ниже — кликабельные ссылки для перехода к каждому файлу из репозитория.

- [.dockerignore](../.dockerignore)
- [.env.example](../.env.example)
- [.gitignore](../.gitignore)
- [README.md](../README.md)
- [VERIFICATION.md](../VERIFICATION.md)
- [backend/.dockerignore](../backend/.dockerignore)
- [backend/.env.example](../backend/.env.example)
- [backend/.gitignore](../backend/.gitignore)
- [backend/Dockerfile](../backend/Dockerfile)
- [backend/app/Console/Commands/CreateAdmin.php](../backend/app/Console/Commands/CreateAdmin.php)
- [backend/app/Http/Controllers/Api/AdminAuthorApplicationController.php](../backend/app/Http/Controllers/Api/AdminAuthorApplicationController.php)
- [backend/app/Http/Controllers/Api/AdminChapterController.php](../backend/app/Http/Controllers/Api/AdminChapterController.php)
- [backend/app/Http/Controllers/Api/AdminTitleController.php](../backend/app/Http/Controllers/Api/AdminTitleController.php)
- [backend/app/Http/Controllers/Api/AuthController.php](../backend/app/Http/Controllers/Api/AuthController.php)
- [backend/app/Http/Controllers/Api/AuthorApplicationController.php](../backend/app/Http/Controllers/Api/AuthorApplicationController.php)
- [backend/app/Http/Controllers/Api/AuthorChapterController.php](../backend/app/Http/Controllers/Api/AuthorChapterController.php)
- [backend/app/Http/Controllers/Api/AuthorTitleController.php](../backend/app/Http/Controllers/Api/AuthorTitleController.php)
- [backend/app/Http/Controllers/Api/CommentController.php](../backend/app/Http/Controllers/Api/CommentController.php)
- [backend/app/Http/Controllers/Api/GenreController.php](../backend/app/Http/Controllers/Api/GenreController.php)
- [backend/app/Http/Controllers/Api/LibraryController.php](../backend/app/Http/Controllers/Api/LibraryController.php)
- [backend/app/Http/Controllers/Api/MangaTitleController.php](../backend/app/Http/Controllers/Api/MangaTitleController.php)
- [backend/app/Http/Controllers/Api/ReaderController.php](../backend/app/Http/Controllers/Api/ReaderController.php)
- [backend/app/Http/Middleware/EnsureAdmin.php](../backend/app/Http/Middleware/EnsureAdmin.php)
- [backend/app/Http/Middleware/EnsureAuthor.php](../backend/app/Http/Middleware/EnsureAuthor.php)
- [backend/app/Models/AuthorApplication.php](../backend/app/Models/AuthorApplication.php)
- [backend/app/Models/ChapterPage.php](../backend/app/Models/ChapterPage.php)
- [backend/app/Models/Comment.php](../backend/app/Models/Comment.php)
- [backend/app/Models/Genre.php](../backend/app/Models/Genre.php)
- [backend/app/Models/MangaChapter.php](../backend/app/Models/MangaChapter.php)
- [backend/app/Models/MangaTitle.php](../backend/app/Models/MangaTitle.php)
- [backend/app/Models/ReadingProgress.php](../backend/app/Models/ReadingProgress.php)
- [backend/app/Models/User.php](../backend/app/Models/User.php)
- [backend/bootstrap/app.php](../backend/bootstrap/app.php)
- [backend/database/migrations/2026_01_01_000001_create_manga_titles_table.php](../backend/database/migrations/2026_01_01_000001_create_manga_titles_table.php)
- [backend/database/migrations/2026_01_01_000002_create_genres_and_pivot_table.php](../backend/database/migrations/2026_01_01_000002_create_genres_and_pivot_table.php)
- [backend/database/migrations/2026_01_01_000003_create_chapters_and_pages_tables.php](../backend/database/migrations/2026_01_01_000003_create_chapters_and_pages_tables.php)
- [backend/database/migrations/2026_01_01_000004_add_role_to_users_table.php](../backend/database/migrations/2026_01_01_000004_add_role_to_users_table.php)
- [backend/database/migrations/2026_01_01_000005_add_view_count_to_manga_titles.php](../backend/database/migrations/2026_01_01_000005_add_view_count_to_manga_titles.php)
- [backend/database/migrations/2026_01_01_000006_create_library_and_comment_tables.php](../backend/database/migrations/2026_01_01_000006_create_library_and_comment_tables.php)
- [backend/database/migrations/2026_01_01_000007_add_manga_metadata_fields.php](../backend/database/migrations/2026_01_01_000007_add_manga_metadata_fields.php)
- [backend/database/migrations/2026_10_25_000008_add_author_ownership_and_moderation_to_manga_titles.php](../backend/database/migrations/2026_10_25_000008_add_author_ownership_and_moderation_to_manga_titles.php)
- [backend/database/migrations/2026_10_25_000009_create_author_applications_table.php](../backend/database/migrations/2026_10_25_000009_create_author_applications_table.php)
- [backend/routes/api.php](../backend/routes/api.php)
- [backend/routes/console.php](../backend/routes/console.php)
- [backend/routes/web.php](../backend/routes/web.php)
- [deploy/Caddyfile](../deploy/Caddyfile)
- [deploy/Dockerfile](../deploy/Dockerfile)
- [deploy/nginx.conf](../deploy/nginx.conf)
- [docker-compose.override.yml](../docker-compose.override.yml)
- [docker-compose.prod.yml](../docker-compose.prod.yml)
- [docker-compose.yml](../docker-compose.yml)
- [frontend/index.html](../frontend/index.html)
- [frontend/package-lock.json](../frontend/package-lock.json)
- [frontend/package.json](../frontend/package.json)
- [frontend/src/api/client.ts](../frontend/src/api/client.ts)
- [frontend/src/auth/AuthProvider.tsx](../frontend/src/auth/AuthProvider.tsx)
- [frontend/src/main.tsx](../frontend/src/main.tsx)
- [frontend/src/router.tsx](../frontend/src/router.tsx)
- [frontend/src/styles.css](../frontend/src/styles.css)
- [frontend/src/ui/AdminPage.tsx](../frontend/src/ui/AdminPage.tsx)
- [frontend/src/ui/AppShell.tsx](../frontend/src/ui/AppShell.tsx)
- [frontend/src/ui/AuthPage.tsx](../frontend/src/ui/AuthPage.tsx)
- [frontend/src/ui/AuthorApplicationsPanel.tsx](../frontend/src/ui/AuthorApplicationsPanel.tsx)
- [frontend/src/ui/AuthorPage.tsx](../frontend/src/ui/AuthorPage.tsx)
- [frontend/src/ui/CatalogPage.tsx](../frontend/src/ui/CatalogPage.tsx)
- [frontend/src/ui/ChapterManager.tsx](../frontend/src/ui/ChapterManager.tsx)
- [frontend/src/ui/LibraryPage.tsx](../frontend/src/ui/LibraryPage.tsx)
- [frontend/src/ui/NotFoundPage.tsx](../frontend/src/ui/NotFoundPage.tsx)
- [frontend/src/ui/ProtectedRoute.tsx](../frontend/src/ui/ProtectedRoute.tsx)
- [frontend/src/ui/ReaderPage.tsx](../frontend/src/ui/ReaderPage.tsx)
- [frontend/src/ui/TitlePage.tsx](../frontend/src/ui/TitlePage.tsx)
- [frontend/src/vite-env.d.ts](../frontend/src/vite-env.d.ts)
- [frontend/tsconfig.app.json](../frontend/tsconfig.app.json)
- [frontend/tsconfig.json](../frontend/tsconfig.json)
- [frontend/tsconfig.node.json](../frontend/tsconfig.node.json)
- [frontend/vite.config.ts](../frontend/vite.config.ts)
- [scripts/backup.sh](../scripts/backup.sh)


### Документы, добавленные на этапе 1

- [`docs/CODE_MAP.md`](CODE_MAP.md) — текущая карта проекта.
- [`docs/JSON_AND_LOCK_FILES.md`](JSON_AND_LOCK_FILES.md) — пояснения к JSON/lock-файлам.
- [`docs/STAGE1_CHANGED_FILES.md`](STAGE1_CHANGED_FILES.md) — перечень изменений.
- [`docs/STAGE1_VALIDATION.md`](STAGE1_VALIDATION.md) — результаты проверок.
