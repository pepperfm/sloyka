# Components Research — PHP-first Fullstack Framework

**Статус:** исследование и результаты M0; strict verify PASS.

**Версия:** 0.2 (уточнение рекомендаций после ревью). Дата исходного исследования: 28 ноября 2026 года; результаты последующих runtime-проб M0 добавлены вне исторического Active Summary.

**Предыдущие документы:** [концепция](framework-concept.md), [Developer Experience](developer-experience.md).

## Active Summary (input for $aif-plan)

Updated: 2026-11-28

<!-- aif:active-summary:start -->
Goal: проверить PHP-first композицию на минимальных воспроизводимых DI/HTTP сценариях и выбрать одну реализацию каждого механизма.

Constraints:
- PHP 8.5 — кандидат baseline; прямые Symfony-компоненты 7.4 LTS — исходная конфигурация. Зафиксировать реальные версии, platform requirements и lockfiles проб.
- HttpFoundation + Symfony Routing; сравнить thin dispatcher с HttpKernel, PHP-DI с Symfony DI. Illuminate Container — дополнительный контроль только при обоснованной необходимости.
- Предыдущие Composer dry-run подтверждают разрешение зависимостей без laravel/framework, но не поведение библиотек.
- Core не импортирует HTTP, конфигурация и декларации отделены от runtime, scope не предполагается нативным; не строить собственный контейнер, matcher или универсальные adapters.
- Без встроенного логирования: не добавлять logger, Monolog, LogModule, LOG_LEVEL или автоматические runtime logs. Транзитивные PSR-интерфейсы допустимы; исключения, результаты, тестовый/CLI output и evidence сохраняются.
- Не реализовывать production Core, Vue, БД, auth, SSR, очередь и long-running runtime в M0. Не менять глобальное окружение и чужие проекты.

Open questions: выбрать DI, HTTP lifecycle и PHP baseline по эквивалентным runtime-пробам; оценить объём собственного кода, прозрачность, lifecycle и стоимость сопровождения. Сравнить с тонкой Symfony-интеграцией, если собственная композиция не даёт пользы.
<!-- aif:active-summary:end -->

## 1. Вывод и границы исследования

Не требуется создавать новый ORM, HTTP parser, DI-контейнер, matcher, клиентский SPA-роутер или компилятор Vue. Собственная ценность находится в композиции приложения, явном жизненном цикле, удобном PHP API, типизированной связи с Vue, диагностике и согласованных defaults.

Исходные кандидаты ниже сохранены для истории. По M0 выбраны PHP-DI 7.1.1, Symfony HttpFoundation/Routing/HttpKernel 8.2.0 и PHP ^8.5 (испытан 8.5.13 CLI/cli-server). [ADR 0001](docs/adr/0001-di-container.md), [ADR 0002](docs/adr/0002-http-lifecycle.md), [ADR 0003](docs/adr/0003-php-baseline.md). Symfony Validator, Inertia 3, Vue/Nuxt UI через Vite, Spatie TypeScript Transformer, DBAL и Console остаются кандидатами.

Исходный метод: документация, Composer metadata и dry-run. Позже M0 проверил реальные DI/HTTP fixtures, clean install, 110 tests/510 assertions, PHPStan, 13 SAPI-запросов и metadata 15 маршрутов. См. [evidence](research/spikes.md). Не проведены полный security/license audit, npm-сборка, performance или production FPM/Linux. Не считать результат production-ready.

## 2. PHP и стратегия версий

Локальная команда через Local Workspace вернула PHP 8.5.13 и драйверы PDO dblib, mysql, odbc, pgsql, sqlite. Это фактическое окружение команды, а не утверждение о всех PHP runtime на машине.

PHP ^8.5 — принятое проектное требование для M1 по ADR 0003: позволяет пользоваться современным PHP и рассматривать Tempest 3.21. Платформа Composer проверяется с 8.5.0. Не повышать минимум до PHP 8.6 исключительно из желания использовать последний runtime; необходимость определяется возможностями языка и доступностью пакетов/расширений. При утверждении версии сверить требования production.

