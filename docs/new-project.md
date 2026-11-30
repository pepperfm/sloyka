# Создание нового локального приложения

Milestone A: NARROW. Framework пока приватный, не опубликован на Packagist. У него нет install/init CLI, отдельного starter package или готового production deployment. Начни с копии проверенного Tasks (PHP + Inertia + Vue/Nuxt UI + PostgreSQL), а не с ручного написания всей композиции. Для server-only приложения можно аналогично использовать `examples/minimal-http`.

## 1. Независимый проект рядом с framework

Выполнять из корня framework (на ветке master). Команды для Bash/macOS/POSIX. `my-app` — имя нового каталога; выбери свободное имя, не существующий проект. Создание не копирует vendor, node_modules, рабочие данные, secrets или .git. Если mkdir/archive завершились ошибкой, не продолжай следующие команды.

```bash
framework="$PWD"
app="$(dirname "$framework")/my-app"
mkdir "$app" && git archive HEAD:examples/tasks | tar -x -C "$app" && cd "$app"
```

Перенаправь Composer path repositories на существующий checkout framework. Это локальные зависимости, а не публикация. Если расположение каталогов отличается, вычисляй относительные пути, как в команде ниже.

```bash
python3 - "$framework" <<'PY'
import json
import os
import sys
from pathlib import Path

p = Path("composer.json")
data = json.loads(p.read_text())
data["name"] = "pepperfm/my-app"
for repository in data["repositories"]:
    package = Path(repository["url"]).name
    repository["url"] = os.path.relpath(Path(sys.argv[1]) / "packages" / package, Path.cwd())
p.write_text(json.dumps(data, indent=4) + "\n")
PY

printf '\n.env\n.env.*\n!.env.example\n/auth.json\n' >> .gitignore
composer update --lock --no-install --no-scripts --no-plugins --no-interaction --no-progress
composer validate --strict --no-interaction
composer install --no-scripts --no-plugins --no-interaction --no-progress --prefer-dist
php bin/types-generate --check
bun install --frozen-lockfile
bun run build
bun run typecheck
mkdir -p storage/sessions
chmod 700 storage/sessions
```

Lock обновляется только для переноса metadata/paths; проверь, что версии зависимостей не изменились относительно M4. Исходные packages используют `symlink: false`: Composer устанавливает зеркальную копию в vendor. Не рассчитывай на автоматическое обновление приложения при редактировании framework checkout; пересобирай соответствующие vendor packages явно. Для обновления локальных зеркал после изменения framework можно использовать composer reinstall с явным именем изменённого пакета. Не коммить vendor, node_modules, generated Nuxt UI transient declarations, storage или credentials. `src/generated/*.ts` коммитятся. Тестовые команды из Tasks, которые ссылаются на корень framework, относятся к исследовательскому harness: в standalone проекте адаптируй их под собственные тесты, не запускай against user DB.

### Проверка переноса

