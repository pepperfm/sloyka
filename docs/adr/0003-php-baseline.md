# ADR 0003 — PHP baseline

**Статус:** принято для M1, M0 strict verify PASS.
**Дата:** 2026-11-28.

## Решение

Минимальное проектное требование — PHP ^8.5; Composer platform.php 8.5.0 для воспроизводимой проверки совместимости нижней границы. Не фиксировать patch в library manifest и не повышать минимальную версию без конкретной необходимости. Latest compatible stable для компонентов (Symfony ^8.2, PHP-DI ^7.1); PHPStan и PHPUnit — только dev.

## Evidence

- Реальный PHP 8.5.13 CLI на Darwin arm64. Composer 2.11.1. Все четыре clean installs из зафиксированных lockfiles, platform checks, audit, PHPUnit 13.4.8 (110 tests/510 assertions) и PHPStan 2.3.7 level 8 прошли.
- Выбранный lifecycle Symfony HttpKernel 8.2.0 + PHP-DI 7.1.1 прошёл 13 запросов через PHP 8.5.13 built-in server (PHP_SAPI cli-server). HEAD проверен raw wire; ошибки 400/404/405/500, Allow, recovery A/B/exception/C, path/query и success. Процесс принадлежал пробе, завершён. После review подтверждено завершение выделенной группы процессов при timeout SAPI-драйвера на испытанной POSIX-системе.
- Metadata: 15 одинаковых маршрутов из деклараций обеих HTTP-сборок, без загрузки DI/runtime classes/контроллеров, с минимальным окружением (PATH). Это тест route metadata, не доказательство готовой композиционной или TS-generation системы.

Команда воспроизведения из корня: python3 research/spikes/verify-clean.py. См. [результаты](../../research/spikes.md) и [README](../../research/spikes/README.md).

## Ограничения

SAT-совместимость platform.php 8.5.0 не равна исполнению на 8.5.0. Фактически проверен 8.5.13, CLI и cli-server на одном macOS окружении; другие patch/minor, Linux/PHP-FPM, production deployment и реальный PostgreSQL не испытаны. PHP-FPM/Linux и поддерживаемые patch/runtime включить в целевую CI/production проверку, не заявлять их поддержку до evidence. Dev platform checks не заменяют требования optional modules. Не изменяли глобальный PHP, Composer, сервисы или чужие проекты. Composer audit проверяет известные advisories на момент прогона, не полный security audit.

## Последствия

M1 использует PHP ^8.5 как требование, безопасную модель свежего графа на SAPI-запрос, не обещает persistent worker/streaming/subrequests. При изменении baseline повторить lock resolution и contract tests. Не вводить встроенное логирование.
