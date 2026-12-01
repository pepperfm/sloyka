# Создание приложения Sloyka

Sloyka — экспериментальный PHP-first framework. Публичный Composer-релиз пока не опубликован. Ниже команды для окружения, в котором уже установлен совместимый installer из проверенного локального registry. Не пытайтесь устанавливать несуществующий публичный пакет. Для воспроизведения независимой установки из checkout используйте [installer acceptance](../installer/README.md).

## Требования

- Новые HTTP/Vue приложения и installer: PHP ^8.6, Composer, POSIX (проверен macOS arm64); CLI требует ext-pcntl, ext-posix, installer также ext-mbstring.
- Vue: ext-pdo_pgsql и Bun (проверено 1.4.5). Живой PostgreSQL для Welcome и typegen не нужен.
- Low-level пакеты Core/HTTP/Routing/Frontend/Session/Database/Types: PHP ^8.5. Это не обещание работы новых CLI на PHP 8.5.

## Создание

    sloyka new
    sloyka new hello --preset http --yes --no-interaction
    sloyka new dashboard --preset vue --yes --no-interaction --git --database=skip

Имена — lowercase slug. В неинтерактивном режиме обязательны имя, preset и --yes. --no-install копирует только шаблон; --database=configure (Vue) создаёт игнорируемый локальный конфиг без credentials, но не базу. --git опционален. Существующий каталог не перезаписывается.

HTTP:

    cd hello
    php bake serve

Откройте http://127.0.0.1:8000/. Для Vue:

    cd dashboard
    php bake dev

Откройте http://127.0.0.1:45174/. Vite по умолчанию слушает 45173. Оба сервера только loopback. Порты можно менять через --port и --vite-port. Ctrl+C завершает принадлежащий runner процесс; отсоединённые процессы не гарантируются.

Если использовали --no-install, сначала выполните:

    composer install

Для Vue дополнительно:

    php bake types:generate
    bun install --frozen-lockfile
    bun run build
    bun run typecheck
    mkdir -p storage/sessions
    chmod 700 storage/sessions

Без composer.lock первый Composer resolve создаёт lock. Не переносите fixture file:// URLs в пользовательский проект. Portable release locks и публикация — отдельная незакрытая задача M4.1.

## Что дальше

- [Структура и ответственность слоёв](application-architecture.md)
- [Руководство разработчика](developer-guide.md)
- [HTTP starter](../installer/templates/http/README.md), [Vue starter](../installer/templates/vue/README.md)
- [Исторический Tasks](../examples/tasks/README.md) — независимый regression consumer, не шаблон нового приложения.

## Переход старого приложения вручную

Старые проекты сохраняют собственный контракт; автоматического migrator нет. Сделайте commit/backup, перенесите App PSR-4 из src/ в app/ и Vue в resources/js/ (CSS в resources/css/), исправьте namespace/импорты, Vite entry, tsconfig и generated directory. Используйте явный bootstrap/app.php, routes/web.php и routes/pages.php; сохраните middleware, CSRF, session/DB request boundary и фактическую прикладную логику. Typegen по умолчанию поддерживает исторический src/generated; новый CLI передаёт resources/js/generated явно. Обновите config: TASKS_DB_* → полный SLOYKA_DB_* профиль, TASKS_SESSION_DIR → SLOYKA_SESSION_DIR, TASKS_VITE_ORIGIN → SLOYKA_VITE_ORIGIN. Не смешивайте старые и новые DB переменные.

Не переименовывайте metadata schema/table существующей БД без отдельной проверенной миграции: старый task_migrations.versions и новый sloyka_migrations.versions не взаимозаменяемы автоматически. Сохраните прежнюю историю миграций, проверьте dry-run и status на копии. Cookie SLOYKASID может потребовать повторного входа. Прогоните свои тесты, typegen --check, build/typecheck и реальные HTTP-запросы до переключения. Не менять frozen examples/tasks.
