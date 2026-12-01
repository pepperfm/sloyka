# Руководство разработчика Sloyka

Начало работы: [создание приложения](new-project.md), [структура](application-architecture.md). Примеры ниже относятся к новому layout, PHP ^8.6 и установленному Vue starter, если не сказано иначе.

## Bake и классы

    php bake list
    php bake help make:controller
    php bake make:controller Admin/UserController
    php bake make:middleware Authenticate
    php bake make:model User
    php bake make:service Billing/InvoiceService
    php bake make:repository UserRepository
    php bake make:dto UserData
    php bake make:page Admin/Dashboard

Имя полное, суффикс не добавляется. Вложенные PHP-имена через / или экранированный \, Vue — только /. Имена PascalCase ASCII, без path traversal/reserved names; существующий файл не перезаписывается. Owner-controlled project, ext-posix. Контроллер invokable, middleware реализует Sloyka\Http\Middleware\MiddlewareContract, DTO readonly; остальные классы обычные PHP. Никаких обязательных слоёв, ORM, route/DI auto-registration.

## Literal page без БД

Выполните php bake make:controller Admin/DashboardController и php bake make:page Admin/Dashboard. В контроллере замените stub на:

~~~php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageResult;

final class DashboardController
{
    public function __invoke(): PageResult
    {
        return Page::render('Admin/Dashboard');
    }
}
~~~

Внутри существующей closure в routes/web.php добавьте маршрут (и import App\Http\Controllers\Admin\DashboardController):

~~~php
$router->get('/dashboard', [DashboardController::class, '__invoke'])
    ->name('dashboard');
~~~

В closure routes/pages.php добавьте:

~~~php
$pages->add('Admin/Dashboard');
~~~

Откройте /dashboard через php bake dev. Literal page не требует type export. Vue получает компонент из resources/js/Pages/Admin/Dashboard.vue. Nuxt UI используется непосредственно, без Nuxt runtime.

## Typed page

    php bake make:dto AboutProps
    php bake make:controller AboutController
    php bake make:page About

Замените сгенерированный DTO (app/DTO/AboutProps.php):

~~~php
<?php

declare(strict_types=1);

namespace App\DTO;

use Sloyka\Core\Arrayable;

final readonly class AboutProps implements Arrayable
{
    public function __construct(public string $name)
    {
    }

    /** @return array{name: string} */
    public function toArray(): array
    {
        return ['name' => $this->name];
    }
}
~~~

Контроллер app/Http/Controllers/AboutController.php:

~~~php
<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DTO\AboutProps;
use Sloyka\Frontend\Page;
use Sloyka\Frontend\Pages\PageResult;

final class AboutController
{
    public function show(string $name): PageResult
    {
        return Page::render('About', new AboutProps($name));
    }
}
~~~

Контроллер может принимать `Sloyka\Http\Request` или получить его через `request()` внутри HTTP-запроса. `input()` читает сырое тело и отличает явный `null` от отсутствующего ключа. `str()` (`string()`), `int()` (`integer()`), `float()`, `bool()` (`boolean()`) и `array()` возвращают указанный нативный тип и используют default для отсутствующего или неподходящего значения. Например, `request()->int('count', 1)` преобразует `"42"` в `42`, а для `"12abc"` возвращает `1`. `enum()` возвращает подходящий backed enum или `null`. Эти методы не заменяют валидацию; битый JSON по-прежнему даёт HTTP 400. `query()` и `attributes()` предоставляют тот же набор методов отдельно для URL и серверных атрибутов. `native()` даёт тот же Symfony Request для сессии и интеграций.

Пакеты HTTP и Frontend регистрируют через Composer глобальные хелперы `json($data, $status = 200, $headers = [])` и `page($component, $props = [])` соответственно. Первый возвращает `JsonResponse`, второй — `PageResult` с тем же контрактом, что и `Page::render()`. После обновления пакетов импорт функций в контроллерах не нужен.

Для навигации из Inertia-контроллера верните один из результатов:

~~~php
return toRoute('tasks.index')->flash('message', 'Task created.');
return page()->flash(['message' => 'Task saved.'])->back('/tasks');
return page('Tasks/Show', $props)->flash('message', 'Task saved.');
~~~

`to_route()` создаёт редирект 303 на именованный GET-маршрут. `back('/tasks')` выбирает безопасный путь из исходного запроса и использует локальный fallback, если предыдущая страница отсутствует или находится на другом origin. `page('…')->flash()` передаёт данные в текущий ответ. Например, во Vue они доступны через `usePage().flash` отдельно от props.

Flash можно задать отдельно перед возвратом ответа:

~~~php
flash(123);
return page()->back();
~~~

Одиночное значение доступно как `usePage().flash.value`. Можно также передать карту `flash(['message' => 'Saved'])` или пару `flash('message', 'Saved')`. Эти данные относятся к текущему запросу и передаются с результатом страницы или её редиректа.

Для flash через редирект подключите `SessionModule` и оберните HTTP-запрос в `SessionBoundary`. Flash сохраняется только при отправке запланированного редиректа и доставляется один раз на целевой URL. Prefetch и конфликт версии Inertia его не расходуют. Пользовательский `ResultResolverContract` может делегировать `PageNavigation` и `PageFlash` в `InertiaRenderer::resolve()`.


В routes/web.php добавьте import App\Http\Controllers\AboutController и в closure:

~~~php
$router->get('/about/{name}', [AboutController::class, 'show'])
    ->where('name', '[A-Za-z0-9_-]+')->name('about');
~~~

В routes/pages.php добавьте import App\DTO\AboutProps и:

~~~php
$pages->add('About', AboutProps::class);
~~~

Полный type-exports.php:

~~~php
<?php

