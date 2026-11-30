# M4: PostgreSQL DatabaseModule

Пакет `pepperfm/framework-database` опционален. Core не требует DBAL или pdo_pgsql. Пакет требует Core, PHP-DI, DBAL ^4.6 и ext-pdo_pgsql. Native Connection не является wrapper.

```php
use Doctrine\DBAL\Connection;
use Framework\Core\Application;
use Framework\Database\ConnectionLifecycle;
use Framework\Database\DatabaseConfig;
use Framework\Database\DatabaseModule;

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

`examples/tasks/config/database.php` — будущая общая runtime/CLI конфигурация. До Task 9 runtime Tasks по-прежнему session-backed, DBAL и Migrations только в require-dev. CLI требует явные TASKS_DB_NAME, TASKS_DB_USER, TASKS_DB_PASSWORD, TASKS_DB_PORT и ровно один из TASKS_DB_HOST / TASKS_DB_SOCKET. Никаких default credentials. Owner и runtime credentials подаются раздельно в окружение процесса; не хранить их в репозитории или argv.

DBA/runner подготавливает отдельную схему `task_migrations`, принадлежащую migration owner, без доступа runtime. Public schema содержит прикладные таблицы; runtime получает только нужные DML/sequence privileges. CLI использует native Doctrine commands:

```bash
php bin/migrate migrations:sync-metadata-storage --no-interaction
php bin/migrate migrations:status --no-interaction
php bin/migrate migrations:migrate latest --no-interaction
```

CLI не выводит сырые ошибки подключения. Status показывает счётчики выполненных, доступных, новых и недоступных миграций, без identity таблицы БД. `--dry-run` выводит native SQL без применения схемы; штатный вывод буферизуется до успеха, пароль редактируется. Некорректная конфигурация / отсутствие обязательного --no-interaction возвращают exit 2, execution failure — exit 1 и SQLSTATE при наличии. Down — явная команда migrations:migrate 0, только при намеренном откате; seed исключительно research/profile-a/fixtures.sql через тестовый runner. Не включать migrations/config/env в текущий prebuilt HTTP consumer. Не выполнять миграции при startup.

## Gates

- `python3 -B tooling/verify-database.py` — независимые чистые consumer installs, disposable PostgreSQL, actual lifecycle/DDL/constraints и dev/no-dev.
- `python3 -B tooling/verify-m4-graphs.py` — exact M4 graph + unchanged M3 versions.
- `python3 -B tooling/verify-historical-m3.py --archive-only` — полный Git tree/blobs/modes.
- `python3 -B tooling/verify-m3.py` — strict M3 на архиве 5ae2ea43fa067db0c54055d19de2d52f7df28aed, не на изменившемся root lock.
- `python3 -B tooling/verify-m4.py` — current DB/types/M2 и historical M3. Требуются доступ к Composer/Bun registries, explicit Playwright cache, совместимый PHP для CS Fixer (явно передать PHP_CS_FIXER_PHP_DIR, если PATH содержит несовместимую версию). Composer audit без кеша, fallback на устаревшие advisories считается ошибкой. Для неизменяемого M3 archive внешний временный Composer shim задаёт --no-cache только для audit.

Исторический manifest m3-graphs.json не изменяется. M4 manifest: runtime Core 5 / HTTP 21 / Frontend 22 / Database 10 / Tasks 29, root dev 104 / Tasks dev 30. Task 9 изменит runtime Tasks и соответствующие gates вместе.