30.11.2026: отдельные временные соседние директории framework/packages и my-app, Git archive 53efe09, path repository relocation, Composer lock refresh без изменения locked name/version, validate --strict, clean install, types-generate --check, Bun frozen install/build/typecheck: exit 0 (execution 761c22aa-55bb-4aaf-90b1-b0158f937b8e, 9.265 s). Для двух Composer команд update/install использован префикс \`COMPOSER_DISABLE_NETWORK=1\` (локальный cache после M4); обычная попытка с сетью достигла 180 s timeout. Если кеша нет, нужны доступные registries. Это проверка переноса, не новый security audit: исходный M4 уже дважды прошёл strict online audits. Внешняя DB не создавалась, отдельный HTTP запуск нового приложения в этой пробе не выполнен; schema/CLI/runtime проверены в M4.

После успешного запуска можешь выполнить \`git init -b master\` в новом каталоге и вести отдельную историю.

## 2. Своя пустая PostgreSQL база

Используй уже работающий локальный PostgreSQL и отдельные роли для этого приложения. Не трогай БД существующих проектов. Ниже пример для имени `my_app`, под локальным DBA (в Homebrew обычно текущий пользователь). В `psql -d postgres`:

```sql
CREATE ROLE my_app_owner LOGIN;
CREATE ROLE my_app_runtime LOGIN;
\password my_app_owner
\password my_app_runtime
CREATE DATABASE my_app OWNER my_app_owner;
REVOKE ALL ON DATABASE my_app FROM PUBLIC;
GRANT CONNECT ON DATABASE my_app TO my_app_runtime;
\connect my_app
CREATE SCHEMA task_migrations AUTHORIZATION my_app_owner;
REVOKE ALL ON SCHEMA task_migrations FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO my_app_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE my_app_owner IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO my_app_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE my_app_owner IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO my_app_runtime;
```

Права default privileges должны быть заданы до миграций. Если текущий DBA не может менять privileges другой роли, выполни эти команды под owner. Не используй пароли/роли существующих приложений. Пример предполагает локальный TCP PostgreSQL на 127.0.0.1:5432, разрешающий парольную аутентификацию для этих ролей; поменяй порт или выбери `TASKS_DB_SOCKET` при необходимости.

В терминале приложения задай окружение и выполни миграции:

```bash
export TASKS_DB_NAME=my_app
export TASKS_DB_HOST=127.0.0.1
export TASKS_DB_PORT=5432
unset TASKS_DB_SOCKET
(
  export TASKS_DB_USER=my_app_owner
  read -rsp 'Migration owner password: ' TASKS_DB_PASSWORD
  echo
  export TASKS_DB_PASSWORD
  php bin/migrate migrations:sync-metadata-storage --no-interaction &&
  php bin/migrate migrations:migrate latest --no-interaction
)
```

Отдельно установи runtime credentials (тот же терминал, общий DB_NAME/HOST/PORT):

```bash
export TASKS_DB_USER=my_app_runtime
read -rsp 'Runtime password: ' TASKS_DB_PASSWORD
echo
export TASKS_DB_PASSWORD
```

Config читает environment через getenv; .env автоматически не загружается. Для последующих запусков удобно задать переменные в своём локальном launcher, который не хранится в Git. Owner credentials не передаются HTTP-процессу.

## 3. Запуск

В одном терминале в корне нового приложения:

```bash
bun run dev
```

Во втором (с runtime environment):

```bash
TASKS_VITE_ORIGIN=http://127.0.0.1:45173 php -S 127.0.0.1:45174 -t public router.php
```

Открыть http://127.0.0.1:45174/tasks. Таблица изначально пустая: создай задачу, проверь сохранение после перезапуска. Порты 45173/45174 фиксированы в Vite config и CORS; не меняй один отдельно от остальных. Для Local Workspace можно настроить эти две команды как отдельные dev-процессы и передать окружение HTTP-процессу. Без Vite: `bun run build`, затем PHP CLI server без TASKS_VITE_ORIGIN.

## 4. Где писать приложение

| Файл | Назначение |
|---|---|
| `src/TaskApplication.php` | Явная композиция модулей |
| `routes.php` | PHP routes |
| `pages.php` | PHP page registry |
| `src/TaskController.php` | Контроллеры |
| `src/TaskStore.php` | Native DBAL и SQL |
| `migrations/` | Doctrine migrations |
| `src/*Props.php`, `src/*Input.php`, `src/TaskData.php` | Wire/страничные PHP контракты |
| `type-exports.php` | Явный export selection |
| `src/Pages/` | Vue/Nuxt UI |
| `src/generated/` | Генерируемые TS контракты |

После изменения DTO/route/page: `php bin/types-generate`, `bun run build`, `bun run typecheck`. Сначала оставь namespace Example\\Tasks и рабочие routes; переименование — обычный рефакторинг PHP/Vue после запуска. Затем заменяй бизнес-логику своей. Composer package name, frontend package name и тесты можно адаптировать отдельно. Не подключай auth, queue, SSR или ORM только ради старта.

Это локальный эксперимент с одним пользователем, не инструкция публикации на сервере. Подробный API: [M4 database](m4-database.md), [M3 types](m3-types.md), [M2 runtime](m2-runtime.md). Исторический Tasks не меняется.
