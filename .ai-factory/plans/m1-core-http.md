# План реализации: M1 — Core и минимальное HTTP-приложение

Branch: master
Created: 2026-11-28

## Original Request

давай план

## Settings

- Testing: yes
- PHP style: один пробел до и после `.`; PHP-CS-Fixer dev-only, правила `.ai-factory/rules/base.md`.
- Logging: none (для всех задач)
- Docs: yes
- Mode: full
- Git: master, без создания ветки, remote и push. Review/fix/commit после каждого checkpoint только по согласованию.
- M0 завершён (9a637ca, strict verify PASS). Использовать явно @.ai-factory/plans/m1-core-http.md; старый план сохранён.

## Roadmap Linkage

Milestone: "M1 — Core и минимальное HTTP-приложение."
Rationale: превращаем результаты M0 в работающий прикладной API и доказываем независимую установку Core.

## Research Context

Source: `components-research.md` (Active Summary, Updated: 2026-11-28, SHA256: cba36a765730a2030aa3d571add1f73c3ae3c226bfccfb281367bcf77af3e5ab)

Goal: проверить PHP-first композицию на минимальных воспроизводимых DI/HTTP сценариях и выбрать одну реализацию каждого механизма.

Constraints:
- PHP 8.5 — кандидат baseline; прямые Symfony-компоненты 7.4 LTS — исходная конфигурация. Зафиксировать реальные версии, platform requirements и lockfiles проб.
- HttpFoundation + Symfony Routing; сравнить thin dispatcher с HttpKernel, PHP-DI с Symfony DI. Illuminate Container — дополнительный контроль только при обоснованной необходимости.
- Предыдущие Composer dry-run подтверждают разрешение зависимостей без laravel/framework, но не поведение библиотек.
- Core не импортирует HTTP, конфигурация и декларации отделены от runtime, scope не предполагается нативным; не строить собственный контейнер, matcher или универсальные adapters.
- Без встроенного логирования: не добавлять logger, Monolog, LogModule, LOG_LEVEL или автоматические runtime logs. Транзитивные PSR-интерфейсы допустимы; исключения, результаты, тестовый/CLI output и evidence сохраняются.
- Не реализовывать production Core, Vue, БД, auth, SSR, очередь и long-running runtime в M0. Не менять глобальное окружение и чужие проекты.

Open questions: выбрать DI, HTTP lifecycle и PHP baseline по эквивалентным runtime-пробам; оценить объём собственного кода, прозрачность, lifecycle и стоимость сопровождения. Сравнить с тонкой Symfony-интеграцией, если собственная композиция не даёт пользы.

## Актуальные решения M1

Предыдущий snapshot относится к завершённому M0, не требует повторного выбора компонентов. Для M1 действуют ADR 0001–0003 и research/spikes.md: PHP ^8.5, platform.php 8.5.0, испытан 8.5.13; PHP-DI, Symfony HttpFoundation/Routing/HttpKernel; latest compatible stable (проверенные 7.1.1/8.2.0). Не возвращаться к сравнению DI/HTTP без блокера. M0 fixtures независимы от production runtime.

Один репозиторий; реальные packages/core, packages/http, packages/routing, собственные manifests/PSR-4, root composer.json только dev harness с path repositories. Внутренние имена pepperfm/framework-core, pepperfm/framework-http, pepperfm/framework-routing; namespaces Framework\Core, Framework\Http, Framework\Routing. Имена временные, не решение о публичном бренде/лицензии. Для path repos задать одинаковые временные стабильные версии (0.1.0, options.versions), относительные пути и воспроизводимый reference. Composer repositories не транзитивны: каждый consumer объявляет все требуемые path repos. Без dev aliases/remote. Core → PHP-DI; Http → Core + HttpFoundation/HttpKernel; Routing → Http + Symfony Routing. Не создавать пустые пакеты будущих модулей.

DX: Application::configure(projectPath)->with(new HttpModule(), new RoutingModule(routes: ...))->build(); Application::get(HttpEntrypoint::class) на composition boundary. В public/index.php единая HTTP-точка входа владеет созданием Request, вызовом переданного bootstrap, разрешением entrypoint и отправкой Response: целевой API HttpEntrypoint::serve(callable bootstrap). Не выносить require/get за exception boundary. routes.php возвращает closure(Router): void; get/post, name, where, middleware. Declaration snapshot единственный для build/metadata; owner/override, freeze собственных деклараций, не внутренних кешей DI. Нативные definitions, без универсального DSL. Fresh graph на SAPI-запрос, не worker scope. Request явно; cleanup владельцами ресурсов в finally.

Настоящий around middleware обязателен: global охватывает matching, route — controller construction/resolution/handler; short circuit и Response post-processing. В исходниках Symfony 8.2 ControllerEvent следует после getController(), поэтому listener не гарантирует short circuit до DI construction. Сразу в Tasks 5–8 предусмотреть один seam: global pipeline → Symfony UrlMatcher → route pipeline → один HttpKernel без повторного RouterListener. Kernel сохраняет native invocation/arguments/events. Task 9 добавляет middleware вокруг этого seam. Уточнить ADR 0002 по evidence; при блокере остановиться, не ослаблять contract.

Не входит: Vue/Inertia, DB, auth/session, queue, SSR, Console, TypeScript generator, production deployment. Только native Response/JsonResponse/RedirectResponse, неизвестный результат → safe 500. No logging; stdout тестов допустим.

## Commit Plan

- Tasks 1–4: feat: introduce declarative application core
- Tasks 5–8: feat: add modular HTTP routing and handler resolution
- Tasks 9–12: feat: complete HTTP middleware and minimal application
- Tasks 13–16: test: verify modular installs and HTTP contracts

После каждого checkpoint остановиться для review/fix и согласованного коммита. M1 закрыть после strict verify; M2 отдельно.

## Tasks

### Фаза 1 — Core и декларации

