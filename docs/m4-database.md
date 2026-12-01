# M4: PostgreSQL DatabaseModule

Пакет `pepperfm/sloyka-database` опционален. Core не требует DBAL или pdo_pgsql. Пакет требует Core, PHP-DI, DBAL ^4.6 и ext-pdo_pgsql. Native Connection не является wrapper.

```php
use Doctrine\DBAL\Connection;
use Sloyka\Core\Application;
use Sloyka\Database\Connection\ConnectionLifecycle;
use Sloyka\Database\Connection\DatabaseConfig;
use Sloyka\Database\DatabaseModule;

$app = Application::configure(__DIR__)->with(
    new DatabaseModule(static fn () => new DatabaseConfig(
        'tasks', 'tasks_runtime', $configuredSecret,
        host: 'localhost', port: 5432,
    )),
)->build();

try {
    $db = $app->get(Connection::class);
    $rows = $db->fetchAllAssociative('SELECT id, title FROM tasks');
} finally {
    $app->get(ConnectionLifecycle::class)->close();
}
```

Конфигурация читается только при разрешении Connection. Физическое подключение ленивое. Host или абсолютная socket directory, строго одно из двух. Secret не входит в metadata/debug конфигурации, но доверенный PHP может получить native DBAL parameters. Один graph на операцию; после close граф выбрасывается, повторное использование сохранённого native Connection не поддерживается. Commit явно выполняет приложение. Cleanup откатывает незавершённые транзакции, закрывает соединение даже при rollback failure. Persistent workers вне scope.

## Migrations

`examples/tasks-current/config/database.php` — общая runtime/CLI конфигурация. Tasks использует DBAL в runtime, Migrations и Types generator только в require-dev. CLI требует явные TASKS_DB_NAME, TASKS_DB_USER, TASKS_DB_PASSWORD, TASKS_DB_PORT и ровно один из TASKS_DB_HOST / TASKS_DB_SOCKET. Никаких default credentials. Owner и runtime credentials подаются раздельно в окружение процесса; не хранить их в репозитории или argv.

DBA/runner подготавливает отдельную схему `task_migrations`, принадлежащую migration owner, без доступа runtime. Public schema содержит прикладные таблицы; runtime получает только нужные DML/sequence privileges. CLI использует native Doctrine commands:

```bash
php bin/migrate migrations:sync-metadata-storage --no-interaction
php bin/migrate migrations:status --no-interaction
php bin/migrate migrations:migrate latest --no-interaction
```

CLI не выводит сырые ошибки подключения. Status показывает счётчики выполненных, доступных, новых и недоступных миграций, без identity таблицы БД. `--dry-run` выводит native SQL без применения схемы; штатный вывод буферизуется до успеха, пароль редактируется. Некорректная конфигурация / отсутствие обязательного --no-interaction возвращают exit 2, execution failure — exit 1 и SQLSTATE при наличии. Down — явная команда migrations:migrate 0, только при намеренном откате; seed исключительно research/profile-a/fixtures.sql через тестовый runner. Не включать migrations/CLI/env в prebuilt HTTP consumer. Из config копируется только `config/database.php` (runtime factory без credentials). Не выполнять миграции при startup.

## Gates

- `python3 -B tooling/verify-database.py` — независимые чистые consumer installs, disposable PostgreSQL, actual lifecycle/DDL/constraints и dev/no-dev.
- `python3 -B tooling/verify-m4-graphs.py` — exact M4 graph + unchanged M3 versions.
- `python3 -B tooling/verify-historical-m3.py --archive-only` — полный Git tree/blobs/modes.
- `python3 -B tooling/verify-m3.py` — strict M3 на архиве 5ae2ea43fa067db0c54055d19de2d52f7df28aed, не на изменившемся root lock.
- `python3 -B tooling/verify-m4-2.py --historical-m4` — текущая strict-проверка и архивный M4 replay; исторический runner включает DB/types/M1/M2, historical M3, A2 equivalence 54 обязательных сценария и A3–A5 replay всех трёх вариантов с frozen stage digests. Требуются доступ к Composer/Bun registries, explicit Playwright cache, Pun в PATH и PHP 8.5 через `PHP85_BIN_DIR` для низкоуровневых проверок и архивного форматтера. Composer audit без кеша, fallback на устаревшие advisories считается ошибкой. Для неизменяемого M3 archive внешний временный Composer shim задаёт --no-cache только для audit.

Исторический manifest m3-graphs.json не изменяется. M4 manifest: runtime Core 5 / HTTP 21 / Frontend 22 / Database 10 / Tasks 33, root dev 104 / Tasks dev 26. Четыре пакета перенесены из Tasks dev в runtime, общие версии не изменены.

## Вертикальный срез Tasks (Profile A)

