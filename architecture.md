# Architecture — PHP-first Fullstack Framework

**Статус:** M0–M4 и M4.2 технически приняты; experimental split-дистрибуция опубликована. M5–M7 и дополнительные опциональные модули одобрены 01.12.2026; ещё не реализованные контракты являются целевой архитектурой.

**Версия:** 0.4 (реализация M1).

**Основание:** [концепция](framework-concept.md), [DX](developer-experience.md), [исследование компонентов](components-research.md).

## 1. Архитектурное решение

Самостоятельный прогрессивный PHP-first фреймворк. Не оболочка над Laravel, не набор обязательных сервисов, не панель управления существующей экосистемой.

Ядро владеет композицией приложения и жизненным циклом. Модули владеют прикладными возможностями. Сторонние библиотеки реализуют механизмы, для которых уже существуют качественные решения.

Прикладной код может непосредственно использовать публичные типы и API выбранных библиотек. Собственный контракт вводится только на границе ответственности фреймворка. Не создаём универсальные адаптеры для всех контейнеров, ORM и HTTP-стандартов.

### 1.1. Статус решений

| Решение | Статус |
| --- | --- |
| Собственное композиционное ядро, PHP-first маршрутизация | Реализованы в M1 |
| Vue 3 + Nuxt UI, опциональный frontend | Реализован в M2 example |
| PHP ^8.5 (low-level), ^8.6 (console/sloyka-installer/starters), PHP-DI 7.1.1 | Выбрано по ADR 0001/0003 и M4.2; испытаны PHP 8.5.13 и 8.6.0 |
| HttpFoundation, Symfony Routing, HttpKernel 8.2.0 | Выбрано по ADR 0002; HTTP/SAPI-пробы прошли |
| Doctrine DBAL, Symfony Console | DBAL реализован в M4; Console/Bake реализован в M4.1–M4.2, расширение прикладного CLI предстоит |
| Inertia 3, Vite | M2 выбранные компоненты; генерация TS отдельно в M3 |
| Новый DI graph на SAPI-запрос | Проверен в M0; shared только внутри графа |
| Auth, Events, Queue, Cache, Storage, Scheduler, Mail, SSR, WebSocket | Одобренные опциональные направления M5–M6; конкретные библиотеки и гарантии проверяются перед реализацией |
| Sloyka, MIT; публичная стабильность API | Имя/лицензия приняты, split-пакеты публикуются на Packagist |

[ADR 0001](docs/adr/0001-di-container.md), [ADR 0002](docs/adr/0002-http-lifecycle.md), [ADR 0003](docs/adr/0003-php-baseline.md) и [результаты M0](research/spikes.md) подтверждают выбранные компоненты и ограниченные HTTP/DI/metadata сценарии. Воспроизводимая установка и PHP cli-server проверены. Реальные пакеты и публичный HTTP API описаны в [docs/m1-runtime.md](docs/m1-runtime.md); остальной API — эскизы. Optional modules, PHP-FPM/Linux и worker не испытаны.

## 2. Логическая архитектура

~~~mermaid
flowchart TD
    App[Прикладной код] --> Core[Core: сборка и конфигурация]
    App --> Http[HTTP: запрос и ответ]
    App --> Routing[Routing: маршруты и URL]
    App --> Vue[Frontend: страницы и формы]
    App --> Data[Database: опционально]
    Http --> Core
    Routing --> Http
    Vue --> Routing
    Vue --> Http
    Data --> Core
    Console[Console] --> Core
    Queue[Queue] --> Core
    Gen[Build tools: TS contracts] --> Routing
    Gen --> Vue
    Core --> DI[Готовый DI]
    Http --> HF[HttpFoundation]
    Routing --> SR[Symfony Routing]
    Vue --> Inertia[Inertia server adapter]
    Data --> DBAL[DBAL / выбранная библиотека]
    Inertia --> Client[Vue + Nuxt UI + Vite]
~~~

Стрелки показывают логическую зависимость потребителя от возможности, а не утверждённые Composer-пакеты. В частности, интеграция HTTP + Routing собирается в композиционном корне: HTTP-контракт не обязан знать конкретный matcher. Routing реализует необходимую HTTP-диспетчеризацию либо подключает её через явно зарегистрированные сервисы.

Направление зависимостей: Core не импортирует HTTP, маршруты, CLI, Vue, БД или их типы. HTTP не зависит от Vue, базы или auth. Frontend зависит от HTTP и маршрутизации, но не наоборот. Queue/Console не должны требовать HTTP. Build tools могут читать реестры, но runtime не зависит от генератора TypeScript.

Логические границы не требуют сразу нескольких репозиториев и отдельных релизов. На первом этапе проверяем их в одном репозитории. Запрещены циклические зависимости модулей и обратные импорты из Core в расширения.

## 3. Состав и ответственность Core

Минимальные обязанности:
- ApplicationBuilder / composition root: принимает путь проекта, конфигурацию и список модулей.
- Module registry: идентичность, зависимости и порядок регистрации.
- Сборка DI definitions, создание одного application container.
- Application: неизменяемая после сборки конфигурация и доступ к зарегистрированным точкам входа.
- Базовые правила lifecycle и освобождения ресурсов, общая диагностика сборки.