- [x] Task 1: Подготовить Core package и dev harness.
  - Files: packages/core/composer.json, composer.json, composer.lock, phpunit.xml, phpstan.neon, .php-cs-fixer.dist.php, .gitignore при необходимости.
  - Проверить PHP/Composer и latest compatible stable; PSR-4, root path repo, PHPUnit/PHPStan dev-only; initial validate/update/install/strict validate/platform/audit. Root не runtime package: require-dev/path repos. Проверить latest compatible stable friendsofphp/php-cs-fixer, dev-only; один форматтер, PSR12 + явный concat_space spacing one, declare_strict_types и short arrays. Не переносить risky/migration rules. Finder: собственные packages/tests/examples, исключить vendor/cache/research/spikes. Composer style:check (dry-run/diff) и style:fix. Проверить форматирование на временной строке `$a.$b` → `$a . $b`; чистый пример проходит check. Не менять глобальную среду и M0 lockfiles.
  - Logging: none.
  - Приёмка: реальные lock/graph и runner, PHPStan level 8; Core без HTTP зависимостей, style gate и formatter только dev. Пустой suite не доказательство готовности.

- [x] Task 2: Реализовать явный Module и композицию. (depends on 1)
  - Files: packages/core/src/{Module,ApplicationBuilder,ModuleRegistry}.php, tests/Unit/Core/.
  - Module id/dependencies/register, проверка пустого/дублирующего id, missing dependencies, cycle/self-cycle. Детерминированный topological order: среди доступных (все dependencies уже обработаны) модулей брать первый по исходной позиции. Проверять повторную/self dependency и тип/пустоту id до register. Ошибки до register; никакого discovery/auto-install/boot hooks.
  - Logging: none.
  - Приёмка: diamond, order, missing/cycle/duplicate tests, диагностические id/цепочки, отсутствие register при ошибке; один вызов на декларативную сборку.

- [x] Task 3: Registration, provenance и freeze. (depends on 2)
  - Files: packages/core/src/Registration.php, Declarations.php, tests/Unit/Core/.
  - Native PHP-DI definitions, owner каждого id, запрет silent overwrite; явный override с ожидаемым owner, неверный/отсутствующий owner → ошибка; target уже зарегистрирован, зависимость от owner либо явный user override после модулей. Scoped Registration writer закрывается после register. Typed config как definition, без env loader. Минимальный generic metadata slot для модулей, Core не знает RouteDefinition. После freeze собственные declarations неизменяемы, не обещать deep freeze mutable helpers. Не возвращать raw definition values/containers наружу; helpers передаются во владение builder, не мутируются после register; проверить retained writer и immutable metadata. Диагностика только ids/owner, без definition values/секретов. Не строить контейнер и не выполнять factories при declare.
  - Logging: none.
  - Приёмка: duplicate/override/freeze/provenance/secret-free inspection и negative tests на premature service construction.

- [x] Task 4: ApplicationBuilder/Application и PHP-DI. (depends on 3)
  - Files: packages/core/src/{Application,ApplicationBuilder,Declarations}.php, tests/Integration/Core/.
  - configure(path), with(Module...), build(), get(entrypoint), отдельная декларативная фаза: declare() возвращает snapshot, build() использует его без повторной регистрации. Builder freeze запрещает with/register после declare; для отдельной операции новый builder/graph. Тест declare→inspect→build и отказ поздней регистрации. Нативный ContainerBuilder, alias/factory/autowire, ошибки missing/ambiguous dependency. Не создавать все сервисы ради validation. Не отдавать mutable container бизнес-коду, get только на composition boundary.
  - Logging: none.
  - Приёмка: Core-only entrypoint без HTTP bootstrap, metadata без DI construction, два независимых graph, lazy/shared within graph, override/freeze, безопасные ошибки. PHPUnit/PHPStan зелёные.

### Evidence checkpoint 1 (Tasks 1–4, 2026-11-29)

- Реальный Core: `packages/core`, PHP-DI native definitions; root dev harness, относительный path repo, версия 0.1.0, reference=config. PHP 8.5.13 CLI macOS, Composer 2.11.1, platform.php 8.5.0 (не отдельный runtime test).
- Lock: PHP-DI 7.1.1, PHPUnit 13.4.8, PHPStan 2.3.7, PHP-CS-Fixer 3.95.32; последние совместимые стабильные версии разрешены Composer. Runtime graph Core по lock: framework-core, php-di/php-di, php-di/invoker, psr/container, laravel/serializable-closure (транзитивно); нет Symfony/HTTP/dev tools. Независимый clean install consumer остаётся Task 13.
- `composer update --no-interaction --prefer-dist`, `composer install --no-interaction`, `composer validate --strict` для root и Core manifest, `composer check-platform-reqs`, `composer audit`: exit 0. Audit: no security vulnerability advisories. Composer сообщает непроверяемую дату публикации локального path package; это не ошибка установки. В manifests временно license=proprietary для текущего непубличного репозитория и strict validate, не решение о будущей публичной лицензии.
- `composer test`: 20 tests / 60 assertions, exit 0. `composer analyse`: level 8, no errors, exit 0. `composer style:check`: 0/10 files to fix, exit 0. `php -l` собственных файлов и конфига: exit 0. Временная проба: formatter исправляет `$a.$b` → `$a . $b`, следующий dry-run exit 0; временный файл удалён.
- Порядок модулей стабилен, граф валидируется до register; один snapshot, повторный build одного builder возвращает тот же Application; отдельный builder создаёт независимый graph. Явный override модуля требует непосредственной зависимости от текущего owner, user override выполняется после модулей. Metadata slot принимает только scalar/null/arrays, копирует вложенные массивы, предназначен для безопасных явно объявленных данных; не извлекает значения DI. Definitions не экспортируются в snapshot. Retained writer закрыт; native helpers и прикладные объекты не deep-frozen. Никакого встроенного логирования.
- Состояние: implementation checkpoint готов к отдельному review/fix; коммит не создан. Tasks 5–8 не начаты.

