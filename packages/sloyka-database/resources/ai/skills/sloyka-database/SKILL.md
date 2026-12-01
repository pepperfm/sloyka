---
name: sloyka-database
description: Use PostgreSQL and Doctrine DBAL with Sloyka DatabaseModule, explicit migrations and connection lifecycle. Use for persistence.
---

# PostgreSQL / DBAL
ORM нет. Используй Doctrine\DBAL\Connection через constructor DI и параметризованные SQL; plain PHP сущности и repositories по необходимости. Не открывай соединение при объявлении модулей или экспорта типов. DatabaseModule получает lazy factory; сохрани ConnectionLifecycle::close() в request boundary, чтобы незавершённые транзакции откатывались.
Runtime config — config/database.php, необязательный private config/database.local.php (из example). Полный SLOYKA_DB_NAME/USER/PASSWORD/PORT и ровно один HOST или SOCKET; частичный env не дополняется локальным файлом. Owner credentials не сохраняй в runtime config/Git.
Миграции Doctrine: database/migrations, namespace App\Migrations, AbstractMigration. Отдельная PostgreSQL БД, owner и runtime роли, явно созданная metadata schema, runtime только нужные DML/sequence права. Installer не создаёт БД. CLI не использует локальный runtime config.
В отдельном процессе с полным owner profile:
    php bake migrate:sync --no-interaction
    php bake migrate:status --no-interaction
    php bake migrate --dry-run --no-interaction
Применяй php bake migrate только после проверки плана и выбранной БД. Для пустого набора доступен --allow-no-migration в современном starter. Не применяй миграции автоматически без согласия на изменение базы.
