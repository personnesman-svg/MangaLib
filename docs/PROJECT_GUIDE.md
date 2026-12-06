# MangaLib — актуальная карта проекта

> Руководство для разработчика и ИИ-ассистента. Описывает текущее устройство ветки `debug-and-fix`; не заменяет тесты и не обещает функций, которых нет в коде.

## 1. Архитектура в одном абзаце

MangaLib — браузерная SPA-библиотека манги. React/TypeScript/Vite отдаёт запросы через Axios в Laravel 12 API. В production статические файлы и reverse proxy обслуживает Nginx, который передаёт `/api/*` и `/sanctum/*` в PHP-FPM. MySQL хранит сущности и связи; Redis используется для cache, session и queue. Обложки и страницы лежат на Laravel `public` disk в постоянном Docker volume. В production Caddy принимает HTTPS и проксирует запросы в Nginx. Браузер никогда не обращается к MySQL/Redis напрямую.

**Технологии:** PHP 8.4 / Laravel 12 / Sanctum 4; React 19 / TypeScript 5.8 / Vite 6 / Ant Design 5 / React Router 7 / TanStack Query 5 / Axios; MySQL 8.4; Redis 7; Docker Compose, Nginx и Caddy.

## 2. Рекомендуемый порядок чтения

1. `README.md` — запуск, переменные окружения, production и резервное копирование.
2. `docker-compose.yml`, `docker-compose.prod.yml`, `backend/Dockerfile`, `deploy/Dockerfile`, `deploy/nginx.conf` — контейнеры, сеть, volumes и HTTP routing.
3. `backend/bootstrap/app.php` и `backend/routes/api.php` — подключение Laravel, middleware, маршруты и rate limits.
4. `backend/app/Models/` и `backend/database/migrations/` — структура данных, связи, индексы и cascade.
5. `backend/app/Http/Controllers/Api/` — API-контракты и проверки доступа.
6. `backend/app/Services/ChapterPageManager.php`, `ImageStorage.php`, `backend/app/Support/AgeGate.php` — общие алгоритмы и критические инварианты.
7. `frontend/src/api/client.ts`, `auth/AuthProvider.tsx`, `main.tsx`, `router.tsx` — сетевой слой, сессия и дерево приложения.
8. Компоненты `frontend/src/ui/` — читать экран вместе с соответствующим API endpoint.
9. `backend/tests/Feature/` — исполняемые примеры ожидаемого поведения.

## 3. Backend: карта модулей

| Путь | Задача |
| --- | --- |
| `routes/api.php` | Маршруты public/authenticated/author/admin, middleware и throttle |
| `bootstrap/app.php` | Stateful Sanctum SPA, trusted proxies, aliases `admin` и `author` |
| `EnsureAdmin.php`, `EnsureAuthor.php` | Серверная проверка роли |
| `AuthController.php` | Регистрация, login/logout, текущий пользователь |
| `AuthorApplicationController.php`, `AdminAuthorApplicationController.php` | Заявки на роль автора и решение администратора |
| `AuthorTitleController.php`, `AdminTitleController.php` | Создание/редактирование тайтлов, жанры, обложки, модерация |
| `AuthorChapterController.php`, `AdminChapterController.php` | Главы и операции над страницами с разными правилами ролей |
| `ChapterPageManager.php` | Общий reorder/delete/replace, точная проверка ID и нумерация 1..N |
| `ImageStorage.php` | Разрешение/размер/декодирование изображений, EXIF, resize, WebP/AVIF storage |
| `MangaTitleController.php` | Публичный каталог, карточка тайтла и отдельная запись просмотра |
| `ReaderController.php` | Данные опубликованной главы и отдельная запись прогресса |
| `CommentController.php`, `AdminCommentController.php` | Комментарии пользователя и административная модерация |
| `LibraryController.php` | Закладки и история чтения пользователя |
| `AgeGate.php` | Единая проверка подтверждения возраста для JSON и image endpoints |
| `CleanupOrphanedChapterPageFiles.php` | Удаление старых файлов глав, не имеющих ссылки в `chapter_pages` |

## 4. Роли, владение и публикация

Роли: `user`, `author`, `admin`. `User::$fillable` намеренно не содержит `role`, поэтому обычная регистрация не может назначить привилегии. Одобрение заявки блокирует строки заявки и пользователя; повышает роль только из `user`, не понижая существующего `author` или `admin`. Администратора создают отдельной интерактивной Artisan-командой.

