# Технические пробы M0

**Состояние:** подготовка. Проверки выполнены 2026-11-28 в локальном проекте framework.

## Environment

Darwin arm64; локальный CLI не является доказательством production-совместимости.

### php — 0

~~~text
['php', '-v']
PHP 8.5.13 (cli) (built: Nov 17 2026 14:30:51) (NTS)
Copyright (c) The PHP Group
Built by Homebrew
Zend Engine v4.5.13, Copyright (c) Zend Technologies
    with Zend OPcache v8.5.13, Copyright (c), by Zend Technologies
~~~

### php — 0

~~~text
['php', '-r', 'echo PHP_BINARY, PHP_EOL, implode(", ", get_loaded_extensions()), PHP_EOL; echo "PDO: ", implode(", ", PDO::getAvailableDrivers()), PHP_EOL;']
/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php
Core, date, lexbor, openssl, pcre, sqlite3, zlib, bcmath, bz2, calendar, ctype, curl, dba, uri, json, mbstring, SPL, FFI, fileinfo, filter, ftp, gd, gettext, gmp, hash, iconv, intl, session, ldap, standard, libxml, mysqlnd, mysqli, odbc, Zend OPcache, pcntl, PDO, pdo_dblib, pdo_mysql, PDO_ODBC, pdo_pgsql, pdo_sqlite, pgsql, Phar, posix, random, readline, Reflection, exif, shmop, SimpleXML, snmp, soap, sockets, sodium, sysvmsg, sysvsem, sysvshm, tidy, tokenizer, dom, xml, xmlreader, xmlwriter, xsl, zip, redis
PDO: dblib, mysql, odbc, pgsql, sqlite
~~~

### composer — 0

~~~text
['composer', '--version']
Composer version 2.11.1 2026-10-30 14:52:10

PHP version 8.5.13 (/opt/homebrew/Cellar/php@8.5/8.5.13/bin/php)
Run the "diagnose" command to get more detailed diagnostics output.
~~~

### bun — 0

~~~text
['bun', '--version']
1.4.5
~~~

### node — 0

~~~text
['node', '--version']
v24.22.1
~~~

### psql — 0

~~~text
['psql', '--version']
psql (PostgreSQL) 17.12 (Homebrew)
~~~

### pg_isready — 0

~~~text
['pg_isready', '-h', '127.0.0.1', '-p', '5432', '-t', '2']
127.0.0.1:5432 - принимает подключения
~~~

Loopback: временное выделение свободного порта ОС прошло успешно; сокет закрыт, порт не резервируется. PostgreSQL и JS не требуются M0; сервисы не запускались и не перенастраивались. Production PHP/SAPI и минимальный patch 8.5.0 пока не испытаны.

## Reproduction

Все команды выполняются в соответствующем каталоге fixture, без Composer plugins/scripts. Первичный lock создаётся update, повторное окружение — install по lock. Platform PHP 8.5.0 для SAT-проверки; фактический CLI 8.5.13. Не публикуемые project manifests проверяются с --no-check-publish.

### di/php-di

- `composer validate --no-check-lock --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer update --no-install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 1

Runtime/dev versions: php-di/php-di 7.1.1, phpstan/phpstan 2.3.7, phpunit/phpunit 12.5.45.

### di/symfony-di

- `composer validate --no-check-lock --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer update --no-install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 1

Runtime/dev versions: symfony/dependency-injection v7.4.25, phpstan/phpstan 2.3.7, phpunit/phpunit 12.5.45.

### http/thin

- `composer validate --no-check-lock --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer update --no-install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 1

Runtime/dev versions: symfony/http-foundation v7.4.25, symfony/routing v7.4.24, phpstan/phpstan 2.3.7, phpunit/phpunit 12.5.45.

### http/kernel

- `composer validate --no-check-lock --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer update --no-install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 1

Runtime/dev versions: symfony/http-foundation v7.4.25, symfony/http-kernel v7.4.25, symfony/routing v7.4.24, phpstan/phpstan 2.3.7, phpunit/phpunit 12.5.45.


## Повторная проверка manifests

Первый строгий validate вернул 1 из-за отсутствия license. Для закрытых непубликуемых spike fixtures указано proprietary; это не выбор лицензии фреймворка. Lockfiles сохранены, версии общих пакетов совпадают внутри сравниваемых пар.

### di/php-di

- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer check-platform-reqs --no-interaction --no-plugins --no-scripts` → 0
- `composer audit --locked --no-interaction --no-plugins --no-scripts` → 0

Runtime/dev packages: 4/26.

### di/symfony-di

- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer check-platform-reqs --no-interaction --no-plugins --no-scripts` → 0
- `composer audit --locked --no-interaction --no-plugins --no-scripts` → 0

Runtime/dev packages: 6/26.

### http/thin

- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer check-platform-reqs --no-interaction --no-plugins --no-scripts` → 0
- `composer audit --locked --no-interaction --no-plugins --no-scripts` → 0

Runtime/dev packages: 4/26.

### http/kernel

- `composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts` → 0
- `composer install --no-progress --prefer-dist --no-interaction --no-plugins --no-scripts` → 0
- `composer check-platform-reqs --no-interaction --no-plugins --no-scripts` → 0
- `composer audit --locked --no-interaction --no-plugins --no-scripts` → 0

Runtime/dev packages: 13/26.

## Checkpoint 1 — общие fixtures

2026-11-28. PHP 8.5.13, PHPUnit 12.5.45, PHPStan 2.3.7 level 8. В каждом каталоге fixture выполнены:

~~~sh
php vendor/bin/phpunit --configuration phpunit.xml
php vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=256M
~~~

| Fixture | PHPUnit | PHPStan |
| --- | --- | --- |
| di/php-di | 3 tests, 8 assertions; exit 0 | exit 0 |
| di/symfony-di | 3 tests, 8 assertions; exit 0 | exit 0 |
| http/thin | 3 tests, 8 assertions; exit 0 | exit 0 |
| http/kernel | 3 tests, 8 assertions; exit 0 | exit 0 |

Всего 12 исполнений тестов и 32 assertions: это повторение одного набора из трёх smoke-тестов в четырёх независимых установках, не 12 разных сценариев DI/HTTP. Общие классы и обнаружимость намеренного захвата identity проверены; реальные DI bindings, lifecycle и HTTP dispatcher ещё не реализованы. Матрица DI: [CONTRACT.md](shared/Di/CONTRACT.md). Структура HTTP-контракта: [CONTRACT.md](shared/Http/CONTRACT.md), полный набор создаётся в Task 9. Нет root Composer manifest, production Core и встроенного логирования. Ветка master, remote отсутствует.

Tasks 1–4 выполнены; checkpoint 1 готов к review. M0 остаётся открытым.

## Checkpoint 2 — сравнение DI

Обе DI-сборки выполняют общий native contract и собственные registration tests. PHP-DI: 17 tests / 97 assertions; Symfony DI: 17 / 99. PHPStan level 8 в обеих сборках exit 0. Сводка и ограничения: [результаты](../spikes.md), [ADR 0001](../../docs/adr/0001-di-container.md). Tasks 5–8 выполнены; M0 открыт.

## Checkpoint 3 — latest stable и HTTP

28.11.2026: все четыре fixtures обновлены до последних совместимых стабильных версий (Symfony ^8.2, PHPUnit ^13.4; фактически 8.2.0 и 13.4.8). Composer update, strict validate, platform checks, audit exit 0. Общие версии в сравниваемых парах совпадают. DI повторно прошёл 34/196. HTTP после review: thin 38/157, kernel 38/157; PHPStan level 8 exit 0 в обоих. Добавлены 8 regression cases на кандидат (malformed Host и provenance routing metadata). См. [результаты](../spikes.md), [ADR 0002](../../docs/adr/0002-http-lifecycle.md). Tasks 9–12 выполнены; checkpoint 3 готов к review. M0 открыт.

## Checkpoint 4 — воспроизводимость и SAPI

28.11.2026. Из корня проекта:

~~~sh
python3 research/spikes/verify-clean.py
~~~

Скрипт копирует только дерево проб во временный каталог без vendor/cache, .env*, auth.json и символических ссылок, устанавливает четыре lockfile без update, проверяет platform/audit, PHPUnit и PHPStan level 8, одинаковые версии общих пакетов и неизменность lock hashes. Затем сравнивает metadata 15 маршрутов без загрузки runtime graph и выполняет 13 реальных HTTP-запросов на PHP cli-server. Временный процесс и каталог удаляются при штатном завершении. На POSIX при timeout SAPI-драйвера verification runner завершает принадлежащую ему группу процессов и ожидает завершения драйвера; принудительный SIGKILL самого runner не покрывается. Последний полный запуск exit 0: 110 tests / 510 assertions, все 24 команды по fixtures exit 0, metadata и SAPI PASS. Дополнительно можно запустить python3 research/spikes/verify-sapi.py в уже установленном окружении. Нужны PHP, Composer, Python 3, POSIX (macOS/Linux) и доступность loopback/Composer repositories. Проверка защитных механизмов runner: `python3 research/spikes/test-verify-runner.py -v` (2 теста: исключение фиктивных локальных файлов/симлинков и остановка реально запущенного PHP при timeout).

PHP baseline ^8.5, реально испытан 8.5.13 CLI/cli-server на Darwin arm64. PHP-FPM/Linux и минимальный patch 8.5.0 не проверены. См. [ADR 0003](../../docs/adr/0003-php-baseline.md) и [evidence / Evaluation protocol](../spikes.md). Tasks 13–15 выполнены, M0 остаётся открытым до review/fix/strict verify. Production Core отсутствует.

**Итог M0:** strict verify PASS, этап закрыт 28.11.2026. Повторно подтверждены 110 PHPUnit tests / 510 assertions, 2 regression tests runner, 13 SAPI requests, 15 route metadata entries, все Composer/PHPStan checks. [Итоговый gate и ограничения](../spikes.md#итоговый-gate-m0--28112026). M1 ещё не начат.
