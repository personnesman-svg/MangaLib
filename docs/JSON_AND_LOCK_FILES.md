# JSON-файлы и lock-файл проекта

В JSON-комментарии добавлять нельзя: `//` и `/* ... */` не являются частью стандартного JSON. Поэтому эти файлы оставлены без комментариев; назначение и ключевые настройки перечислены здесь.

| Файл | Назначение | Что важно понимать |
|---|---|---|
| [`frontend/package.json`](../frontend/package.json) | Манифест frontend: зависимости, dev/build scripts и версии пакетов верхнего уровня. | Это источник объявления используемых npm-пакетов и команд Vite/TypeScript. |
| [`frontend/package-lock.json`](../frontend/package-lock.json) | Полное зафиксированное дерево npm-зависимостей, включая транзитивные пакеты и точные версии. | Используется командой `npm ci`; его нельзя вручную редактировать или удалять для «починки» установки. |
| [`frontend/tsconfig.json`](../frontend/tsconfig.json) | Корневой TypeScript project config. | Связывает отдельные конфигурации приложения и Node/Vite. |
| [`frontend/tsconfig.app.json`](../frontend/tsconfig.app.json) | Проверка TypeScript-кода браузерного приложения. | Включает строгую проверку типов и параметры JSX/module resolution. |
| [`frontend/tsconfig.node.json`](../frontend/tsconfig.node.json) | Проверка TypeScript-конфигурации сборки, включая `vite.config.ts`. | Описывает окружение Node, а не браузер. |

В переданном архиве нет `composer.json` и `composer.lock`: backend Dockerfile создаёт Laravel-каркас при сборке, поэтому Composer manifest/lock для backend отсутствуют. Это соответствует находке `ARCH-01`.