Историческая исходная рекомендация: Symfony 7.4 LTS (bug fixes до ноября 2028, security fixes до ноября 2029, PHP >=8.2). На момент первых проб рассматривалась 7.4.*, но 28.11.2026 вышел стабильный Symfony 8.2.0, и пользователь уточнил политику: latest compatible stable, без привязки к LTS. Теперь прямые Symfony-компоненты в M0 используют ^8.2, фактические версии 8.2.0 в lockfiles. Предыдущий dry-run и Active Summary сохраняются как исторические evidence; правило версий уточнено ниже и в активном плане.

Источник нового релиза: https://symfony.com/blog/symfony-8-2-0-released

Источник: https://symfony.com/releases/7.4

## 3. HTTP и жизненный цикл

| Кандидат | Что получаем | Что остаётся |
| --- | --- | --- |
| Symfony HttpFoundation | Request/Response, cookies, заголовки, сессии, работа с globals | dispatch, middleware, invocation, exception mapping |
| Symfony HttpKernel | Событийный цикл обработки, controller/argument resolvers, обработка Response | конфигурация listeners, DI, диагностика и политика lifecycle |
| PSR-7/17 + Nyholm + PSR-15 | Стандартизованные сообщения/фабрики и middleware-контракт | создание запроса из SAPI, emitter, pipeline, интеграция сессий |
| Собственный HTTP | Полный контроль | Непропорциональная стоимость корректности и безопасности |

HttpFoundation 8.2.0 имеет три прямые обязательные пакетные зависимости: deprecation-contracts, polyfill-deepclone, polyfill-mbstring. HttpKernel 8.2.0 дополнительно опирается на event-dispatcher, error-handler и другие пакеты. Nyholm PSR-7 1.8.3 требует psr/http-factory и psr/http-message; сам по себе не является HTTP-сервером или middleware dispatcher. Цифры относятся к указанным версиям, не к полному дереву и не к предложенной 7.4.

Рекомендация: HttpFoundation как baseline. Использовать его Request, Response, JsonResponse, RedirectResponse непосредственно либо через тонкие фабрики. Не наследовать собственные классы только ради переименования методов. Page::render из DX — кандидат фабрики самостоятельного PageResult с явной нормализацией в Response; смешанный handler возвращает Response|PageResult. Это согласованная рабочая гипотеза архитектуры, не результат runtime-пробы.

Два варианта lifecycle сравнили на одной пробе:
- тонкий собственный dispatcher (match → middleware → invoke → normalize → response/error);
- Symfony HttpKernel с готовыми resolvers и явно зарегистрированными listeners.

По ADR 0002 выбран HttpKernel. Он не уменьшил LOC конкретного fixture, но передаёт upstream базовые обязанности kernel и снижает риск роста собственного dispatcher. Не строить одновременно event-kernel и второй pipeline. Around-middleware API и session lifecycle ещё не подтверждены.

PSR-15 зависит от PSR-7, поэтому нельзя заявлять нативную PSR-15-совместимость middleware на HttpFoundation без bridge. PSR-11 и PSR-6/16 можно принимать независимо, когда их семантика подходит. PSR-3 как транзитивная зависимость библиотек допустим, но фреймворк не вводит собственный logger или Monolog как прямую зависимость.

Источники:
- https://packagist.org/packages/symfony/http-foundation
- https://packagist.org/packages/symfony/http-kernel
- https://symfony.com/doc/current/components/http_kernel.html
- https://packagist.org/packages/nyholm/psr7

## 4. Routing

Symfony Routing обеспечивает именованные маршруты, требования к параметрам, matcher и URL generator. В метаданных 8.2.0 обязательная пакетная зависимость только deprecation-contracts; список require-dev не является списком runtime-зависимостей потребителя. Есть также conflicts с рядом более старых Symfony-компонентов, если они присутствуют.

FastRoute — альтернатива для сопоставления URI и метода, но не полноценный DX именованных маршрутов и генерации URL. Просмотренная ветка 2.0.0-beta1 является prerelease; не закладывать её в stable-сборку без отдельного основания.

Вывод: Symfony Routing первым. Свой слой определяет удобное объявление get/post/group/name/middleware, но matcher и URL generator остаются готовыми. Общий реестр служит генератору TS. Самописный matcher только если обнаружится конкретное ограничение, а не ради сокращения одного пакета.

Проба: GET/HEAD, 405 и Allow, 404, приоритет статического и динамического маршрута, optional parameters, regex constraints, дубли имён, URL encoding, генерация query, base path, trailing slash, хост/схема и проверка доверия к Host. Не обещать все эти функции в v0.1, но определить поддерживаемое подмножество.

