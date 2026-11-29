# Minimal HTTP

Самостоятельное PHP-приложение на пакетах Core, HTTP и Routing. Без root vendor, frontend, БД и env loader.

## Запуск

В каталоге `examples/minimal-http`:

```sh
composer install --no-dev
php -S 127.0.0.1:8080 -t public public/index.php
```

Требуется PHP 8.5+ (Composer constraint ^8.5). Локальные path repositories указывают на реальные пакеты в монорепозитории, предварительная установка root vendor не нужна. Пакеты устанавливаются как физические копии (symlink: false). После изменений исходников packages/ обновите локальные копии командой composer reinstall 'pepperfm/framework-*' из каталога примера; lockfile не нужно обновлять только из-за изменения PHP-кода.

```sh
curl -i http://127.0.0.1:8080/health
curl -i 'http://127.0.0.1:8080/hello/Ada%20Lovelace'
curl -I http://127.0.0.1:8080/hello/Ada
curl -i -X POST http://127.0.0.1:8080/health
```

`health` возвращает JSON; `hello` использует constructor DI, именованный URL и route middleware, добавляющий `X-Example: minimal-http` после выполнения handler. HEAD для GET не содержит body; неизвестный путь возвращает 404, неподдерживаемый метод — 405 с Allow.

## Структура

- `bootstrap.php`: явный состав модулей, новый Application graph.
- `routes.php`: единственная декларация маршрутов.
- `src/`: прикладной controller и middleware.
- `public/index.php`: SAPI entrypoint.

Для внешнего домена явно настройте `allowedHosts` в bootstrap. Document root — только `public/`; PHP built-in server предназначен для локальной разработки. Trusted proxies, HTTP method override, streaming/file responses, subrequests и persistent workers пока не поддерживаются. Middleware получает тот же Request, может вызвать next один раз синхронно и должен освобождать принадлежащие ему ресурсы в finally. Не отправляйте HTTP headers/body напрямую из приложения: возвращайте Response. SAPI boundary не изолирует произвольный доверенный PHP.

Проверен PHP cli-server; Linux/PHP-FPM production deployment ещё не верифицирован.

## Проверки в монорепозитории

Полный независимый gate из корня: python3 tooling/verify-m1.py. Он выполняет clean installs и raw-wire SAPI, не зависит от уже установленных vendor.

Из корня проекта после установки зависимостей примера:

```sh
composer install
composer --working-dir=examples/minimal-http install --no-dev
composer test
composer analyse
composer style:check
```

Integration suite поднимает временный loopback PHP-сервер и вызывает реальный example entrypoint; тестовый маршрут падения bootstrap находится только в tests/Fixtures, не в приложении.