Core не содержит ORM, Router, Request, Session, Validator, Event Bus, CLI или генератора файлов. Не вводим собственный event dispatcher ради lifecycle: достаточно явных этапов, пока нет реальной потребности в событиях.

Публичный API M1 остаётся компактным. Bootstrap ниже соответствует работающему примеру.

~~~php
return Application::configure(__DIR__)
    ->with(
        new HttpModule(),
        new RoutingModule(routes: __DIR__ . '/routes.php'),
    )
    ->build();
~~~

RoutingModule принимает путь деклараций; public/index.php вызывает HttpEntrypoint::serve(callable bootstrap) после consumer autoload. Core не импортирует HTTP-типы и не содержит routes()/runHttp(). Fluent shortcut допустим только в отдельном web composition builder при доказанной пользе. Не добавлять динамический __call.

## 4. Модули: явная композиция, не plugin marketplace

Модуль — единица регистрации сервисов и конфигурации, не изолированный микросервис и не обязательный Composer-пакет.

Реализованный минимальный контракт:

~~~php
interface Module
{
    public function id(): string;

    /** @return list<string> */
    public function dependencies(): array;

    public function register(Registration $registration): void;
}
~~~

Registration — ограниченный интерфейс этапа сборки, не общий контейнер и не объект HTTP-запроса. Он предоставляет нужные операции объявления definitions выбранного DI и типизированной конфигурации. Не создавать независимый универсальный язык DI поверх DI: конкретный способ регистрации зависит от результата технической пробы.

Последовательность сборки:
1. Собрать явно переданные модули и конфигурацию.
2. Проверить идентификаторы, обязательные зависимости, циклы, несовместимые registrations.
3. Определить детерминированный порядок: зависимости раньше потребителей; среди независимых сохранять порядок декларации.
4. Выполнить единую декларативную фазу: definitions и метаданные маршрутов, страниц, экспортируемых контрактов и команд. Не создавать controllers/services, не выполнять бизнес-логику и I/O, кроме чтения деклараций и необходимой несекретной конфигурации.
5. Проверить и зафиксировать декларации. Build tools используют этот же результат без запуска runtime; не требуется БД или production-секреты.
6. Только для runtime построить контейнер, проверить необходимые runtime-настройки и доступность entrypoints; разрешать сервисы согласно выбранному DI.
7. Зафиксировать состав модулей, декларации и правила binding. Lazy resolution, внутренний кеш DI и создание operation-specific объектов не являются изменением конфигурации.

Отсутствующая обязательная зависимость модуля — ошибка сборки, а не скрытая автоустановка. Повторный id — ошибка, если не определена явная операция замены. Коллизии явных bindings на этапе регистрации диагностируются; переопределение допускается явной пользовательской конфигурацией. На этапе 0 определить, как выбранный DI позволяет обнаружить источник binding и контролировать override без второго контейнера. Freeze относится к декларациям, а не ко всем внутренним мутациям стороннего DI. Один модуль может объявить несколько сервисов. Не добавлять lifecycle hook boot() до необходимости; если потребуется, отдельная фаза после завершения всех регистраций, не изменяющая definitions.

Для прототипа достаточно статического реестра. Не нужны discovery, динамическая загрузка плагинов, marketplace, версионирование внутренних событий или hot reload графа модулей.

Конфигурация: обычные PHP-файлы и типизированные config-объекты; env читается на границе composition root. Секреты не попадают в экспорт типов, логи и page props. Не требуется отдельный формат DSL/TOML. Необходимые параметры проверяются до запуска, а необязательные возможности не требуют фиктивных значений.

## 5. Жизненный цикл и DI

~~~mermaid
flowchart TD
    Start[SAPI request] --> Build[Build fresh application graph]
    Build --> Handle[HttpKernel handles request]
    Handle --> Close[Release operation resources in finally]
    Close --> Send[Send non-streamed Response]
    Send --> Stop[End request]
~~~

Application/operation scope — логические границы, не обещание native scope API. В первой SAPI-модели один новый graph на запрос, shared только внутри этого graph. Transient и переиспользование безопасных application services между операциями требуют отдельных контрактов. Shared-сервис не должен захватывать state более короткого lifetime, если позже появится повторное использование graph.

Для первого прототипа обычный PHP SAPI: один application на запрос, без обещания повторного использования контейнера в worker. Однако request context не становится глобальным singleton, а входной Request передаётся явно. Это упрощает переход к долгоживущим процессам без проектирования полноценного scope engine заранее.

PHP-DI выбран после сравнения с Symfony DI 8.2.0: оба прошли обязательные DI-сценарии, PHP-DI требует меньше явных регистраций concrete classes, но в испытанном режиме сообщает ряд ошибок при resolve вместо compile. Оба сохраняют старую constructor-injected identity при мутации уже разрешённого графа. Поэтому не вводим native scope или worker reuse. Собственные декларации контролируют provenance, duplicates/explicit override и freeze; нативные lazy caches не запрещаются. PSR-11 не стандартизирует lifecycle/registration. Не выводить upstream diagnostics со значениями definitions в публичные ошибки.