### Review/fix checkpoint 1 (2026-11-29)

- Review выявил silent override четырёх служебных PHP-DI bindings и потерю предыдущей definition для `DI\decorate()`. Регрессионный фильтр `composer test -- --filter 'testForbiddenBindingIds|testNativeDecorationKeepsPriorDefinitionSources'`: до исправления exit 2 (5 failures, 1 error); после exit 0 (6 tests, 11 assertions).
- Definitions передаются в нативный ContainerBuilder отдельным источником на модуль и на каждый user override, в исходном порядке. Сохраняются `DI\decorate()` и `DI\add()`, контроль owner не меняется. Служебные id DI\Container, Psr\Container\ContainerInterface, DI\FactoryInterface, Invoker\InvokerInterface и wildcard id запрещены в декларациях M1. Нативный доступ PHP-DI не отключён; runtime mutation и передача mutable container бизнес-коду не поддерживаются.
- Дополнительное покрытие: forbidden user overrides, late override, duplicate metadata, закрытие retained writer после исключения. Полный `composer test`: 35 tests / 89 assertions, exit 0; `composer analyse`: level 8, exit 0; `composer style:check`: exit 0. Logging: none.
- Оба блокера исправлены. Повторный review PASS; checkpoint закоммичен: ded4d33 feat: introduce declarative application core.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2 — HTTP и единая маршрутизация

- [x] Task 5: Http package и SAPI entrypoint. (depends on 4)
  - Files: packages/http/composer.json, packages/http/src/{HttpModule,HttpEntrypoint}.php, tests/Integration/Http/, root manifest/lock.
  - Native HttpKernelInterface/Request/Response, HttpModule depends on Core, kernel binding предоставляется явно. handle(Request): Response; единая SAPI точка входа serve(callable bootstrap) после Composer autoload создаёт Request, вызывает bootstrap, разрешает entrypoint; safe boundary охватывает bootstrap/get/handle/prepare до единственного send. Fallback учитывает ошибку до создания Request. Не импортировать Routing. Missing binding → developer error; проверить отсутствие output до send. Explicit allowed hosts, malformed/untrusted Host → 400, forwarded headers по умолчанию не доверять; без reverse proxy в M1. Не streaming.
  - Logging: none.
  - Приёмка: native types, safe bootstrap failure без stack trace/секретов; Core-only graph не меняется.

- [x] Task 6: RoutingModule и Router/RouteDefinition. (depends on 4, 5)
  - Files: packages/routing/composer.json, packages/routing/src/{RoutingModule,Router,RouteDefinition,RouteRegistry}.php, tests/Unit/Routing/, root manifest/lock.
  - Routing depends on Http, routes.php возвращает closure(Router): void, get/post/name/where/middleware; closure или class/method metadata. Frozen registry, fluent builder не меняет готовый snapshot. Validate name/method/path/placeholders/constraints, duplicate name и exact method/path, явная политика GET/HEAD conflict: HEAD fallback к GET, explicit HEAD либо отвергать, либо обеспечить проверенный приоритет; dynamic overlap declaration order. Имя обязательное уникальное для M1, class/method metadata проверять без autoload controller, existence/callability на runtime. Проверить retained fluent handle и frozen snapshot. Без discovery/model binding/groups пока нет сценария.
  - Logging: none.
  - Приёмка: invalid declaration/missing file/invalid return, conflicts, deterministic order; metadata без DI/handler construction.

- [x] Task 7: Symfony matcher и named URL generation. (depends on 6)
  - Files: packages/routing/src/RouteCollectionFactory.php и matching/URL integration, tests/Integration/Routing/.
  - Native RouteCollection из единого frozen registry, UrlMatcher/UrlGenerator, RequestContext per request. Один match до route pipeline; передать native controller metadata kernel, не подключать RouterListener повторно. Граница до kernel маппит 404/405/Allow от matcher. Clear reserved metadata before matching; matched parameters не arbitrary attributes/query; прочие attributes сохраняются. Резервированные _controller/_route/_route_params/служебные defaults не могут быть пользовательскими placeholders. Matched route snapshot вне произвольных attributes там, где это нужно для resolution; если route middleware меняет reserved metadata, восстановить trusted snapshot перед kernel или отклонить как config error, тест. Named URL/encoding/base path/Host, не доверять непроверенному Host для absolute URLs. No double matching.
  - Logging: none.
  - Приёмка: 404/405/Allow/HEAD/constraint, static/dynamic, encoding, base path, Host и spoofed metadata; реальный Symfony matcher, тот же registry для генерации и диагностики.

- [x] Task 8: Native HttpKernel, controller и argument resolver. (depends on 5, 7)
  - Files: packages/routing/src/{HttpKernelFactory,ControllerResolver,ArgumentValueResolver}.php, tests/Integration/Routing/, tests/Contract/Http/.
  - Один HttpKernel (handleAllThrowables: true), native ControllerResolver с DI, ArgumentResolver/ValueResolver. Controller-not-found после successful match — developer error 500, не route miss. Прямые composer deps для всех импортируемых upstream namespaces (EventDispatcher, PSR interfaces и т.д.), не полагаться на транзитивную доступность. Request → matched route parameter → explicit resolver → допустимый DI service; explicit resolvers с фиксированным порядком и диагностикой ambiguity. Strict string/int (invalid/overflow 400, constraint miss 404), missing config/arg/application TypeError → 500. Остальные типы/default/variadic либо явно поддержать с тестом, либо отклонить. Response без конвертации, unknown result → 500.
  - Logging: none.
  - Приёмка: closure/class method с constructor DI, Request и typed arg; error/resolver priority/attribute regression tests на production API, не spike fixture. Middleware ещё не считать готовым.

### Evidence checkpoint 2 (Tasks 5–8, 2026-11-29)

