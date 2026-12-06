# JSON-файлы и lock-файлы проекта

В JSON нельзя добавлять комментарии: // и /* ... */ не входят в стандартный синтаксис. Lock-файлы генерируются менеджерами зависимостей — не редактируй их вручную.

| Файл | Назначение | Что важно понимать |
|---|---|---|
| [backend/composer.json](../backend/composer.json) | Манифест PHP-зависимостей Laravel-приложения и Composer-скриптов. | Меняй ограничения зависимостей осознанно; после этого обновляй lock-файл штатной командой Composer. |
| [backend/composer.lock](../backend/composer.lock) | Зафиксированное дерево PHP-зависимостей, включая транзитивные пакеты и точные версии. | Коммитится в Git и используется в Docker build/CI через composer install; вручную не редактировать. |
| [frontend/package.json](../frontend/package.json) | Манифест npm-зависимостей и команд dev/build/typecheck. | Источник зависимостей верхнего уровня и скриптов Vite/TypeScript. |
| [frontend/package-lock.json](../frontend/package-lock.json) | Полное зафиксированное дерево npm-зависимостей. | Используется командой npm ci; не удаляй и не правь вручную для «починки» установки. |
| [frontend/tsconfig.json](../frontend/tsconfig.json) | Корневая конфигурация TypeScript-проектов. | Объединяет браузерную и Node/Vite конфигурации. |
| [frontend/tsconfig.app.json](../frontend/tsconfig.app.json) | Проверка TypeScript-кода браузерного приложения. | Содержит строгие настройки типов и JSX/module resolution. |
| [frontend/tsconfig.node.json](../frontend/tsconfig.node.json) | Проверка TypeScript-конфигурации сборки, включая vite.config.ts. | Описывает Node-окружение, а не браузер. |

## Обновление lock-файлов

Для согласованного обновления зависимостей существует workflow [Resolve Composer Lock](../.github/workflows/resolve-composer-lock.yml). Он запускается после изменения манифестов в debug-and-fix или вручную, обновляет Composer/npm lock-файлы, проверяет их и коммитит результат. После изменения зависимостей проверь diff lock-файла и результат workflow; не запускай этот процесс без необходимости.