Обработка HTTP:
- Request создаётся из SAPI на границе HTTP entrypoint.
- Конфигурация trusted proxies/hosts применяется до использования URL и IP.
- Контекст операции открывается до разрешения request-specific сервисов.
- Обработка возвращает Response; нормализация и обработка ошибок завершаются до отправки.
- Ресурсы освобождаются в finally. Для streaming response, если добавим поддержку, scope закрывается после завершения передачи, не до неё.
- Ошибка при cleanup диагностируется без раскрытия чувствительных данных.

Тестовый клиент использует тот же lifecycle и HTTP handler. CLI и worker имеют свои entrypoints, не подделывают HTTP-запрос. Долгоживущий runtime включается только после тестов двух последовательных операций, исключений, транзакций и отсутствия утечек между пользователями. Изоляция параллельных операций отдельная задача.

## 6. HTTP и Routing

Базовые публичные типы — Symfony HttpFoundation Request и Response. Не вводим свои дублирующие HTTP-классы без доказанной пользы. Для JSON/redirect используем стандартные ответы или тонкие фабрики.

По ADR 0002 выбран Symfony HttpKernel: оба варианта прошли единый контракт (38/157 каждый), thin меньше по LOC, но уже самостоятельно воспроизводит базовые обязанности kernel. M0 использовал native RouterListener; M1 выносит один native UrlMatcher перед единственным HttpKernel (см. уточнение ADR 0002), чтобы route middleware мог остановить обработку до controller construction. Используем RequestStack, ControllerResolver с PHP-DI, ArgumentResolver/ValueResolver и события результата/исключения; не подключаем второй RouterListener. Наши обязанности: композиция, строгая политика аргументов, нормализация зарегистрированных результатов, error mapping, middleware contract и lifecycle приложения. Не создаём альтернативный dispatcher, FrameworkBundle или прикладной EventBus ради kernel events.

~~~mermaid
flowchart TD
    Request[Request] --> Outer[Общие middleware]
    Outer --> Match[Symfony matcher]
    Match --> RouteMiddleware[Middleware маршрута]
    RouteMiddleware --> Invoke[Handler / аргументы]
    Invoke --> Result[Response или зарегистрированный result]
    Result --> Normalize[Нормализация результата]
    Normalize --> Response[Response]
    Match -. ошибка .-> Error[Exception mapping]
    Invoke -. ошибка .-> Error
    Error --> Response
~~~

Целевой порядок middleware явный: общие охватывают matching и route middleware; route middleware запускаются до handler. M0 подтверждает stage order, short circuit и finally cleanup через fixture events/markers, но не полноценный around-middleware API и обработку возвращённого Response; это обязательная проба M1. Session start должен предшествовать CSRF и auth, а сохранение session происходит до отправки ответа. Exception boundary охватывает весь pipeline. В M1 Tasks 9–12 этот around contract реализован и проверен: Middleware::handle(Request, Closure): Response, lazy class/closure resolution, однократный синхронный next с тем же Request, response post-processing и finally; typed input errors/404/405/kernel errors возвращаются как Response в соответствующей границе, thrown middleware errors маппятся outer boundary после unwind. Session/auth и persistent worker остаются открытыми. Для исключений из route middleware определяем порядок завершения session и преобразования ответа; проверяем интеграционными тестами, а не только диаграммой.

M2 research уточняет HTTP lifecycle: обычный around middleware завершается до `Response::prepare()`, поэтому session commit нельзя привязывать к его unwind. Добавлена явная optional `aroundPreparedResponse` closure на `HttpEntrypoint::handle/serve`, без новых DI bindings, event bus или зависимости HTTP от Session. Host/method validation выполняется до неё; next охватывает существующий pipeline и единственную подготовку ответа. При serve чистота SAPI проверяется до возврата next, затем session boundary завершает ресурс/добавляет cookie headers, выполняется финальный SAPI guard и send. Внешняя closure обязана вызвать next синхронно один раз с тем же Request, вернуть тот же готовый Response и не менять status/body. Ошибка prepare/guard проходит через finally внешней closure до safe error mapping. При отсутствии closure существующий M1 путь не меняется. Seam подтверждён spike и использован в M2 SessionModule; см. ADR 0004. Сбой фактической доставки по сети не является rollback session contract.

M2 frontend checkpoint: ADR 0004 выбирает thin Inertia v3 renderer поверх HttpFoundation, настоящий Vue client и standalone Nuxt UI. Research Tasks 1–4 закрыты. Tasks 5–8 реализуют optional ResultResolver в HTTP, один lazy native kernel.view listener по явному class-string RoutingModule; обычный Response не проходит resolver. FrontendModule зависит от routing, sealed PageRegistry/ViteConfig/ViteResolver/InertiaRenderer/PageRedirect; PageResult immutable snapshot, explicit PageProps::toArray или literal map, depth 32/nodes 10000, scalar/null/list/map, reserved errors/csrf; nested [] — list, props/errors — objects. Vite production manifest graph/realpath validation и version SHA-256 manifest bytes; explicit local dev origin, /build, version dev. Thin renderer initial HTML/JSON, GET version mismatch 409, full fallback для unsupported partial/prefetch, private no-store; named GET-only 303 redirect. SessionModule и flash/CSRF integration реализованы в Tasks 9–12. Strict M1 verify PASS, review PASS. См. [ADR 0004](docs/adr/0004-frontend-protocol.md).