Источники: https://packagist.org/packages/symfony/routing ; https://packagist.org/packages/nikic/fast-route

## 5. Контейнер

| Кандидат | Сильная сторона | Ограничение для нас |
| --- | --- | --- |
| PHP-DI 7.1.1 | Framework-agnostic autowiring, definitions, invoker, компиляция | scope запросов и правила регистрации всё равно наши |
| Illuminate Container 13 | Удобные bind/singleton/scoped, привычный API | contracts/reflection, Laravel-ориентированные атрибуты, глобальные механизмы не использовать по умолчанию |
| Symfony DI | Definitions, aliases, compile-time проверки | больше явной конфигурации, autowiring не равен произвольному разрешению всех классов |
| Tempest Container 3.21 | Современный PHP, отдельный пакет | точные зависимости на Tempest Reflection, проверить scope и публичный API |

PHP-DI требует php-di/invoker, psr/container, laravel/serializable-closure, но не laravel/framework. Illuminate Container 13.44.1 требует contracts, reflection, psr/container и polyfills. Tempest Container 3.21.0 требует PHP ^8.5, psr/container ^2 и tempest/reflection ровно 3.21.0. Точные связи Tempest могут связывать обновления нескольких его компонентов.

По ADR 0001 выбран PHP-DI: оба DI прошли обязательные сценарии, Symfony DI лучше ранней диагностикой, PHP-DI компактнее для concrete autowiring. Illuminate не понадобился. Изоляция основана на новом графе на запрос; native reuse с заменой identity у обоих сохраняет захваченную зависимость.

Требования:
- один контейнер для сборки приложения; зависимости интерфейсов регистрируются явно;
- autowiring классов допустим; scalar/union и неоднозначные зависимости должны выдавать полезную ошибку;
- нет service locator в бизнес-коде, request-specific объекты не становятся singleton приложения;
- PSR-11 как граница чтения, но регистрация и scope не стандартизованы PSR-11;
- собственный lifecycle-контракт и интеграция scope, без собственной универсальной DI-обёртки;
- диагностика происхождения binding, циклических зависимостей и конфликтов модулей.

Проба: constructor injection, alias, factory, immutable config, две последовательные обработки с разными пользователями, release scope после exception, консоль и queue worker. Проверить способ инспекции без опасной утечки значений, происхождение явного binding и override. Freeze собственных деклараций не означает запрет lazy resolution или внутренних кешей контейнера.

Источники:
- https://packagist.org/packages/php-di/php-di
- https://php-di.org/doc/
- https://packagist.org/packages/illuminate/container
- https://packagist.org/packages/symfony/dependency-injection
- https://packagist.org/packages/tempest/container

## 6. Валидация и mapping

Symfony Validator — предпочтительный первый кандидат: самостоятельный компонент, constraints для значений и объектов, группы правил и violations. В просмотренной версии 8.2.0-RC1 обязательны четыре пакета: deprecation-contracts, два polyfill и translation-contracts. Illuminate Validation 13.44.1 требует целый набор Illuminate-компонентов, включая container, support, collections, translation, а также email-validator, brick/math и HttpFoundation.

Illuminate может быть удобнее для привычных строковых и fluent rules, особенно если приложение уже использует Illuminate. Но это не повод включать его в ядро. Сравнить эквивалентные правила: required, string, length, integer, enum, nested arrays, optional/nullable, custom rule и локализация. Symfony Validator не является полноценным mapper входного HTTP payload в typed DTO. Например, передавать произвольное значение в конструктор string до проверки нельзя: TypeError не должен заменять validation error.

Предпочтительный порядок: разобрать вход → проверка структуры и неизвестных полей → правила → контролируемое преобразование → DTO → бизнес-операция. Исследовать Symfony Serializer/PropertyInfo для сложных контрактов, но не делать обязательными до подтверждения. Не создавать сразу свой fluent DSL: сначала проверить native constraints, затем добавить только сокращения, которые действительно нужны. Правила уникальности с БД не гарантируют отсутствие гонок; нужна уникальность на уровне БД.

