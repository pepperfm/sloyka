# Sloyka 🥐

Экспериментальный модульный PHP-first фреймворк: явная композиция приложения, серверные маршруты и нативные типы HTTP. Vue и Nuxt UI работают как опциональный frontend, а не обязательные зависимости ядра.

**Статус:** M1 Core/HTTP завершён 29.11.2026: 16/16 задач, review и strict verify PASS. M2 завершён 30.11.2026: 20/20, final review и strict verify PASS (PHP 8.6.0; style-check PHP 8.5.13). M3 завершён 30.11.2026: 16/16, final review без блокеров, strict verify PASS. M4: 20/20 задач реализованы, две независимые strict-проверки PASS 30.11.2026; M4 закрыт. M4.2: 20/20, техническая приёмка PASS 01.12.2026 (14/14 mandatory gates, acd06da). Milestone A: NARROW (30.11.2026), 01.12.2026 пересмотрен: продолжение M5–M7 одобрено для персонального использования автором; ORM исключён. Экспериментальный проект, исходники открыты для просмотра; не production-ready. Экспериментальные split-пакеты опубликованы на Packagist. Версия 0.2.0 меняет корневой PHP namespace на Sloyka; обратных aliases нет. Стабильный API не заявлен. Собственный код распространяется по [MIT](LICENSE); для upstream fixtures см. [Third-party notices](THIRD_PARTY_NOTICES.md).

## Что уже работает

- **Core:** модульные декларации, зависимости, provenance и явные overrides, PHP-DI, read-only snapshot.
- **HTTP:** Symfony Request/Response, around middleware, безопасные ошибки и SAPI entrypoint.
- **Routing:** именованные GET/POST маршруты, HEAD fallback, constraints, constructor DI, строгие аргументы и URL generation.
- **Minimal HTTP:** самостоятельный Composer-проект без БД, frontend и dev-зависимостей.

- **Frontend/Session:** optional Inertia page renderer, Vite assets, native files session/CSRF, Vue/Nuxt UI tasks example.
- **Database:** опциональный native Doctrine DBAL Connection с явным lifecycle, PostgreSQL и Doctrine Migrations (dev/CLI); Tasks сохраняет данные между запросами и перезапусками.
- **Types:** явные PHP DTO, generated PageMap и named routes. Старый Tasks использует dev-only генератор; в новом Vue starter команда доступна и после --no-dev, но HTTP не запускает генерацию.

## Новые приложения

Локально проверенный [installer](sloyka-installer/README.md) создаёт чистые HTTP/Vue starters (PHP ^8.6), с App → app/, bootstrap/app.php и routes/web.php; Vue — resources/js, явный PageRegistry и пустые миграции. Welcome работает без живой БД. [Создание приложения](docs/new-project.md) · [Архитектура приложения](docs/application-architecture.md) · [Developer handbook](docs/developer-guide.md). [HTTP starter](sloyka-installer/templates/http/README.md) · [Vue starter](sloyka-installer/templates/vue/README.md).

Установка актуального installer и создание приложения:

~~~sh
composer global require pepperfm/sloyka-installer:^0.2
sloyka new dashboard --preset vue --yes --no-interaction
cd dashboard
php bake dev
~~~

Откройте http://127.0.0.1:45174/. Для HTTP используйте --preset http и php bake serve (порт 8000). Vue требует Bun и ext-pdo_pgsql, но не работающий сервер PostgreSQL. Низкоуровневые пакеты поддерживают PHP ^8.5; CLI и новые starters требуют ^8.6. Это локальный dev workflow с пакетами из Packagist.

## Минимальный HTTP пример

PHP ^8.5, Composer 2.11.1 (проверенные версии окружения: PHP 8.5.13, macOS arm64). Пример использует локальные пакеты из этого репозитория.

```sh
cd examples/minimal-http
composer install --no-dev
php -S 127.0.0.1:8080 -t public public/index.php
```

```sh
curl -i http://127.0.0.1:8080/health
curl -i 'http://127.0.0.1:8080/hello/Ada%20Lovelace'
```

Второй запрос проходит через контроллер с constructor DI и route middleware, возвращает JSON с именованным URL и заголовком X-Example.

Декларация из рабочего `routes.php`:

```php
$router->get('/hello/{name}', [GreetingController::class, 'show'])
    ->name('hello')
    ->middleware(ResponseHeader::class);
```

Полные импорты, bootstrap и приложение: [examples/minimal-http](examples/minimal-http/README.md).

## Vue/Nuxt UI example

[examples/tasks-current](examples/tasks-current/README.md) — актуальный regression consumer для Sloyka 0.2, PHP routes/pages, native session, CSRF, серверная валидация, Inertia form и SPA navigation. PostgreSQL хранит задачи, сессия только flash/CSRF. Development: Bun + Vite и PHP CLI; production-like build: PHP обслуживает prebuilt assets без Vite. [examples/tasks](examples/tasks/README.md) — неизменяемый исторический Profile A2; его следует запускать на историческом snapshot, не с текущими пакетами.

## Проверка

Для локальной разработки на PHP 8.6 используйте `make` (список команд), `make install`, `make lint` (только проверка), `make style` (автоисправление), `make stan`, `make test` и `make check`. Фильтр тестов: `make test TEST_ARGS="--filter=Example"`. Нужен Pun в PATH. Makefile вызывает те же локальные инструменты, что и Composer scripts; vendor и frozen sources не форматируются.

Новый M4.2 gate запускается на чистом committed checkout с PHP 8.6 в PATH, Pun, Bun, Chromium, PostgreSQL binaries и доступом к upstream registry/audit:

~~~sh
python3 -B tooling/verify-m4-2.py
~~~

Проверяются текущие M1–M3/DB contracts, distribution/installer, две независимые release-shaped установки каждого preset, реальные браузерные сценарии, генераторы и диагностика. Historical M4 replay — отдельная supplementary проверка с --historical-m4, не подмена текущего gate. См. [developer handbook](docs/developer-guide.md).


Из корня репозитория на POSIX с Python 3, PHP CLI, Composer и доступом к пакетам/audit:

```sh
python3 tooling/verify-m1.py
```

Runner сначала выполняет собственные негативные regression tests, затем проверяет согласованность локальных package manifests и lockfiles, архитектурные границы и создаёт временную копию, устанавливает Core-only и HTTP из lockfiles с --no-dev, запускает реальный loopback PHP-сервер, затем независимо устанавливает dev harness и выполняет PHPUnit, PHPStan level 8, syntax и style checks. Исходные lockfiles не меняются; временная копия и дочерний сервер удаляются.

Core-only содержит 5 runtime-пакетов, HTTP — 21; оба без dev-пакетов. Это доказательство текущей физической модульности, не итоговая дистрибуция.

Полный M2 gate (после установки Chromium по [инструкции](docs/m2-runtime.md)):

```sh
python3 tooling/verify-m2.py
```

Проверяет strict M1, clean Frontend-only (22 пакета, без Session/Validator) и Tasks (33 с M4; исторический M2 — 29), build/typecheck/audit, отдельный prebuilt runtime и production/dev Chromium. Требуются свободные loopback порты 45173/45174, доступ к package registries/audits, Python 3 и Bash/POSIX. Браузер обязателен. Локальные build/vendor/node_modules не используются.

## Typed contracts (M3)

В актуальном Tasks consumer (`examples/tasks-current`), с dev-зависимостями:

```sh
composer install
bun install --frozen-lockfile
php bin/types-generate --check
# После изменения PHP-контракта:
php bin/types-generate
bun run build
bun run typecheck
```

PHP задаёт DTO, page registry и named routes. Генератор работает только в dev, читает frozen declarations без runtime container и сохраняет три TS-файла в `src/generated`. Generated TS коммитится. Для deployment собрать assets в dev/build окружении, а PHP runtime установить отдельно с `composer install --no-dev`. Не копировать dev vendor. Поддерживаемый профиль, примеры и ограничения: [M3 typed contracts](docs/m3-types.md).

Исторический strict M3 из неизменяемого архива (runner сам извлекает commit) (те же prerequisites, что M2; для PHP-CS-Fixer на PHP 8.6 использовать совместимый PHP 8.5 через `PHP_CS_FIXER_PHP_DIR`):

```sh
python3 -B tooling/verify-historical-m3.py
```