Исходный HTTP transport сохраняется после host/method validation в sealed RequestTransport (локальный WeakMap, defensive Request clone, cleanup finally). HttpEntrypoint и InertiaRenderer читают один snapshot; routing/controller продолжают использовать текущий Request. Transport API не предназначен для session/controller state. GET-only version conflict и same-origin location основываются на исходном запросе. Регрессии 183 tests / 646 assertions, strict M1 verify PASS.

M2 session checkpoint: optional SessionModule depends on HTTP, explicit SessionBoundary через prepared-response seam, использует original RequestTransport; no session singleton и no automatic session startup в HTTP-only app. Native files вне public, explicit cookie config, idle timeout отдельно от cookie expiry, GC 1/100 с gc_maxlifetime=idleSeconds. CSRF Symfony manager + explicit request session storage и original X-CSRF-Token; targeted FlashErrors consume после prepare/SAPI guard. Example TaskPageRenderer явно передаёт errors/CSRF в InertiaRenderer, Frontend не импортирует Session. Native session failure до save → abort; native save не транзакционен, safe 500 без cookie, повреждённая запись при тестовом serialization failure может дать 500 при чтении, затем fresh session; isolation confirmed. PHP tasks example Composer graph 29 packages, named routes, raw Validator/DTO, scalar state. 193 tests/674 assertions, clean cached consumers and SAPI PASS; strict verify PASS (all online audits), review PASS.

Routing имеет один реестр RouteDefinition: method, path, name, handler, constraints, middleware. Регистрация производится в общей декларативной фазе до создания runtime-контейнера; handler хранится как closure или class/method metadata, но не исполняется и не разрешается при генерации. Symfony RouteCollection/matcher/generator используют этот реестр. Собственный fluent API сокращает повторения, не добавляет второго matcher. Имена маршрутов уникальны; одинаковые method/path без явной причины диагностируются. Пересечения с динамическими маршрутами допускаются с документированным порядком.

Handler: closure либо класс/метод. Constructor autowiring через выбранный DI. Аргументы handler разрешаются по фиксированным правилам: Request из контекста, параметры маршрута со строгим преобразованием, явно зарегистрированные resolvers, затем допустимые сервисы DI. На границе main request очищаем зарезервированные routing metadata до matching; аргументы берём из текущих matched _route_params, не произвольных Request attributes. Доверенный код после matching не должен подменять metadata. Конфликты имён/типов должны диагностироваться; не пытаться угадывать произвольный scalar. Route model binding отложен.

404/405/Allow, HEAD, URL encoding, именованные URL, base path, malformed/untrusted Host и overflow проверены в M0; SAPI отдельно подтвердил ключевые ответы. Полная production policy для trusted proxies/hosts остаётся открытой. Редиректы строятся через общий URL generator; пользовательский next/return URL проверяется на допустимое назначение. Не использовать непроверенный Host для абсолютных ссылок.

### 6.1. Уточнение контракта результата страницы

DX синхронизирован с рабочим кандидатом: Page::render() возвращает самостоятельный PageResult, а не подтип HttpFoundation Response. Обычные ответы используют стандартные типы HttpFoundation; смешанный сценарий объявляет Response|PageResult.

~~~php
final readonly class PageResult
{
    /** @param array<string, mixed>|object $props */
    public function __construct(
        public string $component,
        public array|object $props,
    ) {}
}
~~~

~~~php
public function index(CurrentUser $user): PageResult
{
    return Page::render(
        'Tasks/Index',
        new TaskIndexProps($this->tasks->forUser($user->id)),
    );
}
~~~

Page::render только строит PageResult, не использует глобальный Request. HTTP-интеграция Frontend регистрирует преобразователь PageResult в Response, получающий Request явно. Обычный Response проходит без конвертации. JSON endpoint возвращает JsonResponse явно. Не добавлять универсальную систему сериализации любых return values. Неизвестный результат — понятная ошибка разработчика.

Целевой handler M2 может возвращать Response|PageResult. M1 поддерживает Response и поддерживаемые подтипы; неизвестный результат → safe 500. M0 подтвердил сам механизм на тестовом PageValue: Response проходит как есть, известный value нормализуется, неизвестный результат → safe 500. Имена API и frontend adapter ещё не реализованы.

## 7. Vue, Inertia и Vite

Frontend — отдельный модуль, а не обязательный слой HTTP. Архитектурно состоит из:
- PageResult / page registry: имя Vue-страницы и контракт props.
- Серверный Inertia adapter: выбирает начальный HTML либо Inertia response, нормализует ошибки и redirects.
- Asset resolver: Vite dev entrypoints или production manifest.
- Frontend template/entrypoint: Vue + Nuxt UI + официальный Inertia client.
- Опциональный SSR renderer и dev tools.

~~~mermaid
sequenceDiagram
    participant B as Browser
    participant H as PHP HTTP
    participant P as Page handler
    participant I as Inertia adapter
    B->>H: GET /tasks
    H->>P: Resolve route and invoke
    P-->>H: PageResult
    H->>I: Request + PageResult
    I-->>B: HTML + page object + assets
    B->>H: Inertia navigation
    H->>P: Same route pipeline
    P-->>H: PageResult
    H->>I: Request + PageResult
    I-->>B: Inertia JSON response