Формы из developer-experience.md описывают желаемое поведение, а не утверждённые имена Rules и InputValidator. Тип ошибки должен содержать путь поля, сообщения и, при необходимости, машинный код; frontend-адаптер преобразует его в свой контракт.

Источники:
- https://packagist.org/packages/symfony/validator
- https://symfony.com/doc/7.4/validation.html
- https://packagist.org/packages/illuminate/validation

## 7. База данных

| Кандидат | Свойства | Рекомендация |
| --- | --- | --- |
| PDO | Нативные prepared statements и транзакции | Допустим для простого приложения, без обёртки ядра |
| Doctrine DBAL 4 | Query Builder, типы, платформы, schema introspection | Первый кандидат модуля БД |
| Doctrine ORM | Data Mapper, Unit of Work, mapping, identity map | Опция, не обязательный слой |
| Illuminate Database 13 | Query Builder, Eloquent, familiar fluent API | Альтернатива для приложения с потребностью в Eloquent |
| Tempest Database | Современный API из экосистемы Tempest | Исследовать отдельно, если DX даёт существенную выгоду |

DBAL 4.6.0 требует PHP ^8.2 и три пакета: doctrine/deprecations, psr/cache, psr/log. DBAL не включает PDO-драйвер PostgreSQL: проверять ext-pdo_pgsql на окружении. Illuminate Database требует PDO, множество Illuminate-компонентов и serializable-closure. Просмотренные метаданные Tempest Database 3.5.0 (страница устаревшая) показывают точные связи с container, mapper, event-bus, intl, support; нельзя переносить эти точные версии на текущий релиз без дополнительной проверки.

Doctrine DBAL не требует DoctrineBundle или полного Symfony. Используем Connection непосредственно, без собственной модели ORM. Для миграций кандидат doctrine/migrations, для ORM — doctrine/orm. Подтверждена только зависимость DBAL в Composer-пробе; миграции и ORM в неё не включены.

Свой модуль обеспечивает конфигурацию соединения, явный lifecycle, CLI-интеграцию миграций и тестовые helpers при необходимости. Проверить реальные PostgreSQL bool, bigint, numeric, timestamps, транзакции, savepoints, повторный запуск worker, закрытие соединений, интеграцию исключений и rollback. Не обещать кросс-СУБД переносимость произвольного SQL.

Источники:
- https://packagist.org/packages/doctrine/dbal
- https://www.doctrine-project.org/projects/dbal.html
- https://packagist.org/packages/doctrine/migrations
- https://packagist.org/packages/doctrine/orm
- https://packagist.org/packages/illuminate/database
- https://packagist.org/packages/tempest/database

## 8. Frontend: не создавать свой Inertia

Официальный inertiajs/inertia-laravel v3.8.0 требует laravel/framework ^11.35|^12.0|^13.0. Для самостоятельного ядра он не подходит как прямая зависимость. Но протокол Inertia 3 публичный, клиент @inertiajs/vue3 переиспользуем. Существование сторонних Symfony adapters (jh3ady/inertia-bundle, nytodev/inertia-bundle) подтверждает альтернативность backend, но это не доказательство независимости этих пакетов от FrameworkBundle. Их пригодность проверяется отдельно; не подключать полный Symfony ради адаптера.

Рекомендация: маленький самостоятельный серверный адаптер Inertia на выбранных HTTP-типах. Сначала изучить реализацию и тесты upstream и community adapters, не форкать вслепую. Зафиксировать версию протокола и совместимую версию npm-клиента. Не объявлять полную совместимость до contract tests.

Минимальный профиль:
- начальный HTML с безопасно сериализованным page object, asset entrypoints;
- X-Inertia запрос получает page object как JSON, корректные заголовки и Vary;
- серверные маршруты, page resolver, формы, success redirect 303 и validation error bag;
- обработка версии assets, redirects и 409 control responses; не повторять mutation из-за смены версии;
- errors, flash, shared props, безопасные redirects, CSRF, авторизация;
- навигация back/forward и обработка non-Inertia responses, браузерный тест.

Важно: Inertia v3 изменил начальный HTML-контракт. JSON находится в script type=application/json с data-page, соответствующим id root; старая запись JSON в атрибут root div не читается текущим клиентом. Сериализация должна предотвращать выход из script (включая закрывающий тег из пользовательских данных). В v3 нужно учитывать X-Inertia-Redirect и правила 409 с X-Inertia-Location, версию assets, prefetch и фоновые запросы. Не переносить примеры v2 автоматически.