declare(strict_types=1);

use App\DTO\AboutProps;
use Sloyka\Types\Exports\ExportSelection;

return new ExportSelection(
    types: [['class' => AboutProps::class, 'name' => 'AboutProps']],
    routes: ['home', 'about'],
    pages: [['component' => 'About', 'csrf' => false]],
);
~~~

resources/js/Pages/About.vue:

~~~vue
<script setup lang="ts">
import { Link } from '@inertiajs/vue3'
import type { PageMap } from '../generated/pages'
import { route } from '../generated/routes'

const props = defineProps<PageMap['About']>()
</script>

<template>
  <UApp>
    <UContainer>
      <h1>About {{ props.name }}</h1>
      <Link :href="route('home')">Back home</Link>
    </UContainer>
  </UApp>
</template>
~~~

    php bake types:generate
    php bake types:generate --check
    bun run typecheck
    bun run build

Откройте /about/Ada. Чтобы добавить переход из Welcome, импортируйте Link и route и используйте :href="route('about', { name: 'Ada' })". PHP остаётся источником истины; generated files не редактировать вручную. --check проверяет stale/missing, не записывает. TypeScript не заменяет серверную валидацию и авторизацию. В новом starter types и migrations установлены в require (не require-dev); в старом Tasks они dev-only.

## PostgreSQL и миграции

Installer не создаёт БД и не выполняет DDL. Нужна отдельная PostgreSQL database с owner/runtime ролями. В ней владелец явно создаёт metadata schema, запрещает PUBLIC доступ и выдаёт runtime только DML/sequence права. Например, после ручного создания dedicated DB и ролей app_owner/app_runtime, в этой БД от владельца:

~~~sql
CREATE SCHEMA sloyka_migrations AUTHORIZATION app_owner;
REVOKE ALL ON SCHEMA sloyka_migrations FROM PUBLIC;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO app_runtime;
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO app_runtime;
GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO app_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE app_owner IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO app_runtime;
ALTER DEFAULT PRIVILEGES FOR ROLE app_owner IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO app_runtime;
~~~

Не выполнять этот пример на чужой или общей БД. Runtime не должен владеть БД/схемой/таблицами, иметь CREATE или membership owner. Metadata schema — только для owner, имя в config/migrations.php. Отдельно provision database CONNECT/roles через администратора.

Для runtime: cp config/database.local.example.php config/database.local.php (только если файл отсутствует), chmod 600 и заполнить локально. Либо передать полный SLOYKA_DB_NAME/USER/PASSWORD/PORT и ровно один SLOYKA_DB_HOST или SLOYKA_DB_SOCKET. Если передана хотя бы одна переменная профиля, локальный файл не дополняет её. Старые TASKS_DB_* запрещены. Не хранить owner credentials в runtime config, Git или истории команд.

Добавьте собственный класс Doctrine migration в database/migrations, namespace App\Migrations. Например Version20261201000100.php:

~~~php
<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261201000100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE notes (id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY, title varchar(200) NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE notes');
    }
}
~~~

В отдельном процессе с полным owner environment:

    php bake migrate:sync --no-interaction
    php bake migrate:status --no-interaction
    php bake migrate --dry-run --no-interaction
    php bake migrate --no-interaction

Dry-run перед применением; --no-interaction отключает подтверждение, применять только после проверки. Для пустого набора: php bake migrate latest --allow-no-migration --dry-run --no-interaction. CLI не использует database.local.php; не создаёт metadata schema самостоятельно. Не считать успешный status под runtime доказательством доступа. Runtime получает native Doctrine\DBAL\Connection через DI, использует параметры SQL, explicit transactions. Request boundary закрывает соединение и откатывает незавершённые транзакции. Не открывать DB в bootstrap/declare.

## Development / production-like build

    php bake dev --debug
    # Для HTTP: php bake serve --debug

Debug по умолчанию off; SLOYKA_APP_DEBUG=1 разрешает диагностику, --debug переопределяет 0, некорректное значение отвергается. Только непосредственный loopback CLI-server, без reverse proxy/туннеля. FPM и proxy-запросы opaque. Страница показывает ограниченные безопасные сведения, без raw exception message, SQL, credentials, trace args и внешних путей. HEAD без тела, Inertia получает обычный HTML 500. Встроенного logger нет. SLOYKA_SESSION_DIR — абсолютный private directory вне public; SLOYKA_VITE_ORIGIN — явный loopback HTTP origin с портом, Bake dev выставляет его для PHP. Не смешивать dev Vite и prebuilt режимы.

    php bake types:generate --check
    bun install --frozen-lockfile
    bun run build
    bun run typecheck
    composer install --no-dev
    unset SLOYKA_VITE_ORIGIN SLOYKA_APP_DEBUG
    php bake serve

Это проверка production-like assets без Vite, не инструкция production deployment. HTTP preset не требует Bun/typegen. Для реального deployment нужен отдельный security/operations gate, document root public/, private session storage и least-privilege DB runtime.

## Проверки framework checkout

    composer test
    composer analyse
    PHP85_BIN_DIR=/path/to/php85/bin python3 -B tooling/verify-m4-2.py

Pun проверяет стиль, а PHP 8.5 используется для низкоуровневых проверок. Новые приложения проверяются на PHP 8.6.0. Strict runner требует Python 3, POSIX, PHP, Composer, Bun, установленный Chromium (PLAYWRIGHT_BROWSERS_PATH или examples/tasks/.cache/playwright), PostgreSQL binaries и доступ к upstream registry/audit. Актуальный [Tasks regression consumer](../examples/tasks-current/README.md) использует Sloyka 0.2; исторический [Tasks](../examples/tasks/README.md) сохранён неизменным. Production readiness не заявляется.