~~~

Не дублируем PHP-маршруты в Vue Router. Клиент навигации и useForm — upstream @inertiajs/vue3; Nuxt UI использует документированный режим Inertia, совместимость которого должна быть проверена реальной сборкой. Отдельный JSON API существует, когда нужен внешнему клиенту, не для каждого page load.

Первоначальный HTML содержит только экспортируемые page props и необходимые assets. Формат начального page object и заголовки берём из зафиксированной версии Inertia 3 protocol, включая JSON script и безопасное escaping. Не внедряем данные путём конкатенации пользовательского HTML. X-Inertia, Vary, redirects, asset version mismatch и 409 control responses проверяются contract tests. Мутации не повторяются автоматически при несовпадении версии. Partial/deferred/once/merge props не объявляем поддержанными до отдельной реализации и тестов.

Этап 2 использует session-backed demo store только в example. POST сохраняет состояние до 303; следующий GET читает его из той же сессии. Validation errors сохраняются как flash/error bag, целевой GET забирает и удаляет их; ввод сохраняет upstream useForm. Back/forward может восстановить snapshot, но свежий GET не должен повторно получить очищенный bag. Session/CSRF обязательны для cookie-session даже без auth; клиент получает токен через выбранный проверенный механизм и отправляет его на каждую мутацию. Тестируем отдельные HTTP-запросы, смену/истечение сессии и изоляцию двух клиентов. На этапе 4 persistence меняется на PostgreSQL без универсального storage API. Demo остаётся локальным; production gate обязателен.

SSR: отдельный transport до JS-renderer, вход — page object и минимальные публичные данные, выход — HTML/head. Предварительный default при отказе renderer — обычный client render с диагностикой, если запрос ещё не отправлен. Таймаут и ограничение размера ответа; не передавать секреты и cookies без необходимости. Не считать SSR обязательным для первого прототипа.

Источники и оговорки по версиям — в components-research.md, разделы 8–10. Новых frontend-проб в этом документе не проводилось.

## 8. Контракты, сериализация и валидация

Отдельные контракты с одним источником истины для каждого:
- RouteDefinition → PHP URL generator + generated TS routes.
- PageDefinition → имя страницы + тип props, проверка результата контроллера.
- Exportable PHP DTO → TS interface и контролируемая сериализация.
- Wire input declaration → тип сетевого payload и mapping в validated DTO. Form state принадлежит клиенту и может отличаться от wire input; если форма и wire совпадают по типу, переиспользуем экспортируемый тип (CreateTaskWire для title). Не выводить ограничения невалидного ввода из типов уже валидированного DTO.

Предварительный baseline — явный page registry, например:
~~~php
$pages->register('Tasks/Index', TaskIndexProps::class);
~~~

Из него build tool получает типизированную карту страниц. Не сканировать произвольные вызовы Page::render на runtime. Для простых литеральных props разрешить неподключённый к генерации режим; он честно не является полностью типизированным. Позднее можно добавить статический вывод при наличии проверяемой семантики.

Генерация происходит в dev/CI, не на каждом HTTP-запросе. Spatie преобразует экспортируемые DTO, собственный код генерирует маршруты и карту страниц. Build tool загружает ту же декларативную фазу из раздела 4, что и runtime, без создания runtime-контейнера и без разрешения controllers/services. Не строим отдельную копию реестров. Проверка: генерация при недоступной БД и без production-секретов, одинаковые метаданные с runtime, детерминированный output. Если registration требует runtime I/O, это нарушение архитектуры.

Реальные page props не строятся рефлексией произвольных объектов или ORM. Начальный профиль: явно разрешённые DTO, скаляры, массивы, списки и enum. Проверяем соответствие runtime-формата generated type, nullable/optional, большие int и decimal, даты, вложенные DTO. Неподдерживаемые типы дают ошибку генерации, а не any.

ValidationModule принимает raw input, проверяет форму и правила, затем выполняет строгий mapping. Первый кандидат — Symfony Validator, без собственного языка правил до проверки DX. Ошибки представлены нейтральным набором field path + messages/code. HTTP JSON преобразует их в 422, Inertia form adapter — в protocol-compatible errors и redirect. Не смешиваем validation с authorization. Не полагаемся на client-side validation.

## 9. Дополнительные серверные возможности

| Модуль | Граница |
| --- | --- |
| Database | Конфигурация соединений, lifecycle, выбранная библиотека, миграции |
| Session | Session storage, cookie policy, lifecycle |
| Auth | Authentication и request-specific identity; не выдаёт разрешения на все ресурсы |
| Validation | Правила, mapping и структурированные ошибки |
| Console | Регистрация команд и запуск через Symfony Console |
| Queue | Отправка сериализуемых сообщений, handlers и operation scope |
| Cache / Storage | Конфигурация готовых адаптеров |

Database не является абстракцией ORM. DBAL — первый кандидат; приложение использует Connection напрямую и само определяет границы транзакций. Не создаём обязательные Model, Repository, Service или UnitOfWork фреймворка. ORM может быть отдельным дополнением.