Следующий профиль: partial reload, deferred/once/merge props, история, SSR, расширения протокола. Поддержку каждого явно отмечать. Не изобретать клиентские useForm, Link, навигацию, optimistic updates или history, если их обеспечивает upstream. Независимый API оставлять отдельным режимом; не заставлять Vue ходить в REST для каждой страницы.

Источники:
- https://inertiajs.com/docs/v3/core-concepts/the-protocol
- https://inertiajs.com/docs/v3/installation/server-side-setup
- https://packagist.org/packages/inertiajs/inertia-laravel
- https://github.com/inertiajs/inertia
- https://packagist.org/packages/jh3ady/inertia-bundle
- https://packagist.org/packages/nytodev/inertia-bundle

## 9. Vue, Nuxt UI, Vite, SSR

Nuxt UI официально документирует standalone Vue, Vite и Inertia, включая режим ui({ router: 'inertia' }), Vue plugin и шаблоны для Laravel и AdonisJS. Это снимает необходимость писать собственную UI-библиотеку, свой router bridge или подключать Nuxt/Nitro для обычной страницы. Использовать текущую документированную схему:
~~~ts
import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import ui from '@nuxt/ui/vite'

export default defineConfig({
  plugins: [vue(), ui({ router: 'inertia' })],
  build: { manifest: true },
})
~~~

Пример неполный: entrypoint, CSS, alias, root и Vue plugin настраиваются отдельно. Page resolver может пользоваться import.meta.glob; helper Laravel не обязателен. Проверить ULink с Inertia и UForm с ошибками useForm. Не копировать laravel-vite-plugin, если он завязан на Laravel: Vite имеет официальный backend integration guide для dev URL, production manifest и CSS/imports.

Наш собственный код: PHP asset resolver с manifest, dev-mode URL и безопасной обработкой entrypoints, небольшой Vite glue при необходимости, согласованные starter templates, генерация route/props типов. Autoimports использовать из Nuxt UI/Vite и существующих плагинов, не писать свой AST transform без причины.

SSR отдельным модулем: Vue server renderer / Inertia SSR и JS runtime. PHP готовит page object; JS выполняет рендер без серверных бизнес-операций. Проверить совместимость Bun или Node с выбранными версиями Vite/Inertia/Nuxt UI, hydration, отказ SSR и isolation. JS-сборка и SSR ещё не запускались.

Источники:
- https://ui.nuxt.com/docs/getting-started/installation/vue
- https://vite.dev/guide/backend-integration.html
- https://inertiajs.com/docs/v3/installation/server-side-setup

## 10. TypeScript-контракты

Spatie TypeScript Transformer 3.3.1 имеет самостоятельный пакет spatie/typescript-transformer, не требует laravel/framework напрямую. В метаданных: phpstan/phpdoc-parser, roave/better-reflection, file-system-watcher, php-structure-discoverer и symfony/process. Laravel-адаптер отдельный. Генератор нужен в dev/CI, не в runtime web-запроса. Dry-run подтвердил отсутствие полного Laravel в графе, но транзитивно появились отдельные Illuminate-пакеты и spatie/laravel-package-tools.

Spatie может снять большую часть работы по преобразованию PHP DTO/enums в TS. Она не устанавливает автоматически связь между произвольным вызовом Page::render и конкретным типом props нашего фреймворка. Необходимо определить явный реестр экспортируемых контрактов и границы сериализации.

Четыре части:
1. DTO → TS: готовый transformer, ограниченный набор поддерживаемых форматов, тест на фактическую сериализацию.
2. Route registry → TS: собственный маленький генератор именованных маршрутов, методов, параметров и URL builder; сравнить output с PHP URL generator. Wayfinder не считать готовым для независимого ядра.
3. Page registry → TS: сопоставление имени страницы с props DTO. Для динамического имени требовать явный контракт; простой литерал можно поддержать позднее при надёжном анализе.
4. Wire input → TS: явный экспорт сетевого контракта; переиспользовать тип DTO только при совпадении представлений. Form state может отличаться от wire input. Все реестры читаются из общей декларативной фазы, без выполнения контроллеров, создания runtime-контейнера, БД и production-секретов.