- Добавлены реальные packages/http и packages/routing, локальные path repositories 0.1.0, прямые зависимости на используемые upstream компоненты. PHP 8.5.13, PHP-DI 7.1.1, Symfony HttpFoundation/HttpKernel/Routing/EventDispatcher 8.2.0. Первый online composer update завершился сетевым timeout; cache-only update/install успешно, затем повторный online composer update --no-interaction --prefer-dist exit 0, lock без изменений; composer audit --locked exit 0 (no advisories). Предупреждение о дате публикации path packages не блокирует install. Существующие версии не изменились; platform checks и strict validate для всех 4 manifests exit 0.
- Lock graph: Core 5 packages включая сам Core (без HTTP/Symfony/dev tools), Http 19 включая сам Http (без Routing), Routing 21 включая сам Routing; физические clean consumer installs остаются Task 13.
- HttpEntrypoint::serve(callable bootstrap): Request::createFromGlobals, bootstrap/get/handle/prepare до единственного send; неожиданный output до send отклоняется. Native Request/Response/HttpKernelInterface, локальные default allowed hosts (localhost/127.0.0.1/[::1]), явный production allowlist; отсутствующий, повторный, некорректный и неизвестный Host отклоняются. Trusted proxies не поддерживаются; deferred responses отклоняются.
- RoutingModule читает routes.php один раз в declaration; Router get/post, обязательные имена с начальной буквой, placeholders целыми сегментами и с начальной буквой, GET включает HEAD fallback (нет explicit HEAD API), unique name/method+path; динамические пересечения по порядку декларации. Closure или class/method metadata без autoload при declaration; frozen RouteRegistry, закрытый Router/RouteBuilder, ограничения native compile/PCRE; metadata не содержит callable object.
- Один Symfony UrlMatcher до одного native HttpKernel, без RouterListener. RouteCollectionFactory читает тот же registry для matcher и named URL; RequestContext per request; абсолютные URLs требуют явно переданного request и validated Host, относительный path доступен без request. Spoofed reserved attributes очищаются, параметры текущего match в отдельном WeakMap<Request,...>, очистка в finally. Route middleware хранится в декларации, но до Task 9 маршрут с middleware fail closed (500), не исполняет handler. Around pipeline и полный lifecycle пока не заявлены.
- Native ControllerResolver/ArgumentResolver/ValueResolver; constructor DI, native handler invocation; проверка существования/public method на runtime. Request → matched parameter → explicit resolvers (ambiguity rejected) → DI service → default. Route params string/int (canonical decimal, overflow/invalid 400). Explicit/default scalar string/int/bool/float/array и class/interface, проверка типов без coercion, nullable default; unsupported variadic/union/intersection/mixed, Request subclasses и container handler injection отклоняются. Matched route miss 404/405/Allow (HEAD при GET); application/config/type/missing controller/method/argument/unsupported result → safe 500. No logging.
- PHPUnit 95 tests / 198 assertions exit 0, PHPStan level 8 exit 0, style:check 0/30 files exit 0. Contract cases находятся в tests/Integration/Http/ и tests/Integration/Routing/; отдельный tests/Contract/Http/ пока не создавался, чтобы не дублировать тесты. Unit Router tests и fixtures. Временная loopback PHP cli-server SAPI проба (8 запросов) PASS: GET/HEAD 200, 404, DELETE 405 Allow GET/HEAD, untrusted Host 400, GET/HEAD bootstrap failure 500, лишний output handler 500; без утечки body/details, временные файлы и процесс удалены. Эта проба не заменяет clean install/SAPI verification Task 13.
- Checkpoint готов к review/fix/commit. Tasks 9–16 не начаты.

### Review/fix checkpoint 2 (2026-11-29)

- Review воспроизвёл три блокера: SAPI пропускал данные при ob_flush и отправлял преждевременно установленные header/cookie; native generator принимал lowercase для case-sensitive constraint и выдавал URL, который matcher отклонял; override RouteRegistry разводил declaration metadata и runtime.
- Regression-first: фильтр testNamedUrlCannotViolate|testRouteRegistryCannot|testModuleCannotReplace|testServeDoesNotLeak до исправления exit 1 (4 failures), после exit 0 (4 tests / 6 assertions). SAPI header/cookie исходно воспроизведены отдельной loopback пробой.
- SAPI: защитный output handler подавляет flushed chunks, фиксирует неожиданный вывод, проверяет direct header/status mutation и очищает pending headers на failure. Response отправляется единожды без flush чужих buffers; safe HEAD fallback. Прямые send/header/flush, снятие защитного буфера, non-removable buffers и уже отправленные заголовки не входят в контракт: произвольный доверенный PHP не sandbox, уже отправленные данные отозвать нельзя.
- Named URL: native generator + проверка результирующего path через native UrlMatcher только для выбранного маршрута, в его method context; учитываются base path/query/absolute URL. Case-sensitive constraints совпадают с matcher. Динамические пересечения по declaration order остаются намеренно разрешены, генерация не гарантирует выбор имени при пересечении разных маршрутов.
- Registration::define(..., overridable: false) для структурных definitions; RouteRegistry защищён от module/user override, обычные DI overrides сохраняются. Core не знает Routing. Runtime mutation native container по-прежнему вне контракта.
- Постоянный SAPI regression suite на loopback PHP cli-server: 9 запросов (bootstrap/handler failure, прямые headers/cookies/flush/status даже без исключения, обычный Response с native header/cookie, HEAD failure), процесс закрывается в finally. Все проверки прошли: composer test 101 tests / 249 assertions, analyse level 8, style:check 0/32, git diff --check; exit 0. Logging: none.
- Некритичные: HostPolicy condition отформатировано; повторную сборку коллекций не оптимизируем без измерений. Политика X-HTTP-METHOD-OVERRIDE и unified error mapping остаются Task 10. Повторный review PASS; checkpoint закоммичен: c0650a1 feat: add modular HTTP routing and handler resolution.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3 — Middleware, ошибки и минимальное приложение

