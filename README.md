# PHP-first Framework

Экспериментальный модульный PHP-first фреймворк: явная композиция приложения, серверные маршруты и нативные типы HTTP. Vue и Nuxt UI работают как опциональный frontend, а не обязательные зависимости ядра.

**Статус:** M1 Core/HTTP завершён 29.11.2026: 16/16 задач, review и strict verify PASS. M2 завершён 30.11.2026: 20/20, final review и strict verify PASS (PHP 8.6.0; style-check PHP 8.5.13). Не production-ready, не опубликованный пакет.

## Что уже работает

- **Core:** модульные декларации, зависимости, provenance и явные overrides, PHP-DI, read-only snapshot.
- **HTTP:** Symfony Request/Response, around middleware, безопасные ошибки и SAPI entrypoint.
- **Routing:** именованные GET/POST маршруты, HEAD fallback, constraints, constructor DI, строгие аргументы и URL generation.
- **Minimal HTTP:** самостоятельный Composer-проект без БД, frontend и dev-зависимостей.

- **Frontend/Session:** optional Inertia page renderer, Vite assets, native files session/CSRF, Vue/Nuxt UI tasks example.

## Быстрый старт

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

[examples/tasks](examples/tasks/README.md) — PHP routes/pages, native session, CSRF, серверная валидация, Inertia form и SPA navigation. Development: Bun + Vite и PHP CLI; production-like build: PHP обслуживает prebuilt assets без Vite.

## Проверка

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

Проверяет strict M1, clean Frontend-only (22 пакета, без Session/Validator) и Tasks (29), build/typecheck/audit, отдельный prebuilt runtime и production/dev Chromium. Требуются свободные loopback порты 45173/45174, доступ к package registries/audits, Python 3 и Bash/POSIX. Браузер обязателен. Локальные build/vendor/node_modules не используются.

## Документация

| Документ | Назначение |
| --- | --- |
| [Рабочий API M1](docs/m1-runtime.md) | Модули, routes, middleware, ошибки и диагностика |
| [Рабочий API M2](docs/m2-runtime.md) | Frontend, Session, form/CSRF, протокол и проверка |
| [Tasks example](examples/tasks/README.md) | Vue, Nuxt UI, Vite dev/build |
| [Minimal HTTP](examples/minimal-http/README.md) | Запуск и разработка примера |
| [Архитектура](architecture.md) | Границы и решения |
| [Developer Experience](developer-experience.md) | Реализованный HTTP API и будущие сценарии |
| [Implementation Plan](implementation-plan.md) | Этапы и критерии приёмки |
| [M2 evidence](.ai-factory/plans/m2-vue-inertia.md) | Реализация, проверки и критерии приёмки |
| [M1 evidence](.ai-factory/plans/m1-core-http.md) | Тесты, результаты и ограничения |
| [M0 evidence](research/spikes.md) | Исторические технические пробы |

## Текущие границы

M2 реализует ограниченный Inertia-протокол и native files session/CSRF. Не реализованы auth, ORM/DB, генерация PHP→TS (M3), CLI/Queue, SSR, subrequests, streaming и persistent workers. Trusted proxies и HTTP method override не поддерживаются. Проверен PHP cli-server, не Linux/PHP-FPM deployment. Встроенного логирования нет.

Пакетные имена, версия 0.1.0 и Composer license proprietary пока технические локальные значения. Публикация, окончательная лицензия и обещание стабильного API не согласованы.