Проверки: union, nullable vs optional, list<T>, enum backing value, bigint, decimal, dates, nested DTO, запрещённые поля, deterministic output, invalid names, устаревшие generated файлы. Секреты и произвольная рефлексия private полей не экспортируются.

Источники:
- https://packagist.org/packages/spatie/typescript-transformer
- https://spatie.be/docs/typescript-transformer/v3/introduction
- https://spatie.be/docs/typescript-transformer/v3/installation

## 11. Остальные возможности и ответственность

| Возможность | Первый кандидат | Что остаётся фреймворку |
| --- | --- | --- |
| Console | symfony/console | Регистрация команд, DI, lifecycle |
| Queue | symfony/messenger + подходящий transport | Routing сообщений, worker scope, retry/failure policy, shutdown |
| Events | symfony/event-dispatcher или PSR-14 реализация | Явная регистрация и область жизни |
| Cache | symfony/cache | Конфигурация, namespace, PSR-6/16 |
| Storage | league/flysystem | Настройка адаптеров по потребности |
| Sessions | HttpFoundation Session | Storage, cookie policy, lifecycle, fixation protection |
| Authentication/CSRF | Symfony Security components как кандидаты | Согласованный HTTP flow, проверки доступа и тесты |
| Process | symfony/process | Dev supervisor только при необходимости |

Symfony Console 8.2.0 и Messenger 8.2.0 опубликованы как отдельные MIT-пакеты. Messenger может потребовать отдельный transport, например Redis или Doctrine; это не подтверждает наличие готовой связки со всеми desired features. Не проектировать очередь, планировщик, mail, broadcasting, observability до появления реального сценария. Поддерживаемый PHP runtime и нужные extensions проверяются для каждой возможности отдельно. Не обещать аналог Horizon, Octane или Boost.

Auth — наиболее чувствительная зона после frontend-адаптера. Не использовать самописное хеширование, токены или криптографию. Проверить готовые компоненты Symfony Security отдельно от FrameworkBundle; интеграция должна покрывать 401/403, CSRF, secure cookies, rate limiting, session regeneration, безопасные redirects, доверенные proxies, утечку ошибок, multi-user isolation. До этого прототип только локальный, не production.

Источники:
- https://packagist.org/packages/symfony/console
- https://packagist.org/packages/symfony/messenger
- https://packagist.org/packages/symfony/security-http
- https://packagist.org/packages/illuminate/queue

Остальные пакеты в таблице — кандидаты, их метаданные и совместимость отдельно не проверены.

## 12. Фактическая проверка Composer

Через Local Workspace выполнены независимые dry-run в временных каталогах, удалённых после завершения. Прямые требования: php ^8.5, config.platform.php 8.5.0. Для прямых Symfony-пакетов 7.4.*; PHP-DI ^7.1, Illuminate ^13.0, DBAL ^4.6, Spatie ^3.3. Команда:

~~~sh
composer update --dry-run --no-install --no-plugins --no-scripts --no-interaction --no-progress
~~~

Все шесть запусков завершились с exit code 0; vendor не создан. Полный laravel/framework отсутствует во всех полученных списках. Считаем количество строк Locking (включая прямые и транзитивные пакеты), а не размер файлов или время загрузки. PHP и системные расширения в этот счёт не входят.

| Сборка | Пакетов | Вывод |
| --- | ---: | --- |
| HttpFoundation + Routing + PHP-DI | 8 | Минимальная контрольная конфигурация |
| HttpFoundation + Routing + Symfony DI | 9 | Почти та же компактность |
| HttpFoundation + Routing + Illuminate Container | 15 | Дополнительные Illuminate-пакеты и polyfills |
| Первая + HttpKernel | 17 | Цена готового событийного lifecycle, не оценка производительности |
| Первая + Validator + DBAL + Console | 21 | Базовая прикладная сборка |
| Предыдущая + Spatie TypeScript Transformer | 39 | Dev-инструмент увеличивает полное дерево на 18 пакетов |

В последней сборке выбраны:
- php-di/php-di 7.1.1; php-di/invoker 2.3.7;
- symfony/http-foundation 7.4.25, routing 7.4.24, validator 7.4.25, console 7.4.24;
- doctrine/dbal 4.6.0;
- spatie/typescript-transformer 3.3.1.

