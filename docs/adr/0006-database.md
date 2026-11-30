# ADR 0006 — PostgreSQL, DBAL и lifecycle

Дата: 30.11.2026. Статус: принято и реализовано в M4; техническая приёмка M4: два strict PASS 30.11.2026; решение Milestone A отдельно.

## Решение

Core остаётся независимым от БД. Для профиля A выбираем DBAL 4.6.0 и PostgreSQL 17.12. Проверено на PHP 8.5.13 и 8.6.0.

- Опциональный packages/database: Core, doctrine/dbal ^4.6, ext-pdo_pgsql. Нативный Connection; без query wrapper, repository API, ORM, facades и singleton. Readonly config, явные параметры, redacted debug, без чтения env в register/declare. Lazy factory разрешает конфигурацию и Connection только в runtime. Не подставлять фиктивные credentials для dev.
- Один Connection на application graph; explicit lifetime одной операции (обычный PHP HTTP/CLI, не persistent workers). Фабрика сохраняет факт создания ресурса в объекте графа. Cleanup не вызывает get(Connection::class) для неразрешённого сервиса. В finally откатывает незавершённые уровни транзакции и close даже при ошибке rollback. Прикладной код определяет границы commit.
- HTTP: единственный aroundPreparedResponse. Внутри SessionBoundary callback охватывает next и cleanup в finally до commit session; исключение cleanup проходит ErrorMapper. Host reject раньше boundary, CSRF reject раньше controller; static HostPolicy не разрешает БД. Отложенные/streamed responses вне scope. Не изменять Core/HTTP API.
- TaskApplication::configure — единственный registry; CLI declare и runtime build из него. Параметры БД не попадают в Declarations. Native Connection может раскрывать параметры доверенному PHP (getParams/debug DBAL); framework inspection их не публикует, это не sandbox. HTTP errors без exception/SQL/DSN/trace; CLI выдаёт безопасную диагностику.
- Doctrine Migrations ^3.10 — opt-in dev/CLI, миграции приложения под owner role, не runtime dependency. Native DependencyFactory/ExistingConnection и Console commands; отдельная metadata table; transactional/all-or-nothing. Runtime без DDL; никаких миграций на запросе. В Task 7 отдельно защитить metadata table от runtime DML.

## Evidence и графы

DBAL 4.6.0: 4 runtime packages (DBAL, deprecations 1.2.0, psr/cache 3.0.0, psr/log 3.0.2). Migrations 3.10.0: 4 runtime + 15 dev; no-dev graph совпадает с DBAL lock. Для M3 Tasks runtime (29) и root dev (97) общий psr/log уже присутствует: три новых upstream пакета + Database дают прогноз 33/101; DB-only на базе Core-only 5 + 4 upstream + Database = 10. Это set-delta по lockfiles, не final solved graph. Migrations dev delta относительно M3 Tasks dev: 8; root dev: 3. Неизменённые consumers без DBAL/migrations.

Lifecycle: реальный Core/HTTP/Session/Tasks composition и отдельный DBAL fixture. Два DB config, native identity, cold declaration без БД/manifest, throwing sentinel Connection/controller/store, идентичный PHP→TS output M3; HTTP handle/serve и оригинальный router.php, host/CSRF, nested rollback, safe 500 при ошибке подключения и искусственной ошибке cleanup после close. Реальный отказ native rollback — будущая integration suite пакета.

Historical M3 gate: tracked snapshot 5ae2ea43fa067db0c54055d19de2d52f7df28aed, frozen graphs 5/21/22/29 и root dev 97; воспроизводить отдельно через git archive согласно плану. Current M4: no-DB consumers, Session/CSRF, Inertia, generated contracts, DB-only, actual database, ownership/cleanup и new graph manifest. Root PHPUnit 225/788 PASS; historical strict gate отдельно предусмотрен Task 8.

## Альтернативы и ограничения

PDO напрямую меньше зависимостей, но savepoints, типовые ошибки и интеграция миграций потребуют своего кода. DBAL оправдан SQL-пробами; не дублировать его возможности. ORM и generic migration runner не нужны. Не заявляем production, SSR, auth, persistent workers и профиль B. PHP 8.6 показывает upstream deprecation Spatie TypeScript Transformer; M3 версии не меняем.

## Реализация M4

Финальный solved runtime graph: Core/HTTP/Frontend/Database/Tasks = 5/21/22/10/33, root dev 104, Tasks dev 26. Migrations и transformer не входят в Tasks runtime. Реальный lifecycle, nested rollback, native rollback failure, safe errors и migrated prebuilt consumer проверены; graph/no-DB versions исторического M3 сохранены. [API и gates](../m4-database.md). A2 и A3–A5 выполнены на трёх независимых приложениях; [evidence](../../research/evaluation.md). Рекомендация narrow: не расширять framework автоматически, пока личная польза PHP-first DX не подтверждена.