Проверяет committed generated output до регенерации, две независимые dev-установки, frozen runtime/dev graphs, negative controls, actual PHP/TS JSON и route parity, mutation tests и весь strict M2 с браузером. Исходные locks/generated TS не изменяются.

## PostgreSQL и профиль A (M4)

Опциональный [DatabaseModule](docs/m4-database.md) предоставляет native DBAL Connection, ленивую конфигурацию и явное завершение lifecycle. Миграции выполняются отдельно под owner role, HTTP под runtime role. Cold PHP→TS generation не требует БД. Для приложения см. [Tasks current](examples/tasks-current/README.md).

Опциональная [аутентификация и HTTP security](docs/m5-auth-security.md) — app-owned identity, session login/logout и явные политики доступа без ORM.

Исторический полный M4 replay выполняется из неизменяемого Git snapshot. Из текущего checkout запустите:

```sh
python3 -B tooling/verify-m4-2.py --historical-m4
```

Нужны PostgreSQL 17.12 CLI (initdb/postgres/pg_ctl/psql), PHP 8.6.0, Pun, Composer 2.11.1, Bun 1.4.5, Node 24.22.1, Chromium и доступ к fresh audits. Точные версии Profile A: [manifest](research/profile-a/manifest.json). Указать `PLAYWRIGHT_BROWSERS_PATH` при использовании существующего Chromium cache; для опционального исторического replay нужен PHP 8.5 (`PHP85_BIN_DIR=/opt/homebrew/opt/php@8.5/bin`). Runner создаёт свои private Unix socket clusters и loopback servers; global DB не используется. Порты 45173/45174/45180 должны быть свободны. Никаких skip при отсутствии prerequisites.

Исторический M4 объединяет DB-only, no-DB/Tasks consumers, types, M1/M2 browser/prebuilt, неизменяемый исторический M3, сравнение трёх A2 приложений и replay A3–A5. [Сравнение и ограничения](research/evaluation.md), [ручная оценка DX](research/profile-a/walkthrough.md). Профиль A не включает полноценную auth/ownership, SSR и очереди; он не доказывает пригодность для production.

## Документация

| Документ | Назначение |
| --- | --- |
| [Рабочий API M1](docs/m1-runtime.md) | Модули, routes, middleware, ошибки и диагностика |
| [DatabaseModule M4](docs/m4-database.md) | PostgreSQL, native DBAL, миграции и lifecycle |
| [Profile A evaluation](research/evaluation.md) | Framework / Laravel / Nuxt, evidence и ограничения |
| [Typed contracts M3](docs/m3-types.md) | Dev-only генератор, PHP/Vue contracts и строгий gate |
| [Рабочий API M2](docs/m2-runtime.md) | Frontend, Session, form/CSRF, протокол и проверка |
| [Tasks example](examples/tasks-current/README.md) | Vue, Nuxt UI, Vite dev/build |
| [Minimal HTTP](examples/minimal-http/README.md) | Запуск и разработка примера |
| [Архитектура](architecture.md) | Границы и решения |
| [Developer Experience](developer-experience.md) | Реализованный HTTP API и будущие сценарии |
| [Implementation Plan](implementation-plan.md) | Этапы и критерии приёмки |
| [M2 evidence](.ai-factory/plans/m2-vue-inertia.md) | Реализация, проверки и критерии приёмки |
| [M1 evidence](.ai-factory/plans/m1-core-http.md) | Тесты, результаты и ограничения |
| [M0 evidence](research/spikes.md) | Исторические технические пробы |

## Текущие границы

M2 реализует ограниченный Inertia-протокол и native files session/CSRF. M3 поддерживает только доказанный профиль PHP→TS, не произвольный PHP/PHPDoc, не автоматическую валидацию и авторизацию. M4 реализует optional DBAL/PostgreSQL, не ORM. Не реализованы auth, общий CLI/Queue, SSR, subrequests, streaming и persistent workers. Trusted proxies и HTTP method override не поддерживаются. Проверен PHP cli-server, не Linux/PHP-FPM deployment. Встроенного логирования нет.

Собственный код лицензирован по MIT. Публичные пакеты используют имена pepperfm/sloyka-*. Стабильный API не заявлен. Исторические fixtures сохраняют исходные manifests и lockfiles.