`ProtectedRoute` во frontend — удобство интерфейса, а не security boundary. Серверная защита находится в middleware и controller-level ownership checks. Авторские endpoints дополнительно сверяют `owner_user_id` с ID текущего пользователя; для чужого ресурса используется 404, чтобы не раскрывать его существование.

Публикационный процесс: обычный пользователь подаёт заявку → администратор выдаёт роль author → автор создаёт unpublished тайтл → администратор одобряет тайтл → автор создаёт главы и загружает страницы → администратор проверяет и публикует главы. Изменение автором опубликованного тайтла возвращает его на модерацию. Изменение страниц опубликованной главы автором снимает главу с публикации; администратор может редактировать опубликованные страницы без такого автоматического снятия.

## 5. Важные инварианты

### Аутентификация и CSRF

Sanctum работает с cookie-сессией SPA. Перед state-changing запросом frontend вызывает `csrf()`; Axios отправляет cookies и XSRF token. Backend регенерирует session ID после login/register и инвалидирует сессию при logout. Если Laravel возвращает 419, interceptor обновляет CSRF-cookie и повторяет запрос не более одного раза. Ошибка 401 на защищённом API отправляет событие сброса клиентской сессии.

### Загрузка изображений и порядок страниц

- Контроллеры ограничивают партию до 30 изображений, до 15 MB каждое. Nginx/PHP лимиты соответствуют multipart-пакету.
- Frontend обрабатывает полный native `FileList` один раз, сохраняет его порядок в state и показывает numbered preview. `pages[]` отправляется в этом порядке.
- Backend не доверяет присланным номерам страниц. Под row lock вычисляет следующий номер и сам назначает последовательные `page_number`.
- `ChapterPageManager::reorder()` сверяет, что клиент прислал точный полный набор ID страниц этой главы без повторов и чужих ID. Строки блокируются, номера временно сдвигаются, затем назначаются 1..N. Временный диапазон нужен, чтобы не конфликтовать с уникальным индексом `(chapter_id, page_number)` при перестановке.
- Replace сохраняет новый файл, затем меняет ссылку в БД; при rollback удаляет новый файл, после commit удаляет старый. Delete удаляет строку и нормализует номера в транзакции, а сам файл удаляет после commit.
- Ежедневная cleanup-команда удаляет orphan-файлы только старше 24 часов; это окно защищает файлы, которые ещё могут быть частью активной загрузки.

Файловая система не участвует в rollback MySQL. При изменении порядка, удалении или замене всегда проверяйте очередность DB commit и удаления файлов.

### Просмотры

Просмотр записывается отдельным `POST /api/titles/{title}/view`; GET карточки тайтла остаётся read-only. `Cache::add` атомарно устанавливает ключ дедупликации: 24 часа для user ID и 6 часов для HMAC от IP гостя. Сырой IP не сохраняется в БД. Compose использует Redis `noeviction`, а endpoint ограничен `throttle:30,1`.

### Комментарии

Публичный список отдаёт только видимые комментарии/ответы. Ответ разрешён только на видимый top-level комментарий того же тайтла. Изменение/удаление пользователем допускается только для его `user_id`. Админ может редактировать, скрывать/показывать и удалять; действия фиксируются Laravel log. Удаление физическое; FK cascade удаляет ответы при удалении родительского комментария. Soft-delete/restore сейчас отсутствуют.

### Возраст 18+ и чтение

Подтверждение 18+ хранится в серверной сессии 2 часа. `AgeGate` проверяется для JSON тайтла/главы и для каждого защищённого изображения. GET читалки только читает сохранённый прогресс; отдельный POST записывает его по паре user + title, текущей главе и номеру страницы.

## 6. Frontend: поток данных

- `main.tsx` подключает Ant Design theme, React Query, AuthProvider и RouterProvider.
- `AuthProvider` хранит `user/loading`; методы login/register/logout/refresh используют общий API-клиент.
- `api/client.ts` задаёт base URL, credentials, CSRF, общую обработку 419/401 и типы API.
- `router.tsx` задаёт URL; `AppShell` — общая навигация; `ProtectedRoute` скрывает приватные разделы до проверки сессии.
- TanStack Query кэширует серверные чтения. После mutation компоненты инвалидируют связанные query keys, чтобы заново получить authoritative server state.
- `CatalogPage` хранит фильтры в URL query-параметрах — текущее состояние можно скопировать ссылкой.
- `TitlePage` объединяет карточку, закладки, просмотры, комментарии/ответы, редактирование и удаление собственных комментариев.
- `ReaderPage` отслеживает видимую страницу через IntersectionObserver в scroll-режиме и сохраняет прогресс с debounce; page-mode меняет локальный номер страницы.
- `ChapterManager` используется в админке и кабинете автора. `basePath` выбирает API namespace, но сервер всё равно проверяет роль и владение.

