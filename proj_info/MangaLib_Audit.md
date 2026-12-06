> **Архивный документ, не актуальное состояние проекта.** Этот отчёт относится к раннему ZIP-снимку/этапу разработки. Указанные в нём количество файлов, результаты проверок и перечни изменений не описывают текущую ветку `debug-and-fix`. Актуальная архитектура описана в [docs/PROJECT_GUIDE.md](../docs/PROJECT_GUIDE.md), а текущие проверки — в GitHub Actions.

# MangaLib — технический аудит (ветка `main`)

**Роль:** Senior / Tech Lead, Laravel + React (TS) + MySQL + Docker + Nginx + Alpine
**Объём:** 98 файлов из `MangaLib-main.zip` (backend 40, frontend 33, infra 12, docs 4)
**Метод:** построчное статическое чтение всего кода, конфигов и миграций.

> **Ограничения аудита (честно).** Сборку, `npm audit`, `composer audit`, Docker и тесты я запустить не мог (нет сети и Docker). Всё ниже — результат чтения кода. Пункты, где поведение зависит от версий библиотек и которые я не смог проверить запуском, помечены **[проверить]**. Номера строк даны по файлам из архива.

---

## 1. Краткий вывод

Проект — аккуратный каркас с продуманной моделью ролей (`user → author → admin`), модерацией и нормальной базовой защитой (Sanctum SPA, CSRF, валидация, проверки владельца). Для «low production level» это неплохо.

Но до публичного запуска есть **пять блокеров**:

1. **В репозитории нет самого Laravel-приложения** (нет `composer.json/lock`, `config/`, `artisan`, `public/`, тестов) — оно генерируется при `docker build`. Сборки не воспроизводимы, конфиг не настроить, тесты не написать.
2. **Неаутентифицированный DoS**: `client_max_body_size 512m` + `post_max_size=512M` на *всех* `/api/*` и всего 5 воркеров PHP-FPM.
3. **Все загрузки обрываются через 30 с** (`axios timeout`), при том что разрешены партии до 450 МБ → битые/дублирующиеся главы.
4. **Нет модерации комментариев** вообще (колонка `is_visible` никем не меняется, нет удаления) + регистрация без подтверждения email.
5. **Ключевая функция «Сначала обновлённые» не работает**: публикация главы не меняет `updated_at` тайтла.

Сборка Docker по словам самого `VERIFICATION.md` **ни разу не запускалась** — это тоже риск №1 для первого деплоя.

### Статистика находок

| Severity | Кол-во |
|---|---|
| 🔴 High | 8 |
| 🟠 Medium | 18 |
| 🟡 Low | 11 |
| **Итого** | **37** |

---

## 2. Что сделано хорошо (не ломать при рефакторинге)