- [x] Task 9: Реальный around middleware. (depends on 8)
  - Files: packages/http/src/{Middleware,MiddlewarePipeline}.php, packages/routing/src/ HTTP integration, tests/Contract/Http/MiddlewareTest.php, ADR 0002 при изменении решения.
  - Сначала регрессионный контракт: global before matching, route before controller construction/argument resolution/handler; short circuit не создаёт controller; next возвращает Response, middleware может изменить headers/body, вложенный порядок и reverse unwind, finally cleanup. Один вызов next в поддерживаемом контракте: второй или deferred invocation явно отклонять; передача того же Request, replacement явно отклонять. Negative tests. Не доверять произвольным route attributes.
  - Использовать seam Task 7/8: global pipeline → Symfony matcher → route pipeline → один HttpKernel без RouterListener. Global middleware разрешаются последовательно; route middleware только после match; short circuit не создаёт downstream middleware. Explicit class/callable registration, порядок; RequestStack активен внутри kernel, global/route получают Request явно. Kernel владеет controller/argument invocation и events. Изменение относительно M0 обосновать в ADR и согласовать; не строить второй dispatcher или nested kernel. При невозможности обязательного поведения — блокер, не ослаблять contract.
  - Logging: none.
  - Приёмка: настоящий Response post-processing, short circuit до construction/resolve, ordering, cleanup; реальные negative controls, не только markers.

- [x] Task 10: Exception boundary, Response preparation и изоляция. (depends on 9)
  - Files: packages/http/src/ error handling/entrypoint, packages/routing/src/ integration, tests/Contract/Http/{ErrorsTest,LifecycleTest}.php.
  - Input error 400, matcher miss 404/405+Allow, application/config/type error 500 без raw message/trace. Единый error mapper: 404/405 от native matcher → Response внутри global pipeline; kernel errors → safe response внутри route pipeline; thrown middleware/cleanup/bootstrap ошибки unwind и map на outer boundary. Не доверять произвольным headers/status из исключения. Middleware post-processing только при полученном Response, finally всегда. Проверить post-processing exception; не поддерживать StreamedResponse/BinaryFileResponse и deferred callbacks; отклонить до send; проверить ошибки до/в matching, route/handler/result/cleanup. HEAD включая errors/short circuit: Response::prepare до send, пустое тело.
  - Fresh Application graph на SAPI request; A/B/failure/C с constructor-captured identity в одном test process, удерживать ссылки на предыдущие graph/ресурсы и проверять distinct instances, observable cleanup после success/failure; никаких worker scope claims. Не строить универсальный resource engine, ресурс закрывает владелец.
  - Logging: none.
  - Приёмка: error responses/headers, safe bootstrap failure, неизвестный результат 500, отсутствие request leak и реальное освобождение ресурса; один отправляемый Response.

- [x] Task 11: Read-only диагностика modules/bindings/routes. (depends on 4, 6, 9)
  - Files: packages/core/src/ inspection API, packages/routing/src/ registry inspection API, tests/Contract/Metadata/.
  - Ordered module ids/deps, binding id/owner/override source без values, route name/methods/path/constraints/parameters/handler identifier/middleware order. Closure metadata не сериализует closure/captured values. Без get/DI resolution, второго registry, CLI или TS generator.
  - Logging: none.
  - Приёмка: одинаковый deterministic snapshot до runtime и после build, без загрузки controllers/runtime container/production env; без DB, без раскрытия секретов.

- [x] Task 12: Реальное example minimal-http и README. (depends on 10, 11)
  - Files: examples/minimal-http/{composer.json,composer.lock,bootstrap.php,routes.php,public/index.php,README.md}, минимальный controller/middleware, tests/Integration/Example/.
  - Приложение использует production packages через локальные path repositories, не root dev autoload/spikes. GET /health → JsonResponse; GET /hello/{name} → class/method с constructor DI, named URL generation, один прикладной middleware меняет Response header. Bootstrap configure/with/build, HttpEntrypoint::serve(callable bootstrap) как в Task 5; test-only failing bootstrap, ровно один send. Сохранить минимальный прикладной DX и обновить эскиз в Task 16. README install/start, allowed hosts, public dir, SAPI limits. Без env loader, JS, DB.
  - Logging: none.
  - Приёмка: реальный локальный запуск, два named routes, encoded name, middleware header, 404/405/HEAD/safe 500. Example не импортирует internal fixture types; server cleanup.

### Evidence checkpoint 3 (Tasks 9–12, 2026-11-29)