## 7. Infrastructure

| Файл/сервис | Назначение |
| --- | --- |
| `docker-compose.yml` | PHP-FPM backend, MySQL, Redis, worker, scheduler, Nginx, healthchecks и persistent volumes |
| `docker-compose.prod.yml` | Caddy/TLS; Nginx остаётся внутренним |
| `backend/Dockerfile` | Multi-stage PHP 8.4 build; зависимости ставятся из committed `composer.lock`; runtime PHP-FPM |
| `deploy/Dockerfile` | Multi-stage frontend build и Nginx runtime |
| `deploy/nginx.conf` | SPA fallback, FastCGI API, upload body limits, запрет прямой раздачи chapter/title изображений |
| `deploy/fastcgi-api.conf` | FastCGI параметры, cookies, XSRF и forwarded headers |
| `deploy/Caddyfile` | Production reverse proxy и TLS |
| `scripts/backup.sh` | MySQL dump + archive uploads + SHA256 manifest; `.env` парсится как данные, не исполняется |
| `backend/routes/console.php` | Ежедневное расписание очистки orphan-файлов |

MySQL, Redis и uploads хранятся в именованных volumes. Не выполнять `docker compose down -v` на рабочем production-хосте без осознанного удаления данных. Worker обрабатывает Redis queue; scheduler запускает Laravel schedule.

## 8. Тесты и CI

Feature tests находятся в `backend/tests/Feature`, используют `RefreshDatabase` и fake storage там, где это требуется. Ключевые наборы: auth/role security (`AuthSecurityTest`, `AdminAuthorApplicationSecurityTest`, `AuthorApplicationSecurityTest`, `CreateAdminCommandSecurityTest`); страницы и файлы (`ChapterPageManagementTest`, `ImageStorageTest`, `CleanupOrphanedChapterPageFilesTest`); комментарии (`CommentManagementTest`); просмотры (`ViewRecordingTest`); возраст/прогресс/метаданные/health (`AgeGateTest`, `ReaderProgressTest`, `TitleMetadataTest`, `HealthTest`).

`ci.yml` проверяет Composer, PHPUnit, API route registration, MySQL migrations, TypeScript, React build, npm audit, Compose config, Docker build, запуск Compose и API health через Nginx. `resolve-composer-lock.yml` обновляет lock-файлы для выделенной ветки и проверяет результат.

## 9. Стандарт комментариев

Правила для будущих разработчиков и ИИ-ассистентов закреплены в корневом [AGENTS.md](../AGENTS.md). Новые комментарии к коду пишутся на русском языке; они объясняют контракт, причину решения и побочные эффекты, а не пересказывают очевидный синтаксис.

1. Объяснять **почему** существует ограничение или необычный алгоритм: ownership, lock, transaction, TTL, cache invalidation, файловый cleanup, порядок загрузки.
2. Не дублировать очевидное имя функции/переменной и не комментировать каждое присваивание.
3. Объяснять public contract и side effects на уровне модуля и методов, особенно там, где ошибки могут повредить данные или открыть чужой контент.
4. При изменении поведения обновлять и комментарий в том же commit. Удалять устаревшие FIXED/AUDIT заметки, а не оставлять их как вечную историю.
5. Frontend role guard не заменяет backend authorization; комментарии должны явно указывать server-side boundary.
6. Не добавлять комментарии в JSON, lock-файлы и generated/vendor код.
7. Не описывать несуществующие функции как реализованные.

## 10. Честные ограничения текущего состояния

- Reorder страниц сейчас реализован кнопками вверх/вниз, не drag-and-drop.
- Удаление комментариев и страниц физическое; soft-delete/restore отсутствуют.
- Административные действия комментариев пишутся в Laravel log, отдельной UI-панели полноценного audit-log нет.
- CI health smoke подтверждает доступность API через локальный Docker/Nginx, но не заменяет тестирование production DNS/TLS/cookies и процедуры восстановления backup на реальном VPS.
- Не считать реализованными password reset, 2FA, экспорт/удаление аккаунта, privacy/takedown workflow или прочие функции, пока под них не появятся отдельные endpoints и UI.

При изменении архитектуры, прав доступа, хранения файлов или deployment обновляйте этот guide, README и релевантные тесты.