- Sanctum SPA-cookie + CSRF, `session()->regenerate()` при логине/регистрации, `invalidate()` + `regenerateToken()` при выходе.
- `role` **не** в `$fillable` модели `User` → нельзя повысить права через mass-assignment. Админ создаётся только через artisan.
- Rate limiting на `register`, `login`, комментарии и подачу заявки автора.
- Везде `validate()`; `image` + `mimes` + `max:15360`; SVG не пропускается.
- Авторские эндпоинты корректно проверяют владельца (`authorizeTitle/Chapter` → 404, а не 403 — не раскрывает существование). IDOR между авторами не найден.
- `LIKE`-поиск экранирует `%_\`; нет `DB::raw` с пользовательским вводом (единственный `orderByRaw` — константа).
- Многошаговые операции обёрнуты в `DB::transaction`; каскады FK и `nullOnDelete` выбраны разумно.
- В `nginx.conf` есть `HTTP_PROXY ""` (защита от httpoxy); MySQL не публикуется наружу; `.env` в `.gitignore` и `.dockerignore`.
- Caddy даёт автоматический HTTPS; `-Server`, `nosniff`, `X-Frame-Options` выставлены.
- На фронте нет `dangerouslySetInnerHTML`, `innerHTML`, `localStorage` — XSS через комментарии/описания закрыт экранированием React.
- Есть `backup.sh` с проверкой непустоты и SHA256.

---

## 3. Сводная таблица (по приоритету)

| ID | Sev | Область | Кратко |
|---|---|---|---|
| ARCH-01 | 🔴 | Repo/Build | Нет Laravel-приложения в репо, `composer create-project` на каждой сборке, нет lock |
| INF-01 | 🔴 | Nginx/PHP | 512 МБ тело запроса без авторизации + 5 воркеров FPM → DoS |
| FE-01 | 🔴 | Frontend | `timeout: 30_000` на всех запросах, включая загрузку страниц |
| BE-01 | 🔴 | Backend | Комментарии не модерируются, нет удаления/жалоб; `is_visible` мёртвая колонка |
| BE-02 | 🔴 | Backend | «Сначала обновлённые» не реагирует на новые главы |
| BE-03 | 🔴 | Backend | `view_count++` на каждый GET: write-на-чтение + накрутка «Популярных» |
| ARCH-02 | 🔴 | Quality | Ноль тестов, ноль CI, ноль линтеров |
| INF-02 | 🔴 | Docker | Сборка ни разу не запускалась (`VERIFICATION.md`); возможные ошибки `docker-php-ext-install` |
| SEC-01 | 🟠 | Auth | Нет верификации email; throttle только по IP; enumeration email |
| SEC-02 | 🟠 | AuthZ | Одобрение заявки может **понизить админа** до автора |
| SEC-03 | 🟠 | Content | 18+ контент отдаётся любому анониму; возрастной рейтинг — просто метка |
| BE-04 | 🟠 | Backend | Любая правка автором снимает тайтл с публикации; смена slug ломает URL |
| BE-05 | 🟠 | Backend | Гонки и 500 вместо 422: номер главы, slug, page_number, progress, жанры |
| BE-06 | 🟠 | Backend | Файлы пишутся внутри транзакций → сироты; удаление до коммита |
| BE-07 | 🟠 | Backend | Библиотека показывает снятые с публикации тайтлы |
| BE-08 | 🟠 | Backend | Номера глав выводятся как `12.000` |
| BE-09 | 🟠 | Perf | Тяжёлые списки: полный `description`, `LIKE %…%`, нет пагинации глав/ответов |
| BE-10 | 🟠 | Media | Нет обработки изображений: оригиналы до 15 МБ, EXIF с GPS, нет лимита пикселей |
| INF-03 | 🟠 | Nginx | `fastcgi_pass backend:9000` резолвится один раз → 502 после пересоздания контейнера |
| INF-04 | 🟠 | Config | `SESSION_SECURE_COOKIE=false` по умолчанию; README ссылается на несуществующий `.env.prod.example` |
| INF-05 | 🟠 | PHP | Нет `php.ini-production`, opcache не настроен, нет `artisan optimize`, кэш/сессии в MySQL |
| INF-06 | 🟠 | Supply chain | `npm install` вместо `npm ci`, плавающие теги образов, нет `audit` |
| FE-02 | 🟠 | Admin UI | Админка видит только первые 30 тайтлов; нет очереди глав на модерацию |
| FE-03 | 🟠 | Frontend | Статический `message.*` (antd) + React 19: тема/рендер **[проверить]** |
| FE-04 | 🟠 | Frontend | Нет обработки 401/419; CSRF-куки запрашиваются непоследовательно |
| LEGAL-01 | 🟠 | Legal | Нет ToS, политики конфиденциальности, DMCA-канала, удаления аккаунта |
| FE-05 | 🟡 | Reader | Скролл между главами, смена режима, GET с побочными эффектами |
| FE-06 | 🟡 | SEO | SPA без мета-тегов/sitemap/SSR |
| FE-07 | 🟡 | Frontend | Комментарии только 1-я страница; общий `errorText`; грузится вся `/library` ради закладки |
| SEC-04 | 🟡 | Validation | `url` без ограничения схем → `href` в админке |
| SEC-05 | 🟡 | Hardening | `trustProxies('*')`, привилегированные поля в `$fillable`, `CreateAdmin` перезаписывает пароль |
| SEC-06 | 🟡 | Accounts | Нет сброса/смены пароля, 2FA для админа, журнала действий |
| BE-11 | 🟡 | Code | Дублирование Author/Admin контроллеров, нет FormRequest/Policy/Resource |
| BE-12 | 🟡 | Workflow | Нет редактирования/удаления отдельных страниц; автор плодит жанры |
| INF-07 | 🟡 | Ops | Нет healthcheck backend/nginx, логи без ротации, `backup.sh` через `source .env` |
| INF-08 | 🟡 | Nginx | Нет кеш-политик для `/assets`, нет security-заголовков в самом nginx |
| FE-08 | 🟡 | Quality | `any`, неэффективный `useMemo`, дубли типов/форм |


---

# 4. Детальные находки

Формат: **Где** → **Что не так** → **Чем грозит** → **Как исправить**.

---

## 🔴 HIGH

### ARCH-01 — В репозитории нет Laravel-приложения; оно генерируется при сборке образа
**Где:** `backend/Dockerfile:3-6`, структура `backend/` (есть только `app/`, `bootstrap/app.php`, `routes/`, `database/migrations/`).
**Что не так:** на каждой сборке выполняется `composer create-project laravel/laravel:^12.0`, затем поверх копируются несколько каталогов. В репо отсутствуют `composer.json`, `composer.lock`, `artisan`, `config/*`, `public/`, `resources/`, `storage/`, `phpunit.xml`, `tests/`.
**Чем грозит:**
- Каждая сборка тянет *произвольный* актуальный `^12.x` и зависимости — не воспроизводимо, возможна поломка «из ничего» и supply-chain подмена; `composer audit` невозможен.
- Нельзя поменять `config/*` (CORS, session, sanctum, logging, rate limiters, cache) — только через env.
- IDE/Larastan/Pint/тесты неработоспособны; новый разработчик не сможет запустить проект без Docker.
- Версионная привязка: проверьте окно поддержки Laravel 12 / PHP 8.4 на laravel.com/docs/releases и зафиксируйте версию в lock-файле.
**Исправление:**
1. Сгенерировать приложение один раз локально, **закоммитить целиком** (кроме `vendor/`, `.env`), включая `composer.lock`.
2. Dockerfile → multi-stage по lock-файлу:
```dockerfile
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --optimize --classmap-authoritative

FROM php:8.4-fpm-alpine
# ... ext + php.ini-production ...
COPY --from=vendor /app /var/www/html
```
3. В CI: `composer validate --strict`, `composer audit`.

---

### INF-01 — Неаутентифицированный DoS через огромные тела запросов и мало воркеров
**Где:** `deploy/nginx.conf:6` (`client_max_body_size 512m;` на весь сервер), `backend/Dockerfile:18-19` (`post_max_size=512M`, `max_file_uploads=501`, `max_execution_time=300`, `request_terminate_timeout=300`, `memory_limit=512M`). Пул FPM — по умолчанию `pm.max_children = 5`.
**Что не так:** лимит 512 МБ применяется ко **всем** маршрутам `/api/*`, включая `POST /api/auth/login` и публичные `GET`-ы. PHP разбирает multipart (до 501 файла) **до** запуска Laravel и до проверки аутентификации.
**Чем грозит:** несколько параллельных запросов по ~500 МБ от анонима: забивают диск nginx (буфер тела), занимают все 5 воркеров FPM на долгие секунды/минуты → сайт целиком (включая логин) недоступен. Нужен только `curl`.
**Исправление:**
```nginx
client_max_body_size 2m;              # по умолчанию для всего API
client_body_timeout 30s;
limit_req_zone $binary_remote_addr zone=api:10m rate=10r/s;
limit_req_zone $binary_remote_addr zone=auth:10m rate=2r/s;

location ~ ^/api/auth/ { limit_req zone=auth burst=5 nodelay; # ... fastcgi_pass и параметры как в основном location ... }
location ~ ^/api/(admin|author)/.+/(pages|chapters|titles)$ {
    client_max_body_size 100m;        # только маршруты загрузки
    # ... fastcgi_pass и параметры как в основном location ...
}
```
- Снизить `max_file_uploads` до 30, `post_max_size` до ~100M и уменьшить партию в UI (10–15 файлов).
- Выделить **отдельный FPM-пул** для загрузок (свой `pm.max_children`, свой сокет), чтобы загрузки не вытесняли чтение.
- Идеальный вариант на будущее: прямая загрузка в S3-совместимое хранилище по presigned URL.

---

### FE-01 — Тайм-аут 30 с на все запросы, включая загрузку страниц
**Где:** `frontend/src/api/client.ts:6` (`timeout: 30_000`); загрузки — `ChapterManager.tsx:49`, `AdminPage.tsx:69`, `AuthorPage.tsx:229` (все через общий `api`).
**Что не так:** UI разрешает партию до 30 файлов × 15 МБ (≈450 МБ). На обычном домашнем аплоаде 10 Мбит/с это ~6 минут; через 30 с axios рвёт запрос, а сервер (`request_terminate_timeout=300`) **продолжает** обработку.
**Чем грозит:** пользователь видит «Не удалось загрузить», жмёт повторно → дубли страниц/создание главы дважды (номер главы уникален → 422), «висячие» файлы на диске, частично загруженные главы. Прогресса нет.
**Исправление:**
```ts
// загрузки: без общего таймаута + прогресс
await api.post(url, body, {
  timeout: 0,
  onUploadProgress: (e) => setProgress(Math.round((e.loaded * 100) / (e.total ?? 1))),
});
```
- Загружать партиями **по 5–10 файлов** последовательно, с повторами по партии и явным порядком (`page_number` присылать с клиента → идемпотентность).
- Серверная часть: см. BE-05 (гонка `max(page_number)`).

---

### BE-01 — Комментарии без модерации; регистрация без подтверждения email
**Где:** `CommentController.php` (только `index` и `store`), `Comment.php`, `routes/api.php:25,40`, миграция `…000006` (`is_visible`).
**Что не так:** колонка `is_visible` читается, но **нигде не меняется**. Нет: удаления своего комментария, удаления админом, жалоб, бана пользователя, списка комментариев в админке. Регистрация открытая, без верификации email.
**Чем грозит:** на публичном сайте любой спам/оскорбления/ссылки на незаконный контент удаляются только SQL-запросом в базе. Для сайта с контентом 18+/правами это юридический риск.
**Исправление (минимум):**
- `DELETE /comments/{comment}` (владелец) и `DELETE /admin/comments/{comment}` + `POST /admin/comments/{comment}/hide`.
- `POST /comments/{comment}/report` + очередь в админке.
- `MustVerifyEmail` у `User` + middleware `verified` на комментарии/заявку автора.
- Блокировка пользователя (`banned_at`) и проверка в `auth`-middleware.
- Ограничение ссылок/длины, honeypot или Turnstile/hCaptcha на регистрации.

---

### BE-02 — Сортировка «Сначала обновлённые» не учитывает новые главы
**Где:** `MangaTitleController.php:37-41` (`orderByDesc('updated_at')`), `MangaChapter.php` (нет `$touches`), `AdminChapterController.php:49,68`.
**Что не так:** `manga_titles.updated_at` меняется только при редактировании самого тайтла. Публикация/загрузка главы родителя не «трогает». Главный сценарий манга-сайта — «что свежего вышло» — не работает; наоборот, правка описания поднимает тайтл вверх.
**Исправление:** отдельное поле `last_chapter_published_at` (индекс), обновляемое **только** при публикации главы:
```php
// миграция
$table->timestamp('last_chapter_published_at')->nullable()->index();

// при публикации главы (Admin update / store)
$chapter->title()->update(['last_chapter_published_at' => now()]);

// список
->orderByDesc('last_chapter_published_at')
```
(Альтернатива — `protected $touches = ['title'];` в `MangaChapter`, но тогда любая правка главы поднимает тайтл.) Для `latest_chapter` использовать числовой `max(number)`; см. BE-08.

---

### BE-03 — `view_count++` на каждый GET: запись при чтении и накрутка
**Где:** `MangaTitleController.php:69`, сортировка `popular` (`:38`).
**Что не так:** каждый просмотр страницы тайтла (в том числе от ботов/краулеров/перезагрузок) делает `UPDATE manga_titles ... WHERE id=?` — горячая строка с блокировками. Счётчик не дедуплицируется, поэтому «Популярные» тривиально накручиваются `curl`-циклом.
**Исправление:**
- Дедупликация по `ip+title` за N часов (кэш-ключ с TTL) и исключение ботов по UA.
- Копить в Redis (`INCR`) и сбрасывать пачкой раз в минуту (schedule/job).
- Не использовать `updated_at` в логике ленты (см. BE-02); проверьте, что `increment()` не трогает `updated_at` **[проверить]**.
```php
if (Cache::add("view:{$title->id}:" . sha1($request->ip().$request->userAgent()), 1, now()->addHours(6))) {
    Redis::incr("views:{$title->id}");   // флаш раз в минуту
}
```

---

### ARCH-02 — Ни одного теста, CI и линтеров
**Где:** в репо нет `tests/`, `phpunit.xml`, `.github/workflows`, `.eslintrc`, `pint.json`, `phpstan.neon`, `vitest`.
**Чем грозит:** любое изменение в авторизации/публикации (самое рискованное место проекта) делается вслепую; регрессии прав доступа (автор видит чужое, аноним видит черновик) не поймать.
**Минимальный набор тестов (Pest/PHPUnit Feature):**
- Матрица доступа: `guest / user / author(owner) / author(other) / admin` × каждый маршрут из `routes/api.php`.
- Черновик/непубликованное **не** отдаётся публично: тайтл, глава, комментарии, `/library`.
- Автор: правка → `is_published=false`; загрузка страниц в опубликованную главу → снятие с публикации.
- Заявка автора: нельзя двойную; одобрение не понижает админа (см. SEC-02).
- Загрузка: >15 МБ, не-изображение, SVG, >30 файлов, дубли номеров.
- Фронт: Vitest + Testing Library для AuthProvider/ProtectedRoute; Playwright smoke (логин → каталог → чтение).
**CI (GitHub Actions):** `composer validate/audit`, `pint --test`, `larastan`, `phpunit`, `npm ci`, `tsc -b`, `eslint`, `vitest`, `npm audit --omit=dev`, `docker build`, `hadolint`, `trivy`.

---

### INF-02 — Сборка Docker ни разу не запускалась
**Где:** `VERIFICATION.md` («Docker and Composer are unavailable… not certified production-ready»), `backend/Dockerfile:16-17`.
**Что не так:** образ собирается «вслепую». В `docker-php-ext-install … mbstring xml curl fileinfo opcache` часть расширений в официальном образе уже встроена/включена по умолчанию — установка может завершиться ошибкой или стать no-op **[проверить на реальной сборке]**. Также в Alpine-образе нет GD/Imagick, которые понадобятся для BE-10.
**Исправление:** выполнить `docker compose build` + прогон README с нуля на чистой машине **до** любых других работ; добавить это в CI как job «build & smoke» (`/api/health`, `migrate`, создание админа).

---

## 🟠 MEDIUM

### SEC-01 — Слабая защита аккаунтов: нет верификации email, лимиты только по IP, enumeration
**Где:** `routes/api.php:20-21`, `AuthController.php:16-20,33-43`.
**Что не так:**
- `throttle:10,1` на логин ключуется по IP (за NAT/мобильными сетями — ложные блокировки; ботнет — обход). Нет лимита «по email».
- `unique:users,email` отдаёт «email уже занят» → перебор зарегистрированных адресов.
- Нет `MustVerifyEmail`, сброса пароля, `max` у пароля (bcrypt усекает на 72 байт, но тело всё равно парсится), проверки `Password::uncompromised()`.
**Исправление:**
```php
// RateLimiter: по паре email+IP и отдельно по email
RateLimiter::for('login', fn (Request $r) => [
    Limit::perMinute(5)->by(strtolower((string)$r->input('email')).'|'.$r->ip()),
    Limit::perMinute(20)->by($r->ip()),
]);
// пароль
'password' => ['required', Password::min(10)->uncompromised(), 'max:128', 'confirmed'],
```
Для регистрации не раскрывать занятость email (отвечать одинаково и слать письмо «у вас уже есть аккаунт»).

---

### SEC-02 — Одобрение заявки автора может понизить администратора
**Где:** `AdminAuthorApplicationController.php:47-60`.
**Что не так:** `$application->user()->update(['role' => 'author'])` выполняется безусловно; проверка `status === 'pending'` стоит **до** транзакции без блокировки. Сценарий: у пользователя висит заявка → ему выдают админа через `manga:admin-create` → другой админ одобряет старую заявку → роль `admin` становится `author`. Плюс гонка двойного рассмотрения.
**Исправление:**
```php
DB::transaction(function () use ($request, $application, $data) {
    $app = AuthorApplication::whereKey($application->id)->lockForUpdate()->firstOrFail();
    abort_unless($app->status === 'pending', 409);
    $app->update([...]);
    if ($data['status'] === 'approved') {
        User::whereKey($app->user_id)->where('role', 'user')->update(['role' => 'author']);
    }
});
```

---

### SEC-03 — Возрастной рейтинг 18+ не применяется
**Где:** `ReaderController.php:11-42`, `MangaTitleController.php` (поле `age_rating` только отдаётся), `ChapterManager`/`TitlePage` (просто метка).
**Что не так:** анонимный пользователь (в том числе несовершеннолетний) получает 18+ главы напрямую по `GET /api/chapters/{id}`. Дополнительно nginx отдаёт **любой** файл из `/storage/` независимо от статуса публикации (имена файлов случайные, но после утечки URL черновик открыт).
**Исправление:** гейт по `age_rating`: для гостей скрывать `18+` в каталоге и закрывать чтение (`403` + возраст-gate с подтверждением/профилем); флаг «показывать 18+» в настройках аккаунта. Для сайта с аудиторией в ЕС проверьте требования по защите несовершеннолетних (в Германии — JMStV/JuSchG). Для приватных файлов — отдача через `X-Accel-Redirect` после проверки доступа.

---

### BE-04 — Любая правка автором «роняет» тайтл; смена slug ломает ссылки
**Где:** `AuthorTitleController.php:80-85`, `AuthorChapterController.php:69`, `:68-78` (slug).
**Что не так:**
- Исправление опечатки автором сразу ставит `is_published=false`, `review_status=pending` → у читателей тайтл возвращает 404 до решения админа (часы/дни). Все закладки/ссылки «мертвы».
- Автор может сменить `slug` у уже опубликованного тайтла → внешние ссылки/SEO ломаются; редиректов нет.
- Загрузка страниц в уже опубликованную главу снимает главу с публикации.
- Автор нигде не получает уведомление о решении (только баннер в кабинете).
**Исправление:** модель **ревизий**: живая версия остаётся опубликованной, правки хранятся как `pending_revision` (JSON или отдельная таблица), админ применяет/отклоняет. Запретить смену `slug` после `first_published_at` (или хранить таблицу редиректов `slug_history`). Email/in-app уведомления о решениях.

---

### BE-05 — Гонки и 500 вместо 422
**Где:**
- `AuthorChapterController.php:37`, `AdminChapterController.php:37,63` — проверка уникальности номера главы перед вставкой (check-then-insert, есть UNIQUE-индекс → при гонке `QueryException` → 500).
- `uploadPages` (`AuthorChapterController.php:63`, `AdminChapterController.php:78`) — `max(page_number)+1` вне блокировки; два параллельных запроса → нарушение `unique(manga_chapter_id, page_number)` → 500, часть файлов уже на диске.
- `uniqueSlug()` (`AuthorTitleController.php:150`, `AdminTitleController.php:198`) — тот же check-then-insert.
- `ReaderController.php:24,54` — `updateOrCreate` по `unique(user_id, manga_title_id)` при частых запросах прогресса.
- `syncGenres` — `Genre::firstOrCreate(['slug'=>…], ['name'=>…])`, но `name` тоже `unique` (с `unicode_ci`-коллацией) → возможное нарушение уникальности по имени при другом slug.
- `AuthorApplicationController.php:22-33` — две одновременные заявки (нет уникального индекса «одна pending на пользователя»).
**Исправление:** ловить `Illuminate\Database\UniqueConstraintViolationException` и возвращать 422/409; брать `lockForUpdate()` на главу при добавлении страниц; для прогресса — `upsert()`; для заявок — generated-column/уникальный индекс либо `lockForUpdate` на пользователе.

---

### BE-06 — Файловые операции внутри транзакций и до коммита
**Где:** `AuthorTitleController.php:45-54,87-95`, `AdminTitleController.php:70-78,115-123`, `…ChapterController.php store/uploadPages`, `destroy()` (удаление каталога до `$title->delete()`).
**Что не так:** если после `store()` файла транзакция откатывается — на диске остаются сироты (ничего их не чистит). Если `deleteDirectory()` прошёл, а `delete()` в БД упал — страницы потеряны безвозвратно, запись осталась. Старая обложка удаляется до фиксации новой.
**Исправление:** сохранять файлы → писать БД → **после коммита** удалять старое (`DB::afterCommit`); при ошибке — `try/catch` с удалением только что сохранённых файлов; периодическая команда «чистка сирот» (сравнение `storage/` и таблиц).

---

### BE-07 — `/library` показывает снятые с публикации тайтлы
**Где:** `LibraryController.php:14-23`.
**Что не так:** закладки и история не фильтруются по `is_published`. Если автор отредактировал тайтл (см. BE-04) или админ отклонил — название, slug и обложка по-прежнему отдаются всем, кто добавил в закладки; ссылка ведёт на 404.
**Исправление:** `->where('manga_titles.is_published', true)` в запросе закладок и `whereHas('title', fn($q)=>$q->where('is_published', true))` в истории (либо показывать «недоступно»).

---

### BE-08 — Номера глав отображаются как `12.000`
**Где:** миграция `…000003` (`decimal(10,3)`), `MangaChapter.php` (нет cast/accessor), `MangaTitleController.php:84,87`, `ReaderController.php:36`, `LibraryController`, фронт: `TitlePage.tsx:52`, `ChapterManager.tsx:66`, `CatalogPage.tsx:117`.
**Что не так:** PDO отдаёт `DECIMAL` строкой `"12.000"`; в UI везде «Глава 12.000». Тип на фронте — `string`.
**Исправление:**
```php
// MangaChapter
protected function number(): Attribute {
    return Attribute::get(fn ($v) => rtrim(rtrim((string)$v, '0'), '.') ?: '0');
}
```
и аналогично для `latest_chapter` (через accessor или форматирование в resource). Сортировку/сравнение оставить по числовому значению в БД.

---

### BE-09 — Тяжёлые публичные запросы
**Где:** `MangaTitleController.php:23-60,63-91`, `CommentController.php:15-17`, `TitlePage.tsx:20-24`.
**Что не так:**
- Список отдаёт **полный** `description` (до 30 000 символов) × 24 карточки на каждую страницу каталога.
- `LIKE '%term%'` + `orWhereJsonContains` + `whereHas('genres')` без индексов; FULLTEXT-индекс из миграции `…000001` **не используется**.
- `withMax(chapters …)` — коррелированный подзапрос на строку.
- `show()` отдаёт все главы без пагинации (тысячи для длинных серий).
- Комментарии: `replies` без лимита, фронт читает только первые 30 родителей (`TitlePage.tsx:25`), пагинации в UI нет.
- На странице тайтла для авторизованных грузится **вся** `/library` (+ история 100 записей) ради признака закладки.
- Кэш/сессии/rate-limit по умолчанию в MySQL (`CACHE_STORE`, `SESSION_DRIVER=database`) — каждый запрос пишет в БД.
**Исправление:** убрать `description` из списка (оставить `excerpt`), `MATCH … AGAINST`/Meilisearch для поиска, денормализовать `latest_chapter_number` в `manga_titles`, пагинация/ленивая подгрузка глав, `is_bookmarked` в ответе `show()`, Redis для кэша/сессий/лимитов, HTTP-кэш `Cache-Control` для публичных GET (`s-maxage` через Caddy).

---

### BE-10 — Нет обработки изображений
**Где:** все `->store(..., 'public')`; Dockerfile без `gd`/`imagick`.
**Что не так:** оригиналы до 15 МБ отдаются читателю как есть (мобильный трафик, медленный первый экран); нет превью обложек; **EXIF (в том числе GPS) не вычищается** — приватность авторов; нет лимита на **размеры в пикселях** (небольшой по весу PNG/WebP может декодироваться в сотни мегапикселей у читателя/в будущем в вашем процессе обработки).
**Исправление:** валидация `dimensions:max_width=6000,max_height=20000`, обработка в очереди (Intervention Image/Imagick): ресайз до 1600–2000 px по ширине, WebP/AVIF, превью обложек 3 размеров, `strip` метаданных; CDN перед `/storage`. Добавить `gd`/`imagick` в образ.

---

### INF-03 — Nginx резолвит `backend` один раз
**Где:** `deploy/nginx.conf:10` (`fastcgi_pass backend:9000;`).
**Что не так:** имя резолвится при старте nginx. При `docker compose up -d --build backend` (новый IP контейнера) nginx продолжает слать на старый адрес → **502** до рестарта nginx. Это типичный сбой при каждом обновлении.
**Исправление:**
```nginx
resolver 127.0.0.11 valid=10s ipv6=off;
set $backend backend:9000;
fastcgi_pass $backend;
```
(при переменной в `fastcgi_pass` параметры `SCRIPT_FILENAME` и т.п. сохранить явными, как сейчас), либо `upstream` + перезапуск nginx в деплой-скрипте; плюс `healthcheck` и `depends_on: condition: service_healthy`.

---

### INF-04 — Небезопасные значения по умолчанию и неполная документация деплоя
**Где:** `docker-compose.yml:21` (`SESSION_SECURE_COOKIE: ${…:-false}`), `docker-compose.yml:7` (по умолчанию `production`, а `.env.example` — `APP_ENV=local`), `README.md` («Production VPS», шаг 2: `.env.prod.example`), `.gitignore` (разрешает `!.env.prod.example`), `deploy/Caddyfile`.
**Что не так:**
- Забыли выставить переменную → сессионные cookie без флага `Secure` на проде.
- Файла `.env.prod.example` **нет в архиве**, хотя README и `.gitignore` на него ссылаются — инструкция деплоя ломается на втором шаге.
- В Caddy нет `Strict-Transport-Security`, `Content-Security-Policy`, `Permissions-Policy`; в самом nginx security-заголовков нет вообще.
**Исправление:** создать `.env.prod.example` (`APP_ENV=production`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN`, `APP_URL=https://…`), поменять дефолт на `true` в проде (`:?`-проверки). Caddy:
```caddy
header {
    Strict-Transport-Security "max-age=31536000; includeSubDomains"
    Content-Security-Policy "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'"
    Permissions-Policy "camera=(), microphone=(), geolocation=()"
}
```
(`unsafe-inline` для стилей нужен antd/CSS-in-JS — проверьте `nonce`-вариант.)

---

### INF-05 — Конфигурация PHP/Laravel для продакшена не доведена
**Где:** `backend/Dockerfile:16-25`.
**Что не так:**
- Нет `php.ini-production` → дефолтные `display_errors`, `expose_php=On`.
- opcache установлен, но не настроен (`validate_timestamps`, `memory_consumption`, JIT и т.д.).
- Не вызываются `php artisan config:cache route:cache event:cache view:cache` (`optimize`).
- Миграции — только вручную (README), нет entrypoint с ожиданием БД, `storage:link` не нужен, но нет явного `storage/framework/*`-прав на томе.
- Нет очереди/воркера и планировщика (понадобятся для BE-03, BE-10, писем).
**Исправление:** `cp $PHP_INI_DIR/php.ini-production $PHP_INI_DIR/php.ini` + `opcache.ini`; entrypoint: `php artisan migrate --force` (под флагом), `php artisan optimize`; сервисы `queue` и `scheduler` + Redis в compose.

---

### INF-06 — Воспроизводимость сборки и цепочка поставок
**Где:** `deploy/Dockerfile:4` (`npm install`), теги `composer:2`, `mysql:8.4`, `caddy:2-alpine`, `alpine:3.21`, `node:22-alpine`, `nginx:1.27-alpine`, `php:8.4-fpm-alpine`; отсутствует `.github/`.
**Исправление:** `npm ci`; закрепить образы по minor (а для критичных — по digest) и обновлять Dependabot/Renovate; `npm audit --omit=dev`, `composer audit`, `trivy image` в CI; `docker compose config` в CI.

---

### FE-02 — Админка видит только первые 30 тайтлов
**Где:** `AdminTitleController.php:22` (`paginate(30)`), `AdminPage.tsx:26,91` (берёт только `data.data`, клиентская пагинация `pageSize: 20`), `AuthorApplicationsPanel.tsx:38` (`per_page: 100`).
**Что не так:** тайтлы с 31-го (по `updated_at`) в админке недоступны; параметр `search` API не используется UI; заявок больше 100 тоже не видно. Нет отдельной очереди **глав** на модерацию — админ вынужден открывать каждый тайтл.
**Исправление:** серверная пагинация + поиск + фильтр `review_status`; страница «На модерации» (тайтлы + главы).

---

### FE-03 — Статический `message.*` в antd + React 19 **[проверить]**
**Где:** `AppShell.tsx:6,15`, `AuthPage.tsx:21`, `TitlePage.tsx:26-27`, `ChapterManager.tsx`, `AdminPage.tsx`, `AuthorPage.tsx`, `AuthorApplicationsPanel.tsx`; зависимости в `package-lock.json`: `antd 5.29.3`, `react 19.3.1`, патча `@ant-design/v5-patch-for-react-19` нет.
**Что не так:** статические методы `message/notification/Modal.*` не наследуют `ConfigProvider` (тёмная тема, токены) и в связке antd v5 + React 19 требуют совместимого патча — иначе уведомления могут не отображаться **[проверить в браузере]**.
**Исправление:** обернуть приложение в `<App>` из antd и использовать `const { message } = App.useApp()`; либо добавить `@ant-design/v5-patch-for-react-19`.

---

### FE-04 — Нет обработки истёкшей сессии/CSRF и непоследовательное получение CSRF-куки
**Где:** `api/client.ts` (нет interceptors), `AuthProvider.tsx:23-30` (`csrf()` перед каждым логином/выходом), `TitlePage.tsx:26-27` (перед мутациями), но **не** в `ChapterManager.tsx`, `AdminPage.tsx`, `AuthorPage.tsx`, `ReaderPage.tsx` (прогресс).
**Что не так:** при истёкшей сессии (`401`) UI продолжает считать пользователя вошедшим, действия падают с общим «Ошибка запроса»; при `419` (CSRF mismatch) нет автоповтора. `ProtectedRoute` для `/author` проверяет только вход, не роль.
**Исправление:**
```ts
api.interceptors.response.use(undefined, async (error) => {
  const { response, config } = error;
  if (response?.status === 419 && !config._retried) { config._retried = true; await csrf(); return api(config); }
  if (response?.status === 401) { window.dispatchEvent(new Event('auth:expired')); }
  return Promise.reject(error);
});
```
и однократная загрузка CSRF при старте приложения.

---

### LEGAL-01 — Юридические минимумы для публичного сайта
**Где:** весь проект (в футере нет ссылок; в API нет экспорта/удаления данных).
**Что не так:** нет пользовательского соглашения, политики конфиденциальности, контакта для жалоб на нарушение авторских прав (DMCA/takedown), подтверждения автором прав на загружаемые материалы (в заявке только текст), удаления аккаунта/экспорта данных (GDPR при аудитории в ЕС), Impressum (если оператор в Германии). Бренд «MangaLib» совпадает с названием существующего крупного сайта — проверьте пересечение по товарному знаку/названию.
**Исправление:** страницы ToS/Privacy/Takedown, чекбокс «подтверждаю права» при загрузке, `DELETE /auth/me` (анонимизация), экспорт данных, процесс удаления контента по жалобе (связано с BE-01). Это не юридическая консультация — согласуйте с юристом.

---

## 🟡 LOW

### FE-05 — Читалка: мелкие баги и побочные эффекты
**Где:** `ReaderPage.tsx:27-31` (прокрутка к `resume_page_number` при каждом переключении режима), `router.tsx` (нет `<ScrollRestoration />`), `main.tsx:11` (`staleTime: 15_000`), `ReaderController.php:20-32`.
- Переход «Следующая глава» при данных из кэша react-query не сбрасывает прокрутку — пользователь остаётся внизу страницы.
- Переключение «По страницам → Прокрутка» прыгает на сохранённую страницу, а не на текущую.
- `GET /chapters/{id}` **пишет** прогресс (сброс на страницу 1 при смене главы) — GET с побочным эффектом; кэширование ответа невозможно. Лучше: GET без записи, явный `POST /reader/progress`.
- Нет предзагрузки следующей страницы, нет `width/height` у `<img>` (скачки вёрстки), нет навигации стрелками/свайпами, `POST /reader/progress` без throttle.

### FE-06 — SEO отсутствует
**Где:** `frontend/index.html` (статический `<title>`), нет `sitemap.xml`, `robots.txt`, OG/JSON-LD.
**Что не так:** для публичного каталога поисковики видят пустой SPA. **Исправление:** prerender/SSG для `/title/:slug` (vite-plugin-ssg / отдельный prerender-сервис), `react-helmet-async`, динамический `sitemap.xml` из Laravel, `canonical`.

### FE-07 — Мелкие дефекты страниц
- `TitlePage.tsx:29` — любая ошибка (в т.ч. 404) показывается как «Не удалось загрузить».
- `TitlePage.tsx:25,61` — комментарии: только первая страница, нет «Показать ещё».
- `AdminPage.tsx` — единый `errorText` на три модалки: ошибка предыдущей остаётся видимой при открытии другой (кнопка «Изменить» не сбрасывает её).
- `AdminPage.tsx:72-85` — `useMemo` с зависимостями `removeTitle/reviewTitle` (меняются каждый рендер) — мемоизация бесполезна.
- `AuthorPage.tsx:36-44`, `AdminPage.tsx:16` — дублирование типов; три копии логики выбора страниц (30 файлов) и сборки `FormData`.
- Нет `ErrorBoundary`; нет a11y-проверок (alt/aria, фокус в модалках).

### SEC-04 — `url`-валидация без ограничения схем
**Где:** `AuthorApplicationController.php:26` (`'url'`), вывод `AuthorApplicationsPanel.tsx:63` (`<a href={value}>`).
**Что не так:** правило `url` без параметров допускает много не-HTTP схем (зависит от версии Laravel **[проверить]**); значение попадает в `href` админского интерфейса.
**Исправление:** `'url:http,https'`; на фронте дополнительно проверять `new URL(v).protocol`. (`rel="noreferrer"` уже стоит — хорошо.)

### SEC-05 — Hardening
- `bootstrap/app.php:17` — `trustProxies(at: '*')`. За Caddy это допустимо (Caddy перезаписывает `X-Forwarded-*`), но в dev (прямой доступ к nginx) клиент может подделать `X-Forwarded-For` и обойти IP-throttle. Ограничьте подсетью Docker-сети.
- `MangaTitle.php:11` — в `$fillable` входят привилегированные поля (`owner_user_id`, `is_published`, `review_status`, `view_count`, `reviewed_by`…). Сейчас контроллеры задают их явно — безопасно, но любой будущий `->create($request->all())` станет дырой. Сузить `$fillable`, использовать DTO/FormRequest `validated()`.
- `CreateAdmin.php:21-26` — для существующего email молча **перезаписывает пароль и имя**; в неинтерактивном режиме `secret()` вернёт `null` (команда корректно упадёт, но без понятной подсказки). Добавить подтверждение и отдельную команду для сброса.
- `AuthController.php` — нет `max` у пароля на логине; `remember` включён без политики срока.
- `routes/web.php`, `routes/console.php` — остатки скелета (`/_backend-health`, `manga:about`); nginx их не маршрутизирует — удалить.

### SEC-06 — Нет базовых аккаунтных функций
Сброс и смена пароля, смена email, удаление аккаунта, 2FA (минимум для `admin`), журнал аудита действий администраторов (кто одобрил/удалил/снял), блокировка пользователей, управление ролями (снять роль автора) — **эндпоинтов нет**; роль можно только повысить.

### BE-11 — Maintainability backend
- `AuthorTitleController` и `AdminTitleController` содержат почти идентичные `validateTitle()`, `syncGenres()`, `uniqueSlug()`, формирование ответа (~250 строк дублирования); то же для глав.
- Нет FormRequest, Policy/Gate, API Resources, сервисного слоя; авторизация — разбросанные `abort_unless`.
- Разные форматы ответов: `{data}`, «сырой» пагинатор, `{bookmarks, history}`, а у `POST /admin/titles` возвращается **целая модель** (включая служебные поля).
- Смешаны русские и английские тексты ошибок (нет i18n).
- Константы-перечисления (`'ongoing'`, `'author'`, `'pending'`…) строками в коде; `enum` в MySQL для `status/content_type/age_rating` — миграции при добавлении значений болезненны (лучше строки + PHP Enum/`Rule::enum`).
**Исправление:** `app/Policies/MangaTitlePolicy`, `app/Http/Requests/*`, `app/Http/Resources/*`, `app/Actions/*` (PublishChapter, ReviewTitle…), PHP-enum для статусов/ролей; Larastan level 6+ и Pint.

### BE-12 — Пробелы в рабочем процессе автора/админа
- Нельзя удалить, заменить или переупорядочить **отдельную** страницу главы и отредактировать главу автору (`AuthorChapterController` — только `store/uploadPages/destroy`).
- Автор создаёт неограниченное число тайтлов и **глобальных жанров** (`syncGenres` → `firstOrCreate`, `AuthorTitleController.php:144`) — мусор в справочнике; нужен whitelist/модерация жанров.
- Нет квот на количество черновиков/объём хранилища на автора; отклонённый кандидат может повторять заявки (throttle только 3/час).
- Админ-публикация через `update()` не требует обложки, а `review()` — требует (`AdminTitleController.php:135` vs `:101-108`) — разная валидация одного и того же действия.
- Нет управления жанрами/пользователями/комментариями в админке.

### INF-07 — Эксплуатация
- Нет `healthcheck` у `backend` и `nginx` (есть только у `db`), нет `depends_on: service_healthy` для nginx → backend.
- Логи Docker без ротации (`json-file` по умолчанию растёт бесконечно) → заполнение диска VPS.
- Нет лимитов ресурсов (`mem_limit`, `cpus`), нет `read_only`/`cap_drop`/`no-new-privileges` для nginx/caddy.
- `scripts/backup.sh:7` — `set -a; source .env` исполняет `.env` как shell: пароль со `$`, пробелом, `#`, `&`, `(` ломает скрипт или исполняет код. Читайте переменные безопасным парсером (`grep`/`dotenv`) либо `docker compose config`.
- Бэкап: пароль root MySQL в аргументах `mysqldump` внутри контейнера (виден в `ps` контейнера), хранится на том же VPS, не шифруется, нет ротации и расписания (cron/systemd timer), нет автоматической проверки восстановления.
- Нет мониторинга/алертов (Uptime Kuma, Sentry, Prometheus).

### INF-08 — Nginx: кеш и заголовки
**Где:** `deploy/nginx.conf`.
- `location /` без `Cache-Control` для `/assets/*` (хэшированные файлы Vite нужно кешировать `immutable` на год, `index.html` — `no-cache`).
- `location /storage/` одновременно `expires 7d` и `add_header Cache-Control "public"`; при снятии тайтла с публикации картинки остаются в кэшах клиентов/CDN.
- `add_header` в location отключает наследование заголовков сервера; в dev-режиме (без Caddy) защитных заголовков нет вообще.
- Нет `gzip`/`brotli` для статики на уровне nginx (в проде сжимает Caddy).

### FE-08 — Качество TypeScript
`error: any` (`ChapterManager.tsx:38,43,52`); приведения `title as AdminTitle`, `title as ChapterTitle`; `view_count?` необязательное поле в общем типе; нет ESLint/Prettier; `tsc -b` в сборке подтверждает только компиляцию — на момент аудита не запускался (нет npm-реестра).

---

# 5. План исправлений

## Фаза 0 — «Сделать репозиторий настоящим» (1–2 дня, блокер)
1. Сгенерировать Laravel локально, закоммитить полный каркас + `composer.lock` (ARCH-01). Перенести текущие `app/`, `routes/`, `migrations/`, `bootstrap/app.php`.
2. Запустить `docker compose build` и README **с нуля** на чистой машине; исправить сборку (INF-02).
3. Добавить `.env.prod.example`, `SESSION_SECURE_COOKIE=true` (INF-04).
4. Минимальный CI: build + `tsc -b` + `phpunit` (пока пустой) + `composer/npm audit` (INF-06).

## Фаза 1 — Безопасность и стабильность (неделя 1–2, P0)
1. Nginx/PHP лимиты тела, отдельный пул загрузок, `limit_req` (INF-01).
2. Загрузки на фронте: `timeout: 0`, прогресс, партии 5–10 файлов (FE-01); серверные блокировки страниц/номеров (BE-05).
3. Модерация комментариев + удаление + жалобы + верификация email (BE-01, SEC-01).
4. Исправить понижение админа и гонки заявок (SEC-02).
5. «Свежие обновления» через `last_chapter_published_at` (BE-02); `view_count` через кэш/Redis (BE-03); формат номера главы (BE-08).
6. Фильтр `/library` по публикации (BE-07); возраст-гейт для 18+ (SEC-03).
7. nginx `resolver`, healthchecks, ротация логов (INF-03, INF-07).
8. Заголовки безопасности: HSTS, CSP, Permissions-Policy (INF-04).

## Фаза 2 — Качество и масштабирование (недели 3–5)
1. Тесты: матрица доступа, загрузки, workflow публикации (ARCH-02) — **до** рефакторинга.
2. Рефакторинг: FormRequest/Policy/Resource/Actions, общий код Author/Admin (BE-11).
3. Redis (кэш/сессии/лимиты/очереди), воркер и scheduler; `artisan optimize`, `php.ini-production` (INF-05, BE-09).
4. Пайплайн изображений (ресайз, WebP, EXIF, лимит пикселей, превью) (BE-10).
5. Админка: серверная пагинация, поиск, очередь модерации глав (FE-02); работа с отдельными страницами глав (BE-12).
6. Файловые операции после коммита + команда чистки сирот (BE-06).
7. Интерсепторы axios (401/419), `App.useApp()` для сообщений (FE-03, FE-04).

## Фаза 3 — Продукт и юридическое (месяц 2+)
1. Ревизии правок автора вместо снятия с публикации; slug-история/редиректы; уведомления (BE-04).
2. SEO: prerender/SSG, sitemap, мета-теги (FE-06).
3. Юридические страницы, DMCA-процесс, удаление/экспорт данных (LEGAL-01).
4. Объектное хранилище S3 + CDN, presigned-загрузка (INF-01).
5. Мониторинг: Sentry, uptime, метрики; автоматические бэкапы off-site + тест восстановления (INF-07).
6. 2FA для админов, журнал аудита, блокировка пользователей (SEC-06).

---

# 6. Быстрые победы (≤ 1 часа каждая)

| Что | Где |
|---|---|
| `client_max_body_size 2m` по умолчанию, 100m — только на маршрутах загрузки | `deploy/nginx.conf` |
| `timeout: 0` + `onUploadProgress` для загрузок | `frontend/src/api/client.ts`, `ChapterManager.tsx` |
| `npm install` → `npm ci` | `deploy/Dockerfile:4` |
| `SESSION_SECURE_COOKIE` по умолчанию `true` | `docker-compose.yml:21` |
| `'url:http,https'` | `AuthorApplicationController.php:26` |
| `->where('role','user')` при одобрении заявки | `AdminAuthorApplicationController.php:58` |
| Фильтр `is_published` в закладках/истории | `LibraryController.php:14-15` |
| Форматирование номера главы (accessor) | `MangaChapter.php` |
| Убрать `description` из списка тайтлов | `MangaTitleController.php:45` |
| `resolver 127.0.0.11` для upstream | `deploy/nginx.conf` |
| Ротация логов в compose | `docker-compose.yml` (`logging: driver: json-file, options: {max-size: 10m, max-file: "3"}`) |
| Удалить мусорные `routes/web.php`/`console.php` | `backend/routes/` |

---

# 7. Чек-лист ручной проверки после исправлений

**Авторизация (каждый пункт — по ролям guest/user/author-владелец/author-чужой/admin):**
- [ ] `GET /api/titles/{slug}` черновика → 404 для всех, кроме владельца/админа (через отдельный эндпоинт).
- [ ] `GET /api/chapters/{id}` неопубликованной главы/тайтла → 404.
- [ ] Автор A не может `POST/DELETE` по `/author/titles/{B}` и `/author/chapters/{B}/pages`.
- [ ] Обычный пользователь → `/admin/*` и `/author/*` → 403.
- [ ] Одобрение заявки не меняет роль `admin`.

**Загрузка:**
- [ ] Файл > 15 МБ, `.svg`, `.php`, переименованный `.jpg` с HTML внутри, 31 файл, 0 байт.
- [ ] Обрыв сети посередине партии → нет дублей/сирот; повтор партии идемпотентен.
- [ ] Две параллельные загрузки в одну главу → корректные `page_number`.
- [ ] Загрузка 500 МБ анонимом на `/api/auth/login` → 413 за < 1 с.

**Сессии/CSRF:**
- [ ] Истёкшая сессия → UI выходит из аккаунта, а не показывает «Ошибка запроса».
- [ ] `SESSION_SECURE_COOKIE` реально ставит `Secure` на проде (DevTools → Application → Cookies).
- [ ] Выход инвалидирует сессию на сервере (повтор `/auth/me` → 401).

**Деплой:**
- [ ] `docker compose up --build` с нуля → `migrate` → `manga:admin-create` → вход.
- [ ] Пересоздание `backend` не даёт 502 (INF-03).
- [ ] Восстановление БД и `manga_uploads` из бэкапа на чистой машине.

---

# 8. Инструменты для автоматизации

```bash
# PHP
composer validate --strict && composer audit
vendor/bin/pint --test
vendor/bin/phpstan analyse --level=6        # Larastan
php artisan test --parallel

# Frontend
npm ci && npx tsc -b && npx eslint . && npx vitest run
npm audit --omit=dev

# Docker / инфраструктура
hadolint backend/Dockerfile deploy/Dockerfile
trivy image <image>        # и trivy fs .
docker compose config -q

# Динамический скан (на staging!)
docker run --rm -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t https://staging.example.com
```

---

*Аудит выполнен по состоянию архива от 2026-10-25. Статический анализ не заменяет нагрузочное и интеграционное тестирование; пункты с пометкой **[проверить]** требуют подтверждения запуском.*