- Regression-first: testGlobalMiddlewareSurroundsMatchingAndResponse до реализации exit 2 (unknown named parameter middleware), после реализации PASS. Один MiddlewarePipeline в HTTP package для global/route; class implements Middleware либо Closure(Request, Closure): Response. Lazy DI resolution, next one-shot: original Request only, второй/deferred/replacement вызов отклоняется LogicException; после вызова/возврата next освобождает ссылки на continuation/request. Closure list передаётся PHP-DI как value, чтобы не выполнять middleware как DI factories при построении entrypoint. Global list проверяется на декларативной фазе.
- Native matcher выполняется внутри global pipeline; route pipeline только после match, до native controller construction/argument resolution. Short circuit не создаёт downstream middleware/controller. Route metadata восстанавливается из trusted match перед kernel; параметры в отдельном WeakMap и cleanup в finally. RequestStack активен только в native kernel; тесты проверяют вход, reverse unwind, header/body mutation, отсутствие downstream construction, finally и native stack. Не добавлен второй dispatcher/RouterListener.
- ErrorMapper в Http: InputError (перенесён из Routing в Http) и native RequestExceptionInterface → safe 400, matcher miss 404/405 Allow/HEAD → Response внутри global pipeline; kernel exception → safe Response внутри route pipeline; thrown middleware/post-processing/cleanup → outer boundary после unwind, без raw exception headers/status/message. HEAD готовится после pipeline; deferred StreamedResponse/BinaryFileResponse отклоняются до send. M1 отклоняет X-HTTP-METHOD-OVERRIDE и effective method != real method (400), без глобальных изменений Symfony. Safe bootstrap 500 и SAPI output policy предыдущего checkpoint сохранены.
- Lifecycle A/B/failure/cleanup/C: пять независимых Application graphs в одном процессе, ссылки на прежние graphs/controllers/request/resources удерживаются; разные constructor-captured identity instances, реальный tmpfile закрыт в finally при success, handler failure и cleanup exception, RequestStack пуст. Не заявляем поддержку persistent workers/subrequests/streaming.
- Task 11: Application::declarations() возвращает тот же immutable snapshot, что builder::declare(); Declarations::metadataFor(owner,key) возвращает безопасные metadata без DI. Ordered modules/deps, binding provenance, routes name/method/path/handler/constraints/parameters/middleware order, global middleware metadata. Closure identifiers без captured values. Существующий RouteRegistry и HttpEntrypoint structural definitions защищены от overrides, обычные DI overrides сохраняются. No autoload controllers/middleware, no service factories при declare/build/inspection; проверено autoload spy, factory counter и отсутствием секретов в JSON snapshot. Отдельный inspection service/CLI/TS generator не создавался.
- Example examples/minimal-http: собственные composer.json/lock/vendor, path repositories с relative paths; две GET декларации health и hello; constructor DI UrlGenerator, JSON, route middleware header. README содержит install/start, allowed hosts, public dir, limitations, root-suite prerequisite. Runtime graph 21 packages, dev 0, общие версии совпадают с root; PHP-DI 7.1.1, Symfony 8.2.0. HTTP manifest явно требует psr/container ^2.0 (уже в runtime graph); composer update только framework-http exit 0, существующие версии не изменились. Example online composer update --no-dev exit 0, реальная установка. Composer strict validate 5 manifests, root/example platform checks, root/example audit --locked exit 0, no advisories; path publication-date warning не блокирует install.
- PHPUnit 123 tests / 424 assertions, PHPStan level 8 (включая production example code), style:check 0/48, git diff --check exit 0. Error contract cases вместе с MiddlewareTest.php, без дублирующего ErrorsTest. Persistent SapiBoundaryTest и MinimalHttpTest: по 9 реальных loopback requests, latter через production public/index.php, test-only bootstrap failure fixture отдельно, последующий success; cleanup owned server. Отдельный smoke ровно README command php -S 127.0.0.1:PORT -t public public/index.php: GET /health, encoded /hello, HEAD, POST 405+Allow, 404 — 5/5 PASS; сервер остановлен. Для root composer test требуется предварительный composer --working-dir=examples/minimal-http install --no-dev; это указано в README. Изолированные consumer installs и final gate остаются Tasks 13–15; Linux/PHP-FPM не проверялись.
- Logging: none. Checkpoint готов к review/fix/commit; Tasks 13–16 не начаты.

### Review/fix checkpoint 3 (2026-11-29)

- Review воспроизвёл три блокера: global middleware array references изменяли runtime после declare; structural DI overrides RoutingKernel, UrlGenerator и HttpKernelInterface обходили единый registry; мутация Request method middleware ломала HEAD response contract. Обратная мутация GET → HEAD теряла body.
- Regression-first: testGlobalMiddlewareReferences|testStructuralRoutingBindings|testOriginalHeadMethod|testOriginalGetMethod до fix exit 1 (6 failures), после fix exit 0 (6 tests / 18 assertions). Дополнительно class-string references, user/module override всей structural composition и positive application binding override.
- HttpModule копирует middleware list по значениям при register, metadata и literal DI value берутся из одного detached списка. RoutingModule аналогично копирует explicit resolver list. Closure captures по-прежнему принадлежат приложению; freeze касается структуры, не состояния доверенного прикладного кода.
- Все 10 структурных bindings HTTP/Routing зарегистрированы через существующий overridable: false (HostPolicy, MiddlewarePipeline, HttpEntrypoint; RouteRegistry, ArgumentValueResolver, ControllerResolver, native HttpKernel, RoutingKernel, HttpKernelInterface alias, UrlGenerator). HTTP-only custom kernel по-прежнему подключается отдельным module при отсутствии Routing. Прикладные middleware/services и explicit resolver bindings можно override в рамках обычного provenance contract. Core не изменён.
- HttpEntrypoint сохраняет исходный real method, protocol/transport и использует копию Request для финального native Response::prepare; route middleware получает тот же исходный объект, формат ответа может быть выбран pipeline. Error preparation использует исходный method (включая SAPI/bootstrap failure), не повторно разбирает изменённый метод или malformed override. HEAD без body даже после mutation, GET не теряет body из-за post-processing mutation. Не вводим запрет на явные мутации Request доверенным middleware; это не sandbox.
- PHPUnit 148 tests / 464 assertions, PHPStan level 8, style:check 0/48, git diff --check exit 0. Оба реальных SAPI suites прошли. Import Closure сохранён: нужен в PHPDoc, а не неиспользуемый import. Logging: none. Повторный review PASS; checkpoint закоммичен: 6c62f89 feat: implement HTTP middleware lifecycle and minimal application.

<!-- Commit checkpoint: tasks 9-12 -->

### Фаза 4 — Проверка установки и границ M1

- [x] Task 13: Физическая модульность и production-like installs. (depends on 12)
  - Files: tests/fixtures/core-only/composer.json и lock либо временный manifest, examples/minimal-http/composer.lock, tests/Integration/Distribution/, tooling/verify-m1.py при необходимости.
  - В отдельных временных каталогах установить реальные packages через path repositories; сохранить относительный layout consumer/package, сгенерировать и зафиксировать locks один раз, далее composer install --no-dev из lockfiles, strict validate/platform/audit. Root/consumer/package manifests и locks не содержат локального absolute path; проверить autoload paths в копии, path options symlink:false для mirror. Версия и reference policy воспроизводимы без remote/git metadata. Core-only требует только Core: реальный entrypoint и metadata, vendor graph без framework-http/routing, symfony/http-foundation/http-kernel/routing, frontend/DB/Console/Monolog/dev packages. HTTP example: реальные Core+Http+Routing, нет Vue/DB/auth/Console/dev tools включая PHP-CS-Fixer, запустить HTTP. Root vendor не участвует. Сверить общие версии, lock drift, autoload paths; document provisional package version при необходимости.
  - Logging: none.
  - Приёмка: два чистых installs и запуск без root vendor, без ignore-platform/security и фиктивных пакетов; лишняя обязательная зависимость блокирует M2.

