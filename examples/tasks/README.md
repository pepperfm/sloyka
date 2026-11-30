# Tasks — локальный PHP-first пример M2/M3

PHP ^8.5, Composer, Bun 1.4.5, Vue 3, Nuxt UI, Inertia 3 и Vite. PHP владеет маршрутами, данными, валидацией и сессией; Vue получает типизированные данные из PageMap, а href/action строит через generated named route helper. Нет Vue Router instance, Nuxt/Nitro server, auth/DB и SSR.

## Установка и development

Из каталога `examples/tasks`:

```bash
composer install
php bin/types-generate --check
bun install --frozen-lockfile
mkdir -p storage/sessions
chmod 700 storage/sessions
```

Два отдельных терминала:

```bash
bun run dev
```

```bash
TASKS_VITE_ORIGIN=http://127.0.0.1:45173 php -S 127.0.0.1:45174 -t public router.php
```

Открыть http://127.0.0.1:45174/tasks. Vite использует только loopback и strict port; CORS ограничен origin PHP. Vite fs allow ограничен src/node_modules, приватные PHP/storage/vendor и symlink aliases запрещены. Не использовать этот CLI server в production. Router пропускает только реальные статические assets под `public/build/assets`; Host проверяется тем же HostPolicy, что и у HTTP kernel; остальные запросы направляются в PHP kernel.

## Typed contracts

PHP `IndexProps`, `ShowProps`, `TaskData` и wire shape `CreateTaskInput` экспортируются по явному `type-exports.php`. После изменения декларации запустить `php bin/types-generate`, затем build/typecheck. `--check` только проверяет committed output. Валидация raw input и CSRF остаются серверными. [Профиль M3](../../docs/m3-types.md).

## Production-like build

```bash
php bin/types-generate --check
bun run build
bun run typecheck
php -S 127.0.0.1:45174 -t public router.php
```

Перед этим остановить Vite и PHP dev server, не задавать `TASKS_VITE_ORIGIN`. Проверка типов следует после build: Nuxt UI генерирует декларации. Vite не копирует PHP public directory. PHP читает `public/build/.vite/manifest.json`, JS runtime для HTTP не нужен. Build, декларации Nuxt UI, vendor, node_modules и session storage не коммитятся; три `src/generated/*.ts` коммитятся. Для prebuilt runtime использовать отдельную установку `composer install --no-dev` с локальными package paths и сохранить только runtime PHP, vendor и public assets. Не переносить dev vendor, CLI, export selection, TS или node_modules. Это проверенный cli-server deployment fixture, не готовая инструкция PHP-FPM/Nginx.

## HTTP contract

GET /tasks выдаёт token в props.csrf, POST /tasks принимает X-CSRF-Token и JSON object либо URL-encoded body. В title до 200 Unicode codepoints после trim; остальные поля игнорируются. Invalid field → 303 /tasks, JSON syntax/type → 400, unsupported media → 415, CSRF → 403. Native session files хранятся вне public (0700); TASKS_SESSION_DIR позволяет указать отдельный каталог. Demo state не является долговременным хранилищем. Native files не дают транзакционного rollback при ошибке записи; safe 500, отсутствие cookie и cleanup гарантируются в проверенном сценарии.

## Проверки

```bash
PLAYWRIGHT_BROWSERS_PATH="$PWD/.cache/playwright" bun x playwright install chromium
bash verify-browser.sh
```

Runner создаёт временную копию исходников, ставит Composer/Bun из lockfiles, выполняет build/typecheck/audit, production Chromium без Vite, затем HMR и негативные проверки приватных файлов на временной копии. Playwright проверяет принадлежность session directory runner-owned copy; тест сброса удаляет только файл своей сессии. Можно указать абсолютный PLAYWRIGHT_BROWSERS_PATH для уже установленного совместимого браузера. Недоступный браузер/registry и занятые порты являются блокерами, не skip. Root: composer test, composer analyse, composer style:check и python3 tooling/verify-m1.py (включает server-only tasks consumer и native lifecycle). Полный M2 gate из корня: python3 tooling/verify-m2.py. Отдельная команда bash verify-browser.sh делегирует M2 consumer/browser стадии этому же verifier, без повторного M1. Runner дополнительно проверяет Frontend-only graph, PHP-only prebuilt runtime без JS toolchain, обязательные имена и результаты браузерных тестов, подмену каталога сессий и намеренный failed assertion/cleanup. SIGINT/SIGTERM и timeout завершают управляемые process groups; cleanup также проверяется при отмене во время запуска. [Рабочий API M2](../../docs/m2-runtime.md).

Полный strict M3 из корня: `python3 -B tooling/verify-m3.py`. Обязательны те же браузерные prerequisites. Проверяет независимые dev/no-dev установки, committed TS, реальные Vue/JSON contracts, мутации и весь M2; locks и generated artifacts исходного проекта неизменны.