Дополнительные факты: PHP-DI тянет laravel/serializable-closure, а генератор типов — транзитивно Illuminate Collections/Contracts/Conditionable/Macroable и spatie/laravel-package-tools. Это отдельные пакеты, не Laravel runtime. Symfony 7.4.* на прямых требованиях не означает, что весь граф остаётся 7.4: Composer выбрал, например, symfony/string 8.2.0 и symfony/process 8.2.0. Если нужен строго единый LTS-граф, проверить его отдельно, а не произвольно запретить все transitive 8.x.

Последняя проверка Composer вывела отсутствие известных уязвимостей в проверенном графе на тот момент. Это не security audit и не гарантия отсутствия уязвимостей. Dry-run проверяет SAT-разрешение и platform constraints, но не поведение API, конфигурацию сервисов, фактическое исполнение или лицензии всего дерева. Реальный lockfile проекта не создавался.

Генератор типов рекомендовано держать в require-dev или отдельном build-tool package. На этапе 3 проверить фактический production install --no-dev и запуск приложения с prebuilt assets. На этапах 1–2 отдельно проверить чистые Core/HTTP и frontend on/off installs; финальная упаковка позже. Не использовать package count как доказательство лучшей скорости или качества.

## 13. Что пишем сами, что не пишем

| Свой код | Готовое решение |
| --- | --- |
| Composition root, modules, lifecycle | DI-container |
| Явный route registry и удобный API | Matcher и PHP URL generator |
| HTTP glue, политика аргументов и lifecycle приложения | HttpFoundation, HttpKernel (ADR 0002) |
| Input mapping и согласованный error contract | Validator |
| Page registry, server adapter, assets | Inertia Vue client, Vue, Nuxt UI, Vite |
| Генерация именованных маршрутов и page contracts | Spatie DTO transformer |
| CLI glue и проверки конфигурации | Symfony Console, Composer, Vite, test runner |
| Интеграции и тесты жизненного цикла | DBAL/ORM, queue, cache, storage |

Наиболее рискованная собственная часть — не matching маршрутов, а корректная связка HTTP lifecycle, сессий, протокола Inertia, ошибок, авторизации и type generation. Не считать её тривиальной из-за небольшого размера PHP-адаптера.

## 14. Исторический порядок исследования и актуальный итог

Исходный план до проб: описать границы ядра, module registration, request/job scopes, HTTP contract, page result, маршрутизацию, сборку и типизацию. DI, HTTP lifecycle и PHP baseline теперь выбраны по ADR 0001–0003; имена пакетов, auth/SSR и лицензия остаются открытыми. Не вводить универсальные интерфейсы между DBAL/ORM, контейнерами и HTTP-реализациями без сценария.

Порядок проверок после согласования архитектуры:

1. Изолированная установка выбранных базовых пакетов и smoke test: два маршрута, DI, middleware, 404/405, exception mapping, CLI; сравнить HttpKernel и thin dispatcher, PHP-DI и Symfony DI.
2. Inertia 3: начальный HTML, JSON navigation, redirect, error bag, asset mismatch, CSRF и безопасная сериализация. Поднять Vue + Nuxt UI через Vite, проверить ULink, UForm и историю. Использовать текущие версии клиента и документации, а не примеры v2.
3. Типизация: один TaskData/TaskIndexProps, именованный маршрут и form input; изменить PHP и убедиться, что typecheck замечает изменение. Проверить generated output и реальный JSON.
4. DBAL: PostgreSQL, запись в транзакции и проверка типов; отдельно миграции.
5. Сравнить эквивалентный сценарий с Laravel + Inertia и Nuxt по методологии DX. Если преимущества не подтверждаются, не расширять framework автоматически.

Очереди, SSR, auth для production, долгоживущий worker и эксплуатационные модули — отдельные проверки, а не обязательный объём первого spike. Поддержку заявляем только после тестов.

**Актуальный итог M0:** DI и HTTP решения подтверждены ограниченными runtime-пробами; PHP baseline выбран, clean install и cli-server проверены. Frontend и остальные кандидаты ещё не испытаны. Итоговый gate пройден; следующий этап — отдельный M1 Core/HTTP, не production deployment. Исторический Active Summary сохранён для проверки исходного M0-плана; при подготовке M1 его актуализировать отдельно.