Session/Auth: конкретная архитектура будет определена по Symfony Security/HttpFoundation probes. Безопасность не является факультативной настройкой production-форм: session fixation protection, CSRF, secure cookies, rate limiting, ownership и корректные 401/403/404. Отсутствие AuthModule допустимо для публичного сайта, но не означает автоматическое отключение защиты от CSRF там, где есть ambient credentials.

Queue/Console используют общий lifecycle. Message handler разрешается на одну операцию; payload не содержит Request, DB connection или container. Idempotency, retries, failed transport и transactional outbox требуют отдельных решений. Не обещаем доставку exactly once. Scheduler и остальные возможности подключаются по реальному сценарию, не по списку функций Laravel.

## 10. Репозиторий, зависимости и стартовые шаблоны

Предварительная схема исходников, без создания файлов на этой стадии:

~~~text
framework/
  framework-concept.md
  developer-experience.md
  components-research.md
  architecture.md
  implementation-plan.md
  src/
    Core/
    Http/
    Routing/
    Frontend/
    Validation/
    Database/
    Console/
  tests/
    Unit/
    Integration/
    Contract/
  examples/
    minimal-http/
    tasks/
  tooling/
    frontend/
    contracts/
~~~

Один репозиторий и один минимальный набор исходников для spike. Не создавать сразу пустые папки, пакеты, interfaces и отдельные релизы для ещё не существующих модулей. src показывает логические области, а не перечень файлов, которые надо создать заранее.

Прикладной проект отделён от репозитория фреймворка. Минимальный HTTP-пример содержит bootstrap, public/index.php, routes и composer.json. Frontend добавляет resources/pages, entrypoint, Vite config и package.json. Сложное приложение вправе добавлять domain modules и собственные namespaces, не меняя core API.

Принципиальное различие:
- логическая модульность: возможность не регистрировать сервисы;
- модульность установки: возможность не устанавливать пакеты, которые не нужны приложению.

Один composer.json с обязательными зависимостями всех будущих модулей не обеспечивает второй принцип. Для технической пробы допускается root manifest с тестовыми зависимостями. На этапе 1 проверены чистые Core-only и HTTP installs (5 и 21 runtime-пакетов, dev=0, root vendor отсутствует при consumer execution); в конце этапа 2 — приложение с Frontend и без него, в конце этапа 3 — production install --no-dev. Допустимы временные fixture manifests и path repositories, но проверки используют реально реализованные модули, их фактические зависимости и запуск, а не фиктивные пустые пакеты. Устранять нарушения до следующей фазы. Финальная упаковка остаётся этапом 7. Dev-tools (Spatie, PHPStan, тесты) не должны быть обязательными в production graph.

Для исходников принято имя Sloyka и MIT; namespace Sloyka и локальный split ZIP contract проверены. Публичная публикация, portable release locks и итоговая release-проверка notices остаются открытыми. Проверка лицензий зависимостей и upstream notices обязательна до распространения. Версии протокола Inertia и JS-клиента фиксируются как совместимая пара; пример приложения имеет lockfiles.

### 10.1. Прикладная архитектура M4.2

