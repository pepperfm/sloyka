# ADR 0008 — Архитектура приложения и Developer Experience

Дата: 01.12.2026. Статус: принято для M4.2 (Milestone A: NARROW). Новые starters и CLI реализованы; [developer handbook](../developer-guide.md), [переход старого layout](../new-project.md). Техническая приёмка M4.2 PASS 01.12.2026; [evidence](../../.ai-factory/plans/m4-2-application-architecture-dx.md).

## Контекст и границы

ADR 0001–0007 остаются в силе: PHP-DI, Symfony HTTP, явная композиция модулей, PageProps и PHP→TS contracts, DBAL/PostgreSQL, независимая дистрибуция. M4.2 меняет consumer DX, не внутреннюю архитектуру packages/*/src. Core не получает зависимости HTTP, Vue, БД или Console. Никаких ORM, auth, queue, SSR, глобальных facade, обязательного service/repository слоя или встроенного логирования. PHP ^8.5 остаётся контрактом низкоуровневых пакетов; текущие console/installer/starters — ^8.6. Старые examples и историческое evidence не переписываются ради нового layout.

## Структура

```text
app/Http/Controllers/         # App\\Http\\Controllers
app/Http/Middleware/          # опционально
app/Models/                   # опционально, plain PHP
app/Services/                 # опционально
app/Repositories/             # опционально
app/DTO/                      # опционально, входные/выходные контракты
bootstrap/app.php
config/app.php
routes/web.php
public/index.php
router.php
bake
composer.json
```

Vue дополнительно: routes/pages.php, config/frontend.php, resources/js/app.ts, resources/js/Pages/, resources/js/Components/ (при необходимости), resources/js/generated/, resources/css/main.css, type-exports.php, bin/types-generate, package.json, vite.config.ts, tsconfig.json. Возможности DB/session текущего Vue preset: config/migrations.php, config/database.php, ignored config/database.local.php, sample, database/migrations/, bin/migrate, private storage/sessions/. Пустые каталоги только при фактической необходимости; database/migrations/.gitkeep сохраняет пустую директорию, migration metadata по умолчанию sloyka_migrations.versions (явное создание схемы владельцем dedicated DB, без миграции старых БД). HTTP не требует Vue, Bun, DB/session или types. Vue требует ext-pdo_pgsql по текущему manifest, но Welcome и typegen не требуют живой БД.

Controller переводит HTTP в действие/результат. Vue — View. Model — состояние и поведение предметной области, не обязательный ActiveRecord. Service нужен для нетривиального use case, repository — при полезной границе persistence. DTO — явная граница данных, в том числе PageProps. Не создавать слой, interface или base class исключительно по аналогии с Laravel. PHP-first routing, зависимости через constructor/method contracts, без container lookup в прикладном коде.

## Композиция и страницы

Принятый контракт: bootstrap/app.php возвращает ApplicationBuilder, HTTP выполняет build() один раз на запрос, typegen — declare() без runtime container. Регистрация модулей, routes/web.php и routes/pages.php явная. Типизированные страницы требуют PageProps и opt-in ExportSelection; literal pages не экспортировать как typed. Старые API и defaults остаются. Использовать существующий InertiaRenderer как ResultResolver, если приложение не требует собственного CSRF/flash rendering. DB config lazy; cleanup request graph сохраняется. Результаты spike и config contract ниже.

## Переход существующих локальных проектов

Автоматической миграции нет. Сменить Composer App PSR-4 src/ на app/, namespace/imports и bootstrap/route paths, Vite entry/glob/CSS/tsconfig, explicit generated target, migration directory/metadata и config/env согласованно; перегенерировать TS и build, проверить HTTP/DB roles. Не менять существующую БД/schema автоматически. Legacy defaults src/app.ts и src/generated не менять глобально; новый starter передаёт paths явно. Старый проект может остаться на прежнем layout. Проверенный checklist переноса: [создание приложения](../new-project.md).

## Результат composition spike (Task 3)

Выбран прямой existing API, без нового helper/class и без объединения route/page registries. Для одного приложения с двумя страницами: 1 composition file, 1 routes file, 1 pages file, 1 controller; typed props требуют 1 DTO и явный ExportSelection. Отдельный TaskApplication-style wrapper добавляет 1 класс/файл и второй вызов без устранения обязательных регистраций. Объединение route/page в DSL не устраняет необходимость явно объявить component/props для динамических handlers и opt-in types; потребовало бы изменения границы Routing/Frontend. Оставляем раздельные декларации.

```php
return Application::configure($root)->with(
    new HttpModule(),
    new RoutingModule($root . '/routes/web.php', resultResolver: InertiaRenderer::class),
    new FrontendModule($root . '/routes/pages.php', new ViteConfig(
        $root . '/public/build', entry: 'resources/js/app.ts', devOrigin: $origin,
    )),
);
```

bootstrap/app.php возвращает ApplicationBuilder. HTTP entrypoint: (require $root . '/bootstrap/app.php')->build() один раз в пределах request; typegen: (require ...)->declare(). DB/session modules только по explicit composition; lifecycle cleanup остаётся явным, Task 5 закрепляет безопасную границу finally. ViteConfig legacy entry и GeneratedFiles legacy target не менять по умолчанию. Все routes именованы; typed string route должен иметь supported asciiSlug constraint [A-Za-z0-9_-]+. Literal Welcome не включать в typed page exports; empty ExportSelection валиден.

Config contract для Tasks 5–6: SLOYKA_APP_DEBUG (default false; только explicit 0/1, local-only policy Task 15), SLOYKA_VITE_ORIGIN (nullable, trusted loopback validated by ViteResolver), SLOYKA_SESSION_DIR (default storage/sessions), SLOYKA_DB_NAME/USER/PASSWORD/HOST/SOCKET/PORT (complete explicit profile wins over ignored config/database.local.php; no mixing). Runner vars SLOYKA_PHP_BINARY/PORT/VITE_PORT сохраняются. Cookie name SLOYKASID явно в новом SessionConfig (legacy default TASKSID не менять). Миграции используют отдельный complete owner profile, no local fallback. No implicit env or DB provisioning. Точные ошибки и precedence matrix реализуются в Task 6; новые имена не меняют legacy consumer API.

Evidence: tests/Fixtures/ApplicationArchitecture и tests/Integration/Example/ApplicationComposition{,Sapi}Test.php. Реальный PHP cli-server: GET / (Welcome HTML, explicit resources entry), GET /dashboard/Ada с X-Inertia (typed JSON), unknown/mismatch 500 без Inertia header, missing 404. Metadata-only declare с DB config sentinel и отсутствующим session storage/build manifest; empty/typed exports, literal export rejection, duplicate/frozen registry. PHP 8.6: 4 tests / 26 assertions, exit 0; upstream Spatie deprecation как baseline. Browser/Vite build не выполнялся в этом spike, отдельные gates Tasks 8–11. Никаких изменений runtime API/пакетов для spike.
