# Tasks current regression consumer (Sloyka 0.2)

Independent test consumer adapted from the immutable Profile A2 example at examples/tasks. Not a starter or a historical evaluation replay.

# Tasks — PostgreSQL PHP-first пример M4

PHP ^8.5, Composer, Bun 1.4.5, Vue 3, Nuxt UI, Inertia 3 и Vite. PHP владеет маршрутами, данными, валидацией и сессией; Vue получает типизированные данные из PageMap, а href/action строит через generated named route helper. Нет Vue Router instance, Nuxt/Nitro server, auth и SSR. PostgreSQL — единственное хранилище задач; сессия хранит только CSRF и flash errors.

## Установка и development

Из каталога `examples/tasks-current`. Требуется PostgreSQL и ext-pdo_pgsql. Подготовить отдельную БД и роли owner/runtime (не использовать credentials чужих проектов), схему `task_migrations` с доступом только owner. Настроить явные переменные окружения TASKS_DB_NAME, TASKS_DB_USER, TASKS_DB_PASSWORD, TASKS_DB_PORT, ровно одну из TASKS_DB_HOST / TASKS_DB_SOCKET. Никаких default credentials.

После `composer install` в отдельном CLI-процессе с owner credentials выполнить `php bin/migrate migrations:sync-metadata-storage --no-interaction` и `php bin/migrate migrations:migrate latest --no-interaction`. Для HTTP использовать runtime role с DML и sequence privileges, без доступа к migration metadata. Seed/reset только в owned research runner. См. [DatabaseModule](../../docs/m4-database.md).

Команды разработки:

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

Перед этим остановить Vite и PHP dev server, не задавать `TASKS_VITE_ORIGIN`. Проверка типов следует после build: Nuxt UI генерирует декларации. Vite не копирует PHP public directory. PHP читает `public/build/.vite/manifest.json`, JS runtime для HTTP не нужен. Build, декларации Nuxt UI, vendor, node_modules и session storage не коммитятся; три `src/generated/*.ts` коммитятся. Для prebuilt runtime использовать отдельную установку `composer install --no-dev` с локальными package paths и сохранить только runtime PHP, vendor и public assets. Не переносить dev vendor, CLI, migrations, env-файлы, export selection, TS или node_modules. Из config переносить только runtime PHP factory `config/database.php` без секретов; runtime получает credentials через окружение. DB должна быть заранее мигрирована. Это проверенный cli-server deployment fixture, не готовая инструкция PHP-FPM/Nginx.

## HTTP contract

GET /tasks и GET /tasks/{id} выдают token в props.csrf. Одна явно общая scope `tasks.mutations` для POST /tasks и POST /tasks/{id}/complete. Token остаётся привязан к session; маскированные значения могут различаться между страницами. Show получает csrf всегда (единый PageMap), в том числе когда задача уже завершена и кнопки нет.

Создание принимает JSON object или URL-encoded body. Title — строка валидного UTF-8 без NUL, 1–120 Unicode code points после trim только Unicode White_Space; остальные поля игнорируются. Invalid field → 303 /tasks с flash error, malformed JSON → 400, unsupported media → 415, CSRF → 403. Завершение — atomic UPDATE, повтор безопасен (тот же completed=true и redirect 303 на карточку). GET не мутирует. ID positive canonical decimal до 9007199254740991; app middleware до int conversion возвращает 404 и для PHP overflow, без изменения framework routing. Missing → 404. Публичный created_at — ISO 8601 UTC до секунд.

Native session files хранятся вне public (0700); TASKS_SESSION_DIR позволяет указать отдельный каталог. Все сессии видят одну БД, flash/CSRF изолированы. Ошибка БД или отсутствующая schema → safe 500, никакого auto-create; request graph закрывает native Connection в finally до session commit. Автоматический rollback незавершённых транзакций не откатывает уже committed DB write; нет общей распределённой транзакции с session storage.

## Проверки

```bash
PLAYWRIGHT_BROWSERS_PATH="$PWD/.cache/playwright" bun x playwright install chromium
bash verify-browser.sh
```

Runner создаёт временную копию исходников и собственные PostgreSQL clusters с private Unix socket, ставит Composer/Bun из lockfiles, выполняет build/typecheck/audit, production Chromium без Vite, затем HMR и негативные проверки приватных файлов. Каждый браузерный сценарий получает отдельную пустую БД, профиль A проверяется с 20 fixtures. Не требуется и не меняется глобальная PostgreSQL. Playwright проверяет принадлежность session directory runner-owned copy; тест сброса удаляет только файл своей сессии. Можно указать абсолютный PLAYWRIGHT_BROWSERS_PATH для уже установленного совместимого браузера. Недоступный браузер/registry и занятые порты являются блокерами, не skip. Root: composer test, composer analyse, composer style:check и python3 tooling/verify-m1.py (включает server-only tasks consumer и native lifecycle). Полный M2 gate из корня: python3 tooling/verify-m2.py. Отдельная команда bash verify-browser.sh делегирует M2 consumer/browser стадии этому же verifier, без повторного M1. Runner дополнительно проверяет Frontend-only graph, PHP-only prebuilt runtime без JS toolchain, обязательные имена и результаты браузерных тестов, подмену каталога сессий и намеренный failed assertion/cleanup. SIGINT/SIGTERM и timeout завершают управляемые process groups; cleanup также проверяется при отмене во время запуска. [Рабочий API M2](../../docs/m2-runtime.md).

Исторический strict M3 (immutable archived baseline) из корня: `python3 -B tooling/verify-m3.py`. Обязательны те же браузерные prerequisites. Проверяет независимые dev/no-dev установки, committed TS, реальные Vue/JSON contracts, мутации и весь M2; locks и generated artifacts исходного проекта неизменны.

Текущий strict M4: `python3 -B tooling/verify-m4.py`. Для полного profile A см. [спецификацию](../../research/profile-a/spec.md) и [A2 evidence](../../research/profile-a/framework-a2.md).

Проверки ownership не зависят от Python assert/-O. Prebuilt HTTP использует ту же owned DB, которую подготовил migration CLI до установки runtime-only vendor; каждый браузерный сценарий проверяет фактическую identity перед запуском.
