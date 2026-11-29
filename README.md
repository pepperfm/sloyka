# PHP-first Framework

Экспериментальный модульный PHP-first фреймворк: явная композиция приложения, серверные маршруты и нативные типы HTTP. Vue и Nuxt UI — запланированные опциональные возможности, а не обязательные зависимости ядра.

**Статус:** M1 Core/HTTP завершён 29.11.2026: 16/16 задач, review и strict verify PASS. Не production-ready, не опубликованный пакет.

## Что уже работает

- **Core:** модульные декларации, зависимости, provenance и явные overrides, PHP-DI, read-only snapshot.
- **HTTP:** Symfony Request/Response, around middleware, безопасные ошибки и SAPI entrypoint.
- **Routing:** именованные GET/POST маршруты, HEAD fallback, constraints, constructor DI, строгие аргументы и URL generation.
- **Minimal HTTP:** самостоятельный Composer-проект без БД, frontend и dev-зависимостей.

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

## Проверка

Из корня репозитория на POSIX с Python 3, PHP CLI, Composer и доступом к пакетам/audit:

```sh
python3 tooling/verify-m1.py
```

Runner сначала выполняет собственные негативные regression tests, затем проверяет согласованность локальных package manifests и lockfiles, архитектурные границы и создаёт временную копию, устанавливает Core-only и HTTP из lockfiles с --no-dev, запускает реальный loopback PHP-сервер, затем независимо устанавливает dev harness и выполняет PHPUnit, PHPStan level 8, syntax и style checks. Исходные lockfiles не меняются; временная копия и дочерний сервер удаляются.

Core-only содержит 5 runtime-пакетов, HTTP — 21; оба без dev-пакетов. Это доказательство текущей физической модульности, не итоговая дистрибуция.

## Документация

| Документ | Назначение |
| --- | --- |
| [Рабочий API M1](docs/m1-runtime.md) | Модули, routes, middleware, ошибки и диагностика |
| [Minimal HTTP](examples/minimal-http/README.md) | Запуск и разработка примера |
| [Архитектура](architecture.md) | Границы и решения |
| [Developer Experience](developer-experience.md) | Реализованный HTTP API и будущие сценарии |
| [Implementation Plan](implementation-plan.md) | Этапы и критерии приёмки |
| [M1 evidence](.ai-factory/plans/m1-core-http.md) | Тесты, результаты и ограничения |
| [M0 evidence](research/spikes.md) | Исторические технические пробы |

## Границы M1

Не реализованы Vue/JS, auth/session/CSRF, ORM, CLI/Queue, SSR, subrequests, streaming и persistent workers. Trusted proxies и HTTP method override не поддерживаются. Проверен PHP cli-server, не Linux/PHP-FPM deployment. Встроенного логирования нет.

Пакетные имена, версия 0.1.0 и Composer license proprietary пока технические локальные значения. Публикация, окончательная лицензия и обещание стабильного API не согласованы.
