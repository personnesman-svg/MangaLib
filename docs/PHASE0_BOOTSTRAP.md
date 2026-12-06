# Историческая заметка: генерация lock-файлов

> **Статус: первоначальная настройка завершена.** Этот документ сохранён как история bootstrap-этапа. В актуальной ветке debug-and-fix уже находятся backend/composer.json, backend/composer.lock, frontend/package.json и frontend/package-lock.json. Старые инструкции ниже о том, что Laravel-каркас или Composer lock отсутствуют, больше не актуальны.

## Текущее состояние

- Полный Laravel-проект и Composer-манифест находятся в backend/.
- PHP-зависимости зафиксированы в backend/composer.lock; Docker устанавливает их через composer install, а не генерирует новый Laravel skeleton.
- Frontend-зависимости зафиксированы в frontend/package-lock.json; CI и Docker используют npm ci.
- Workflow Resolve Composer Lock — это инструмент сопровождения зависимостей, а не обязательный шаг первичного запуска сайта.

## Когда обновлять lock-файлы

При намеренном добавлении/обновлении зависимости измени соответствующий манифест, запусти workflow Resolve Composer Lock на ветке debug-and-fix или выполни штатные команды локально:

```bash
# PHP: версии разрешаются под платформу проекта (PHP 8.4).
cd backend
composer update --no-install --no-scripts --no-interaction --prefer-dist
composer validate --strict
composer audit

# npm: обновляй lock только вместе с осознанным изменением package.json.
cd ../frontend
npm install --package-lock-only --no-audit --no-fund
npm ci
npx tsc -b
npm run build
npm audit --omit=dev
```

Всегда проверяй diff lock-файлов. Не редактируй их вручную и не удаляй ради устранения ошибки установки.

## Полная проверка проекта

Команды локальной проверки и архитектурный контекст описаны в README.md, AGENTS.md и PROJECT_GUIDE.md. Фактический результат CI смотри в GitHub Actions, а не в старых отчётах bootstrap-этапа.