- [x] Task 14: Архитектурные и regression contracts. (depends on 13)
  - Files: tests/Contract/, phpunit.xml, phpstan.neon, tooling/verify-m1.py при необходимости.
  - Исполняемая проверка Core imports/graph независимо от root autoload; Http не импортирует Routing; runtime не зависит от dev tools/fixtures. Перенести все обязательные M0 DI/HTTP/metadata scenarios на production API и новые middleware gates. PHPUnit, PHPStan level 8 (packages/tests/example), php -l, composer style:check (PHP-CS-Fixer dry-run), Composer strict validate/platform/audit; no ignoreErrors/baseline. Стиль проверять на каждом checkpoint; не запускать formatter на frozen M0 evidence. Проверить отсутствие debug/runtime logs, placeholders, secrets. M0 fixtures не изменять ради прохождения.
  - Logging: none.
  - Приёмка: все checks exit 0, no skip обязательных сценариев; зафиксированы tested PHP patch/окружение/версии. Linux/FPM только если реально испытаны.

- [x] Task 15: Реальный SAPI smoke и воспроизводимый gate M1. (depends on 13, 14)
  - Files: tooling/verify-m1.py либо минимальный runner, tests/Integration/Example/, документация evidence.
  - Чистый --no-dev install HTTP example, временный loopback PHP built-in server, createFromGlobals/send. GET/HEAD/404/405+Allow, encoded route, invalid input, middleware header/short circuit, safe error и последующий success; test-only negative routes не попадают в обычное example. Raw wire HEAD, отсутствие stack trace; cleanup owned server при timeout как в M0; временная копия без local secrets/symlinks. Не трогать чужие сервисы/порты.
  - Logging: none.
  - Приёмка: одна документированная команда gate, exit 0; реальный SAPI, не Request::create вместо wire. Недоступный SAPI — блокер.

- [x] Task 16: Актуализировать каноническую документацию M1. (depends on 15)
  - Files: README.md, docs/ (только необходимое), architecture.md, developer-experience.md, implementation-plan.md, .ai-factory/DESCRIPTION.md, .ai-factory/ROADMAP.md, AGENTS.md; ADR 0002 если уточнён.
  - Documentation checkpoint через aif-docs: реально работающий API, package boundaries, команды, tested vs open, named route/middleware/error semantics, metadata; не заявлять fullstack/production-ready. Сохранить исторический M0 snapshot, evidence M1 отдельно. Не создавать отчёт вместо working docs.
  - Logging: none.
  - Приёмка: code examples работают, ссылки и контекст актуальны; M1 закрыть отдельно только после review/fix/strict verify. M2 не начинать.

### Evidence checkpoint 4 (Tasks 13–16, 2026-11-29)

- Окружение: macOS Darwin arm64, PHP 8.5.13 CLI/cli-server, Composer 2.11.1, PHP-DI 7.1.1, Symfony HttpFoundation/Routing/HttpKernel 8.2.0, PHPUnit 13.4.8, PHPStan 2.3.7, PHP-CS-Fixer 3.95.32. Platform constraint ^8.5, platform.php 8.5.0 не отдельный runtime test. Linux/PHP-FPM и persistent workers не проверялись.
- Task 13: tests/Fixtures/Distribution/core-only/{composer.json,composer.lock,probe.php} и examples/minimal-http собственные manifests/locks; локальные path repositories reference=config, версии 0.1.0, symlink:false для consumers. Composer update один раз создал Core-only lock и обновил только references трёх HTTP path packages для mirror; общие версии совпадают с root. Не было новых runtime deps. Версии/имена/лицензия proprietary временные, публикация не согласована. Отсутствие local absolute path в repositories/dist подтверждено runner. Consumer vendor graph сравнивается с lock и точным разрешённым набором: Core-only 5 runtime-пакетов, HTTP 21, dev=0. Physical mirrors, проверка reflection/autoload, Core-only aliases/entrypoint/metadata; root vendor ещё отсутствует при установке и исполнении обоих consumers. Все lock SHA256 неизменны после install.
- Task 14: executable architecture guard для Core/HTTP/Routing imports, manifest boundaries, runtime debug/logging/placeholders, installed graph. Existing M1 unit/integration/contract tests сопоставлены с обязательными M0 DI/HTTP/metadata scenarios; дополнены missing alias, explicit scalar/union constructor definitions, circular native dependency (separate process). PageValue normalization, альтернативный dispatcher/container и mutation/reuse native container из M0 — исследовательские сценарии, не часть M1; frontend result adapter отложен в M2, неизвестный return в M1 → 500. PHPunit failOnSkipped/failOnIncomplete включены. PHPStan level 8 не анализирует только nested fixture vendor (не own source, no baseline/ignoreErrors), syntax/style 51 собственный PHP-файл. M0 code/locks не менялись.
- Task 15: python3 tooling/verify-m1.py копирует source в TemporaryDirectory без vendor, env/auth/cache и исходных symlinks, использует отдельный COMPOSER_HOME и обычный download cache. Composer install из locks, без --ignore-platform-reqs, prerelease или отключения audit/security; strict validate 6 manifests, platform/audit root и двух consumers exit 0, no advisories. HTTP-only clean mirror запущен до root dev install: 15 обычных HTTP-запросов (health, encoded greeting, named URL, strict int/overflow, short circuit header, handler/bootstrap failure, 404, GET/POST 405+Allow, POST 201, invalid Host, method override, subsequent success) плюс 6 raw wire HEAD (200/403/404/500), все PASS. Negative routes находятся только в tests/Fixtures/Http/distribution-*.php, normal routes идут через production public/index.php. Owned server terminate/wait/kill on timeout; runner child commands имеют timeout/process-group cleanup. Финальный gate exit 0, temporary copy removed; root/consumer locks не изменены. Первый runner запуск выявил использование Popen.check_returncode вместо явной проверки; следующий чистый запуск выявил анализ nested vendor, оба исправлены без ослабления own-code checks.
- Task 16: README, docs/m1-runtime.md, example README, architecture.md, developer-experience.md, implementation-plan.md, AGENTS, DESCRIPTION, ROADMAP, ADR 0002 обновлены. DX 2.1 взят из реальных bootstrap/routes/public files, будущие API отмечены как гипотезы; M0 evidence сохранён. Mirror reinstall для local edits документирован.
- Финальный clean gate после добавления DI regression tests: 151 tests / 470 assertions, PHPStan level 8, style 0/51, syntax checks, 21 raw/normal SAPI requests, three clean installs (two consumers and root dev harness), six strict validations, platform/audit exit 0. Logging: none. Все implementation tasks 1–16 выполнены; финальный review/fix/strict verify/commit ещё предстоит, M1 не закрыт, M2 не начат.