Один registry TaskApplication для HTTP/генерации; DatabaseModule регистрирует ленивую runtime factory. Даже при отсутствующей config directory fixture declare/build не читает env и не открывает Connection. Core, Routing, HTTP, Frontend, Session, Types API не менялись.

TaskStore принимает native Connection; SELECT ORDER BY id ASC, INSERT RETURNING, UPDATE RETURNING, explicit integer/boolean/UTC mapping. Completion возвращает missing/exists (already completed тоже success), без read-modify-write. Повторный UPDATE сохраняет тот же observable state; no extra audit/events/timestamps. App-specific TaskId проверяет canonical positive JS-safe decimal в route middleware перед framework integer conversion, включая PHP overflow. Общая CSRF scope `tasks.mutations`, обе PageMap имеют csrf; mask может меняться, Show выдаёт token и завершённым задачам в рамках единого page type. Flash остаётся session-specific. Scope не auth/multi-tenant.

HTTP cleanup выполняется внутри SessionBoundary до сохранения session; rollback незавершённых transactions не является общим commit DB+session. Ошибки подключения, SQL и rollback проходят safe error policy. Без schema/credentials ни одна мутация не создаёт БД/таблицу. Persistent workers вне scope.

Current M1/M2/types gates используют owned PostgreSQL с private socket/marker. Каждый browser case, prebuilt SAPI, standalone HTTP и real PHP oracle получают отдельную БД; для регрессионной пустой страницы используется empty fixture. Profile A no-dev consumer использует реальную schema после dev migration CLI и explicit reset/seed 20; identity, UTC, constraints, literal titles, rollback, recovery, restart проверяются напрямую SQL и через приложение. No root vendor fallback. Старый M3 проверяется исключительно на immutable archive. Исторический lifecycle spike Tasks 2–4 относится к checkpoint 4bf411d, не к текущему composition (не переопределять native Connection в новом app). A2 timing/provenance: research/profile-a/framework-a2.md.

Review regression: перед SAPI/Chromium и prebuilt HTTP реальное native Connection проверяется по owned identity, не только по формату env. SAPI guards работают и с Python -O; отрицательные marker cases не допускают записей. В disposable SAPI-копии наблюдается состояние Connection после serve(), до PHP teardown; omission mutation выявляет открытое соединение. Prebuilt HTTP получает БД, мигрированную dev CLI перед установкой no-dev vendor, а не отдельную schema.sql копию.

## Сравнение Profile A и границы

На архивном M4 snapshot `53efe09` (не на текущем 0.2 checkout): `python3 -B tooling/verify-profile-a.py` — чистые A2 installs/build/typecheck/audit, semantic schema и fixture hash, 18 mandatory сценариев на вариант. `python3 -B tooling/replay-profile-a3.py --through a5` — последовательные disposable A3–A5 (required priority, переименование route, ошибка подключения/repair). A2 исходники и lockfiles заморожены; A3/A4 migration и route changes не являются API основного Tasks. A5 использует owner role для migration CLI (0/1/0), runtime role для HTTP, независимый Unix socket ENOENT probe; raw Laravel CLI output с private endpoint не сохраняется. `tooling/profile-experiment-evidence.py` проверяет фактические diagnostic blocks, обязательные сценарии в соответствующих стадиях, stage digest и manual/generated file list по frozen manifest.

Контрольные приложения research-only: Laravel + Inertia/Wayfinder и Nuxt/Nitro (SPA, SSR disabled). Nuxt A4 добавляет Nitro middleware для реального HTTP 404 старого route. Непойманная статикой Laravel page-data/required route parameter ошибка фиксируется отдельно с runtime alternative; это не утверждение о всех возможных Laravel integrations. Точные команды, версии, digests и limitations: [evaluation](../research/evaluation.md), [frozen profile](../research/profile-a/spec.md).

Ручной walkthrough: `python3 -B tooling/walkthrough-profile-a.py --variant framework --stage a4` (или laravel/nuxt). Временные источники доступны до Enter/Ctrl+C; `--smoke` проверяет HTTP и освобождение порта, остановку PostgreSQL и удаление копии. Не запускать одновременно с другими gate на порту 45180. Подробности [walkthrough](../research/profile-a/walkthrough.md). Субъективный DX не измерялся; решение Milestone A открыто.

Финальная техническая приёмка 30.11.2026: два независимых strict M4 exit 0 (execution ad40eb3f-e74b-45fc-a3a5-98f0e5ed57ea и 7308d2fc-d428-4644-906f-4b09800d613b), source/lock/manifest digest unchanged; подробности в [плане M4](../.ai-factory/plans/m4-postgresql-dx.md). 20/20; M4 закрыт; Milestone A: NARROW, пробное локальное приложение, расширение scope отложено.