[ADR 0008](docs/adr/0008-application-architecture.md) фиксирует consumer layout: App\\ → app/, app/Http/Controllers, опциональные Middleware/Models/Services/Repositories/DTO, bootstrap/app.php, config/, routes/web.php; Vue — resources/js/Pages и resources/css, явные routes/pages.php и typed exports. Это MVC-конвенция приложения, не переписывание packages/*/src. Не создавать пустые слои, ORM или автосканирование. HTTP остаётся PHP-only, Vue preset сохраняет DB/session capabilities без обязательной БД для Welcome. Оба installer templates реализуют этот layout: HomeController и единственный root route; Vue использует InertiaRenderer напрямую, пустые explicit exports, database/migrations/.gitkeep и config/migrations.php (default metadata sloyka_migrations.versions в dedicated DB). Тестовые GeneratedPage, TypedPage и Tasks overlays находятся в tests/Fixtures/InstalledStarter, никогда не включаются в installer ZIP. Исторический examples/tasks не меняется. Strict M4.2 technical acceptance 14/14 PASS; [план и evidence](.ai-factory/plans/m4-2-application-architecture-dx.md), [handbook](docs/developer-guide.md).

Bake сохраняет legacy application(root, vue), а новый entrypoint передаёт types/migrations/generators/diagnostics явно. Console не импортируется Core. Команды сервера, typegen и migrations используют единый Process::execute (pcntl_exec). Make-генераторы пишут только в разрешённые App/Pages каталоги, не загружают bootstrap и не изменяют routes/pages/exports. Optional PHP classes остаются plain PHP. Router принимает явно указанный __invoke для invokable controller; остальные magic methods по-прежнему запрещены. Генерация требует owner-controlled tree и ext-posix; exclusive creation без overwrite, проверка имён/links/case, cleanup только owned partials. Подробнее в packages/sloyka-console/README.md.

## 11. Инструментарий и диагностика

Локальная диагностика исключений (ADR 0009): HttpModule владеет единой DiagnosticPolicy; Symfony listener и HttpEntrypoint используют snapshot исходного транспорта. Только explicit debug + CLI-server/direct CLI loopback без proxy headers; FPM и прочие SAPI остаются opaque. ErrorMapper сохраняет классификацию, HTML 500 не содержит raw messages/trace arguments/request/env/SQL, source locations только project-relative; no-store, HEAD empty, Inertia non-Inertia error. SAPI policy factory вызывается внутри output guard; до доверенной конфигурации и при ошибке рендера — neutral 500. Без логирования, без новых зависимостей. Bake --debug только для новых starters, Vue включает debug лишь в PHP child.


Единая CLI-точка входа опциональна для Core. На этапе 1 диагностика доступна через тестируемый API; на этапе 3 php bin/types-generate вызывает сервис генерации без Console; на этапе 6 Symfony Console регистрирует routes:list, modules:list и types:generate через существующие сервисы, без второй реализации. Позже dev/build/test при доказанной пользе. Не создавать второй package manager или собственный process supervisor.

Диагностика должна объяснять:
- какой модуль зарегистрировал сервис, откуда взялась зависимость и почему отсутствует конфигурация;
- какой handler сопоставлен маршруту, какой порядок middleware;
- какой PHP-контракт соответствует странице и почему TS-тип не может быть сгенерирован;
- какие возможности и версии протоколов реально поддерживает приложение.

Фреймворк не создаёт logger, LogModule, автоматическое логирование запросов/исключений или LOG_LEVEL. Диагностика — типизированные исключения, явные результаты и read-only инспекция реестров; тесты и CLI-команды могут выводить собственный результат и exit code. Dev-mode раскрывает безопасные детали локально; production возвращает нейтральные ошибки без stack trace и секретов. Приложение или окружение самостоятельно решают, как наблюдать ошибки и вести логи. Не заменять встроенный logger самописной системой событий исключительно для логирования.

## 12. Тестовые границы и условия допуска

| Граница | Обязательная проверка |
| --- | --- |
| Core | Дубли модулей, missing dependency, cycle, порядок, ошибки binding |
| HTTP | 404/405/Allow, strict args, middleware order, exception mapping |
| Lifecycle | Два запроса разных пользователей, exception cleanup, отсутствие stale state |
| Routing | Единый registry, именованные URL, encoding, параметры, приоритеты |
| Inertia | HTML/JSON, Vary, redirects, asset mismatch, XSS-safe props, navigation |
| Contracts | Deterministic output, TS typecheck, фактическое соответствие JSON |
| Forms | Ошибки полей, redirect, повторный submit, CSRF при session auth |
| Data | PostgreSQL types, transaction/rollback, ownership, ошибки драйвера |
| Distribution | Core/HTTP install (этап 1), frontend on/off (этап 2), production --no-dev (этап 3); повтор на этапе 7 |

Unit-тесты для своих pure-компонентов, integration — на реальных библиотеках, contract — на границах протоколов, browser — на одном полноценном Vue-сценарии. Тестовый клиент не обходит middleware по умолчанию. Не подменять доказательства совместимости моками всех сторонних API.

Перед публичным deployment обязательны security gate, документация поддерживаемых возможностей, тесты эксплуатации и стратегия обновлений. Локальный spike не является production-ready.

## 13. Архитектурные развилки: критерии решения

| Развилка | Рабочая гипотеза | Когда изменить |
| --- | --- | --- |
| HTTP dispatcher | Symfony HttpKernel (ADR 0002) | Только при evidence блокера или чрезмерной интеграционной стоимости |
| DI | PHP-DI (ADR 0001) | Если поздняя диагностика/registration glue перевесят DX-выгоду |
| Module API | Явный register, зависимости, freeze | Если достаточно обычных definitions без дополнительного реестра, упростить |
| Page response | PageResult + нормализатор | Если стандартный Response даёт столь же чистый DX без скрытого контекста |
| Frontend | Inertia 3 server adapter | Если корректная реализация протокола неприемлема по стоимости или не закрывает сценарий |
| Types | Явный реестр + Spatie | Если фактическая сериализация или генерация плохо контролируется, сузить контракт |
| DB | DBAL опционально | Если PDO достаточно, не подключать DBAL; ORM по задаче |
| Runtime | Обычный PHP SAPI | Long-running после lifecycle tests, не из желания оптимизировать заранее |

Решение считается принятым после короткой технической пробы, зафиксированного результата и сравнения с альтернативой. ADR нужны только для значимых необратимых решений; не создавать отдельный ADR для каждого имени метода.

## 14. Контрольная точка перед implementation-plan.md

Следующий документ должен разделить работу на ограниченные проверяемые этапы:
1. Изолированные пробы DI и HTTP lifecycle на одинаковых сценариях.
2. Минимальное ядро и тестируемая композиция HTTP-приложения.
3. Inertia 3 + Vue/Nuxt UI/Vite: полный цикл страницы и формы.
4. Generated route/props contract, тест соответствия runtime.
5. Небольшое приложение с БД и объективное сравнение DX.
6. Только после подтверждения — расширения, packaging и эксплуатационная готовность.

Первый milestone — не полноценная замена Laravel, а доказательство ценности архитектуры на сквозном сценарии. Если тесты покажут, что новый слой усложняет работу по сравнению с Laravel + Inertia, остановиться или сузить проект — нормальное инженерное решение.

M0 содержит только изолированные Composer fixtures; после его gate по отдельному M1-плану созданы реальные Composer packages и root dev harness. JS-проект создан в examples/tasks в M2. Не выдаём эскизы прикладного API за реализацию.

Flash delivery additionally snapshots nonempty response content and compares it after prepare, preventing consumption when middleware mutates the same Response in place. Tasks consumer Validator constraint ^8.2, unchanged locked packages. Full strict verification PASS including all four online security audits. Review PASS.

M2: standalone Vue/Nuxt UI/Inertia example, no duplicate routing, optional Session. Отдельные consumers Core/HTTP/Frontend-only/Tasks (5/21/22/29 runtime packages). Проверка полного M2: python3 tooling/verify-m2.py; API и ограничения в [docs/m2-runtime.md](docs/m2-runtime.md). M3: Tasks 1–4 закрыты (00b97b9); Tasks 5–8 закрыты (e2c34ad); Tasks 9–12 закрыты (50255ca); Tasks 13–16 реализованы; M3 закрыт 30.11.2026, финальный strict verify PASS: python3 -B tooling/verify-m3.py. API: [docs/m3-types.md](docs/m3-types.md); production deployment не заявлен.

M4 (Tasks 5–12): опциональный packages/sloyka-database с Core, PHP-DI, DBAL и ext-pdo_pgsql, explicit ConnectionLifecycle. Tasks runtime использует native Connection, общий lazy registry, app-specific range middleware и shared DB; Session только CSRF/flash, одна scope tasks.mutations. Doctrine Migrations и Types generator только dev/CLI, config/database.php — runtime PHP factory без credentials. См. [ADR 0006](docs/adr/0006-database.md) и [DatabaseModule](docs/m4-database.md). Исторический M3 проверяется на неизменяемом Git archive, текущий graph фиксируется отдельно.

M4 (Tasks 13–16): research-only standalone Laravel + Inertia и Nuxt/Nitro controls в research/controls, не framework packages. Общий Profile A harness с native protocol adapters, independently frozen A1/A2 sources/locks, isolated PostgreSQL migrations/identity, schema semantics/fixture digest, 18 mandatory HTTP/browser/negative scenarios per variant. Same Nuxt UI; native tooling retained. Temporary Nuxt transitive security overrides and timing limitations documented in research/profile-a/controls-a1-a2.md. Current framework A2 and historical M3 unchanged; final M4 orchestration in Task19.

M4 (Tasks 17–20): A3 required priority + migration/backfill/rollback, A4 route rename, A5 controlled connection failure/recovery воспроизводятся только в disposable copies. Основной пример сохраняет frozen A2. Frozen stage manifests сравниваются с реальными source changes; strict gate проверяет результаты диагностики и сценарии по стадиям. Нативные средства Laravel/Nuxt остаются самостоятельными; дополнительный glue для HTTP 404 у Nuxt учтён. Итоговый [Profile A evaluation](research/evaluation.md) не экстраполируется на auth/ownership/SSR/queue и не означает automatic go. Полный gate: `python3 -B tooling/verify-m4.py`.

M4 technical acceptance 30.11.2026: 20/20, два независимых полных strict M4 exit 0, frozen source/lock/manifest digest unchanged. [Evidence](.ai-factory/plans/m4-postgresql-dx.md). M4 закрыт; Milestone A: NARROW (историческое решение 30.11.2026). 01.12.2026 автор одобрил дальнейшее развитие; см. implementation-plan.md.

### Namespace 0.2

Публичные PHP API: Sloyka\\Core, Sloyka\\Http, Sloyka\\Routing, Sloyka\\Frontend, Sloyka\\Session, Sloyka\\Database, Sloyka\\Types, Sloyka\\Console и Sloyka\\Installer. Bake — CLI, App\\ — прикладной namespace. Для 0.2 нет runtime-алиасов Framework\\; Composer identities едины для dev harness и split distribution: pepperfm/sloyka-*. Исторический examples/tasks и research неизменны; актуальный consumer examples/tasks-current и отдельная проекция M4 graphs проверяют новые версии без изменения upstream зависимостей.

## Текущие границы развития (01.12.2026)

Core сохраняет независимость от всех расширений. Auth опирается на HTTP/session и явный identity/authorization contract; прикладное хранение identity не навязывает ORM. Console работает без HTTP; Events, Queue, Cache, Storage, Scheduler и Mail не должны требовать Vue или HTTP без конкретной интеграции. Queue и scheduler могут пользоваться Console для запуска, но доменные обработчики не зависят от CLI. SSR и WebSocket — отдельные опциональные интеграции, не замена PHP lifecycle; доступ к private channels проверяется сервером. Не обещать поддержку long-running HTTP вслед за worker. Точные Composer edges выбираются по проверенным сценариям без циклов; новые модули не расширяют минимальный HTTP graph. DBAL/SQL — единственный встроенный подход к persistence, без ORM. Сторонние API доступны напрямую; не создавать универсальные adapters заранее.
