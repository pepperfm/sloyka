# Архитектура прикладного приложения

Sloyka использует MVC как соглашение, а не обязательное наследование. PHP остаётся источником истины для HTTP, доступа и бизнес-операций. Vue — представление. [ADR 0008](adr/0008-application-architecture.md) описывает решение, [architecture.md](../architecture.md) — внутренние границы пакетов.

## Layout

    app/
      Http/Controllers/HomeController.php
      Http/Middleware/       # по потребности
      Models/                # по потребности, plain PHP
      Services/              # по потребности
      Repositories/          # по потребности
      DTO/                   # по потребности
    bootstrap/app.php
    config/app.php
    routes/web.php
    public/index.php
    bake
    composer.json

Vue добавляет:

    bootstrap/request.php
    config/database.php
    config/database.local.example.php
    config/frontend.php
    config/migrations.php
    database/migrations/.gitkeep
    routes/pages.php
    resources/js/app.ts
    resources/js/Pages/Welcome.vue
    resources/js/generated/{contracts,pages,routes}.ts
    resources/css/main.css
    type-exports.php
    storage/sessions/        # private runtime directory

Composer App\ → app/. Bake — единственный прикладной CLI entrypoint; server router, typegen и migration runner находятся в пакете sloyka-console/src/Runtime, а не в корне или bin приложения. Пакеты framework сохраняют свои src/. Не создавайте пустые слои ради симметрии: генераторы создают каталоги по необходимости.

## Границы

- Controller принимает HTTP/route arguments, вызывает прикладные операции и возвращает native Response или PageResult. Constructor DI через PHP-DI, без service locator в бизнес-логике.
- Model — доменная сущность или value object, ORM отсутствует. Repository нужен, когда отделяет реальные операции хранения. Service нужен для полезной композиции операций, не для каждого метода контроллера. DTO — явная структура передачи данных, не обязательная обёртка.
- bootstrap/app.php возвращает ApplicationBuilder, модули подключаются явно через Application::configure(...)->with(...). HTTP запускает build(), typegen читает declare(). Не выполнять запросы БД при объявлении модулей.
- routes/web.php — Router и именованные маршруты, routes/pages.php — явный PageRegistry для Inertia. Нет filesystem auto-routing. Vue runtime использует прямой InertiaRenderer; typed props требуют `PagePropsContract` DTO, явного экспорта.
- Vue preset подключает DB/session capabilities явно, но DB lazy: Welcome и typegen не открывают соединение. DatabaseModule даёт нативный Doctrine\DBAL\Connection; bootstrap/request.php закрывает graph/transaction до commit native session, при ошибке abort. Не удалять эту границу при рефакторинге bootstrap.
- public/index.php — единственная SAPI-точка отправки ответа; Локальный router принадлежит пакету sloyka-console; он проверяет static assets и host. Document root — public/, не корень проекта. Direct send/flush/header manipulation внутри приложения не поддерживается.
- Локальная диагностика [ADR 0009](adr/0009-local-exception-diagnostics.md) не является логированием. Не добавлять глобальный logger; приложение решает это самостоятельно.

## PHP стиль

Полная квалификация глобальных классов (\LogicException, \Throwable, \Closure), обычные комментарии /* ... */, PHPDoc только для типов/контрактов, пробелы вокруг конкатенации. Длинные условия разбивать по строкам, дешёвые проверки раньше дорогих при сохранении семантики; сложные выражения выносить в читаемый приватный метод. Корневой PHP-CS-Fixer и PHPStan обязательны для framework, не являются runtime dependencies приложения. Проверять [правила проекта](../.ai-factory/RULES.md).

Примеры команд, страниц и миграций: [developer-guide.md](developer-guide.md).