### Review/fix checkpoint 4 (2026-11-29)

- Review воспроизвёл два false PASS полного verification gate: новый symfony/console в HTTP package manifest при неизменных root/consumer locks и импорт Framework\Database из Core. Реальные runtime packages не требовали исправлений.
- Regression-first: python3 -B tooling/test-verify-m1.py до fix — 6 tests, 12 failed negative subcases (added/removed dependency, constraint/autoload drift и optional namespace imports); positive control PASS. После fix — 6/6 PASS; расширенный suite — 9/9 PASS, включая path/mirror drift, optional package dependencies, fully qualified references, namespace aliases/group imports, case-insensitive namespace matching и allowed groups/aliases.
- verify_manifest_paths сверяет каждый локальный path package в root и обоих consumer locks с manifest реального пакета из изолированного packages/: имя, relative source path, version mapping, reference=config, mirror policy и runtime-relevant fields require/conflict/replace/provide/autoload/extra/type/bin/include-path/target-dir. Missing/duplicate/unregistered path records отклоняются. Не вычисляем заново внутренний Composer reference hash и не обновляем lockfiles внутри gate; проверяем содержимое dependency/autoload contract.
- verify_architecture использует разрешённые направления namespace и внутренних package dependencies: Core → Core, Http → Core/Http, Routing → Core/Http/Routing. Любой другой Framework namespace отклоняется независимо от того, существует ли модуль. Общий Framework root alias/group запрещён; группировка внутри разрешённого namespace допустима. Core по-прежнему не импортирует Symfony. Это статический guard архитектурных соглашений, не sandbox произвольного PHP.
- Permanent tooling/test-verify-m1.py запускается самим gate, negative mutations только во временных копиях, без Composer updates/сетевых installs в self-tests. Полный python3 -B tooling/verify-m1.py exit 0: 9 Python runner tests; 151 PHPUnit tests / 470 assertions; PHPStan level 8, style 0/51, 21 SAPI requests, clean 5/21 runtime consumer graphs и root dev harness; lock SHA256 unchanged. Production code, manifests/locks и M0 fixtures в fix не менялись. Logging: none.
- Все 16 implementation tasks выполнены; повторный review и формальный strict verify ещё предстоят. M1 не закрыт, M2 не начат, коммит не создавался.

### Финальная приёмка M1 (2026-11-29)

- Повторный review Tasks 13–16: PASS. Независимые негативные пробы предыдущих блокеров теперь отклоняются с exit 1 до установки; прямые вызовы guards подтвердили причины отказа. Новых блокеров нет.
- Strict verify (workflow.verify_mode: strict): PASS, 16/16 implementation tasks. Команда python3 -B tooling/verify-m1.py exit 0: 9/9 runner tests, 151/151 PHPUnit tests / 470 assertions, 21/21 SAPI requests (6 raw-wire HEAD), PHPStan level 8, PHP syntax и style 0/51, 6 Composer strict validations, platform/audit, три clean installs. Core-only 5 и HTTP 21 runtime packages, dev=0, root vendor не участвовал в consumer execution; locks неизменны.
- Architecture / Rules / Roadmap / Documentation gates PASS; Research Context SHA256 совпал после нормализации active summary; M0 fixtures, locks и research snapshot неизменны относительно 9a637ca. Git diff --check PASS. Logging: none.
- Закрытие M1 согласовано пользователем после strict verify. Финальный checkpoint: test: verify modular installs and HTTP contracts. M1 закрыт в Roadmap и каноническом плане, рабочий API и ограничения документированы. M2 не начат; отдельный согласованный план необходим. Linux/PHP-FPM, persistent workers, frontend и production deployment не верифицированы и не входят в M1.

<!-- Commit checkpoint: tasks 13-16 -->

## Критерии завершения M1

1. Реальный минимальный Core и HTTP example с двумя именованными маршрутами; явные modules, deterministic ordering, errors/override/freeze, metadata до runtime.
2. Один native HttpKernel, один native matcher, один registry для URL/diagnostics; Request/Response upstream. Strict arguments, safe errors, реальный around middleware с Response post-processing и short circuit до construction/resolve.
3. Fresh SAPI graph и cleanup доказаны тестами; Core-only/HTTP clean --no-dev installs без root vendor и лишних модулей.
4. PHPUnit, PHPStan level 8, syntax, style:check (concat spacing one), Composer platform/audit и реальные HTTP smoke зелёные; без встроенного логирования. Ограничения записаны, M0 сохранён.
5. Review/fix/strict verify, commit по согласованию. После gate закрыть M1 в roadmap и основном плане. Если installation boundaries или lifecycle не проходят — блокер, не переходить к Vue.
