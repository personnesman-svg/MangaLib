# Фаза 0 — запуск генерации Composer lock

## Почему нужен отдельный шаг

`composer.lock` нельзя корректно составить вручную: Composer должен разрешить ограничения версий, транзитивные зависимости и платформу PHP 8.4. Репозиторий не содержит старого lock-файла, а рабочая среда без Composer и доступа к Packagist.

## Сгенерировать lock через GitHub Actions

1. Открой вкладку **Actions** репозитория.
2. Выбери workflow **Resolve Composer Lock**.
3. Нажми **Run workflow**, выбери ветку `debug-and-fix` и подтверди запуск.
4. Workflow выполнит `composer update --no-install --no-scripts`, проверит `composer validate --strict` и отдельным коммитом добавит `backend/composer.lock`.
5. Проверь, что коммит `build(ARCH-01): commit Composer lock file` появился в истории ветки.
6. После этого вручную запусти workflow **MangaLib CI**.

Workflow использует GitHub Actions runner с PHP 8.4 и Composer 2. Он не устанавливает пакеты в production-образ и не записывает секреты.

## Альтернатива — локально

В окружении с PHP 8.4, Composer 2 и доступом к Packagist:

```bash
cd backend
composer update --no-install --no-scripts --no-interaction --prefer-dist
composer validate --strict
composer audit
```

После генерации закоммить `backend/composer.lock` сообщением `build(ARCH-01): commit Composer lock file`.

## Сборка и проверки после появления lock

```bash
# В корне проекта
cp .env.example .env
docker compose config -q
docker compose build --no-cache

# Backend
cd backend
composer validate --strict
composer audit
composer install --no-interaction
php artisan test
cd ..

# Frontend
cd frontend
npm ci
npx tsc -b
npm run build
npm audit --omit=dev
```
