# Sloyka installer

Экспериментальный CLI, PHP ^8.6, ext-mbstring, ext-pcntl, ext-posix, macOS/POSIX. Vue требует ext-pdo_pgsql и Bun. Composer используется для установки зависимостей.

Публичный релиз и Packagist пока не доступны. Проверить локальный end-to-end сценарий из корня монорепозитория:

```bash
python3 -B tooling/verify-sloyka-installer.py
```

Verifier собирает семь модулей и console/installer ZIP из одного committed Git snapshot, устанавливает binary proxy в disposable COMPOSER_HOME и создаёт приложения в disposable directory. Используется отдельная временная PostgreSQL, не глобальная БД. Fixture registry и lockfiles предназначены только для проверки; не переносить их file:// URLs в пользовательский проект. Никаких push/tag/publication.

Подробное [создание приложения](../docs/new-project.md) и [developer handbook](../docs/developer-guide.md).

## CLI contract

После установки совместимого installer:

```bash
sloyka new
sloyka new my-app --preset http --yes --no-interaction
sloyka new my-app --preset vue --yes --no-interaction --git
```

Профили http и vue. --no-install копирует только шаблон, --git включает Git, --database=configure|skip (vue). Неинтерактивно обязательны имя, профиль и --yes. Имя — lowercase slug. Vue — чистая стартовая страница Nuxt UI, явные routes/pages.php и type-exports.php, без прикладных миграций и демонстрационного CRUD. PostgreSQL доступен, но для первого запуска не требуется. В режиме configure создаётся реально читаемый config/database.local.php без credentials; он исключён из Git. В режиме skip остаётся только config/database.local.example.php. Явное SLOYKA_DB_* окружение имеет приоритет целым профилем, без подмешивания локальных значений. Новый шаблон отвергает прежние TASKS_DB_* настройки; существующие проекты сохраняют собственный контракт. Настройка/миграции выделенной БД выполняются вручную; connection-check из installer сознательно исключён из scope.

CLI использует Laravel Prompts на PHP 8.6, с узким обходом известного Reflection deprecation в 0.3.28. Symfony Console fallback используется для терминалов без ANSI. POSIX runner останавливает собственную группу процессов. Не обещает остановку отсоединённых процессов. Стадия в приватном соседнем каталоге, конечная папка резервируется через mkdir; публикация файлов не атомарна, при неполном переносе остаётся marker. При ошибке staging сохраняется для диагностики, не удаляется автоматически. Родительский каталог должен принадлежать текущему пользователю и не быть доступным для group/world write; проверяются dev/inode и права до переноса каждой записи. Это защита обычной локальной установки, не sandbox от процессов того же UID. Нет обещания Windows/production support.

Локальные PTY PHP 8.6 и отмена установки с деревом процессов проверены. Composer и Git project path overrides не наследуются; Composer auth/cache/registry settings сохраняются. При наличии composer.lock запускается install, без него update создаёт локальный lock. Пока публичных package URLs нет, шаблоны не содержат переносимых release-lockfiles; их подготовка и проверка остаются обязательным release gate. Публичная публикация, переносимые release locks и production/release workflows не завершены. Собственный код MIT; проверка notices для фактической дистрибуции остаётся отдельным release gate. Historical M4 acceptance уже зафиксирована, повторный replay не заменяет текущую приёмку.

Distribution: installer/distribution.json is the explicit allowlist for ZIP and template copying. Migration CLI requires a complete explicit owner environment; no fallback to local runtime configuration.

## Strict local acceptance

```bash
python3 -B tooling/verify-sloyka-release.py
```

Проверяет committed Git snapshot, deterministic installer ZIP, PHP 8.6 × HTTP/Vue, Composer upstream advisory audit с публичным registry и Bun audit, no-dev graph, чистый production Welcome без БД, HMR, добавление typed page и Inertia navigation. Отдельная установленная копия с test-only Tasks overlay проверяет пользовательскую миграцию, prebuilt runtime и браузерные create/validation/CSRF/complete/restart на временной PostgreSQL. Chromium из явно заданного PLAYWRIGHT_BROWSERS_PATH или примера Tasks; установщик не поставляет тестовые браузеры. Локальный fixture registry используется только для установки; публичная дистрибуция, portable lockfiles, собственная лицензия и реальное индексирование остаются отдельным release gate.

## Bake

Generated projects require PHP 8.6 and include the application CLI. Run `php bake serve` or `php bake dev`; both new profiles expose PHP make:controller/middleware/model/service/repository/dto; Vue also exposes make:page, migration and TypeScript contract commands. Generators do not edit routes or exports and never overwrite files. Console, types and migrations are runtime Composer dependencies where applicable, including in --no-dev installations. HTTP does not require the Vue/database tooling.
