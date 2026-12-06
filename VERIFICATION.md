# Проверка проекта MangaLib

## Последний подтверждённый CI

**Статус: все проверки пройдены.**

- Ветка: `debug-and-fix`
- Проверенный commit: `9e607a229c0535dbce50e73e1b76306819afdb68`
- GitHub Actions run: [MangaLib CI #90](https://github.com/personnesman-svg/MangaLib/actions/runs/47672915042)
- Дата завершения: 6 декабря 2026 года
- Итог: `success`

### Backend checks — success

Workflow запускает PHP 8.4 и MySQL 8.4 и выполняет:

- `composer validate --strict`;
- `composer install` по зафиксированному `backend/composer.lock`;
- `composer audit`;
- полный набор Laravel Feature/Unit tests через `php artisan test`;
- построение списка API-маршрутов;
- `migrate:fresh --seed --force` и `migrate:status` на MySQL 8.4.

### Frontend checks — success

Workflow использует Node.js 22 и выполняет:

- `npm ci` по `frontend/package-lock.json`;
- `npx tsc -b`;
- production-сборку `npm run build`;
- `npm audit --omit=dev`.

### Docker configuration and image build — success

После backend/frontend checks workflow выполняет:

- `docker compose config -q` для локального окружения;
- проверку production Compose overlay;
- сборку всех Docker images без кэша;
- запуск локального Compose stack;
- HTTP smoke-test `/api/health` через Nginx на `http://127.0.0.1:8080`;
- остановку и очистку тестового Compose stack.

В частности, проверенный Docker build включает каталог `backend/resources/views`, который Laravel ожидает при выполнении `php artisan optimize`, даже если приложение не использует Blade-шаблоны.

## Что этот CI не заменяет

Успешный CI подтверждает автоматические сборки, тесты, миграции и запуск локального Docker stack. Он сам по себе не подтверждает:

- визуальную и функциональную проверку всех сценариев в реальном браузере на разных устройствах;
- production-деплой с настоящим DNS, TLS-сертификатами и секретами окружения;
- восстановление резервной копии на отдельном чистом окружении;
- нагрузочную проверку при большом количестве одновременных читателей и загрузок.

Перед публичным запуском отдельно проверь production-доступы, регистрацию/вход и session cookies по HTTPS, загрузку крупных глав, модерацию, права владельца, возрастной gate 18+ и восстановление БД вместе с каталогом изображений.

## История

Старые статические проверки и ограничения из ранних этапов проекта сохранены в `docs/STAGE1_VALIDATION.md` и `proj_info/MangaLib_Audit.md`. Это архивные отчёты, а не описание текущего состояния. Для актуального результата ориентируйся на указанный GitHub Actions run и последующие workflow-запуски.
