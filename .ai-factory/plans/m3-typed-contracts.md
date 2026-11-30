# План реализации: M3 — PHP → TypeScript, страницы, формы и named routes

Branch: master
Created: 2026-11-30
Baseline: afbf7a0 (M2 final review / strict verify PASS).

## Settings

- Mode: full; Testing: yes; Docs: yes; Logging: none для каждой задачи.
- Основной PHP 8.6.0; совместимость ^8.5 и Composer platform 8.5.0 сохраняются. PHPStan level 8, PHP-CS-Fixer concat_space one. PHP_CS_FIXER_PHP_DIR только для style-check при несовместимости fixer с PHP 8.6.
- Master, без новой ветки/worktree/remote/push. Каждый checkpoint: implement → review → fix → re-review → согласованный commit. В конце отдельный strict verify.
- Использовать явно @.ai-factory/plans/m3-typed-contracts.md. Не менять глобальное окружение, чужие проекты, ранее выбранные runtime/JS deps без доказанного конфликта. Bun, pinned M2 frontend stack, чистые временные копии.
- Никакого runtime logging, logger/LogModule/LOG_LEVEL/Monolog direct dep или временных debug logs. Ошибки, CLI/test output и evidence допустимы.

## Roadmap Linkage

M3 — PHP→TS контракты и генерация маршрутов; implementation-plan.md §6, architecture.md §8, developer-experience.md §§5–6, components-research.md (Spatie), docs/m1-runtime.md, docs/m2-runtime.md, ADR 0001–0004. Цель: PHP-first DX без ручного дублирования wire/page/route contracts в Vue и второго backend. M4 PostgreSQL/CRUD и сравнение DX остаётся отдельным этапом до Milestone A.

## Baseline и границы

M2: Core/HTTP/Routing/Frontend/Session, Symfony native matcher/generator, frozen metadata, Inertia 3 + standalone Vue/Nuxt UI. 193 PHPUnit / 674 assertions, 9 M1 + 12 M2 runner tests, 7 production + 2 dev Chromium, clean runtime graphs 5/21/22/29 (dev=0). Все M2 protocol/security/session gates обязательны.

- ApplicationBuilder::declare() возвращает immutable Declarations до build(); metadataFor(owner,key) читает scalar snapshots. RoutingModule регистрирует routes metadata (name/method/path/parameters/constraints/handler/middleware), FrontendModule — pages (component/propsClass). PageRegistry::add(name, ?class-string<PageProps>), PageProps::toArray(), PageResult и PropsSerializer. Не создавать второй registry или PHP URL generator.
- Tasks: literal page maps, TaskData::toArray(), CreateTaskInput::validate(mixed) создаёт DTO только после Validator. TaskController передаёт PHP url/action/backUrl; src/types.ts вручную содержит Task. TaskPageRenderer добавляет errors/csrf отдельно. Сохранить CSRF/validation/redirect/flash, Inertia lifecycle.
- Dev-only generation из явных экспортируемых контрактов. PHP runtime не зависит от Spatie/генератора. Literal pages остаются разрешёнными без обещания сильной типизации. Не вводить ORM/DB/auth/SSR/Queue/Console, validation DSL, новый client router, automatic discovery, compiler PHP/PHPDoc или новый process supervisor.
- Spatie standalone — кандидат; точная latest compatible stable версия после isolated spike, не утверждать совместимость по историческому dry-run. Полный Laravel/FrameworkBundle недопустим; транзитивные Illuminate-пакеты оценить отдельно. При blocker сначала сузить type profile или проверить готовую альтернативу, не писать compiler.
- Предлагаемые пути: research/spikes/m3/; opt-in dev-only service/package (packages/types или tooling/types, решить по reuse/graph); examples/tasks/bin/types-generate; examples/tasks/src/generated/{contracts.ts,routes.ts,pages.ts}. Если хватает небольшого сервиса, не создавать лишние package/module/adapter.

## Контракт и правила приёмки

1. Один canonical source на контракт. Page DTO, wire input и validated DTO различаются; form state принадлежит клиенту. CreateTaskWire title:string может экспортироваться из явного контракта CreateTaskInput, если shape совпадает; runtime validation не меняется.
2. Кандидаты для allowlisted DTO/enum: string/bool/int (safe JS integer), finite float, null/nullable, optional key ≠ nullable, list<T>, explicit map/shape, nested DTO, backed enum, даты с явным форматом, bigint/decimal как string. Никаких implicit any/unknown fallback, arbitrary objects/ORM/secrets. Unsupported → generation error; PHPDoc/property и actual JSON сверять. Обязателен минимальный Tasks profile; поддержка остальных типов — только по evidence Task 2.
3. PageProps::toArray() — explicit export, не reflection dump. Проверять реальные имена/форматы JSON, injected errors/csrf и empty object vs array. Не включать реальные токены, ошибки сессии, private data/metadata в generated files.
4. Typed route helper: named GET/POST, mandatory variables, explicit string/int contracts, safe supported constraints. Type-level diagnostics for ordinary typed calls; exact own keys and safe runtime values checked independently. PHP UrlGenerator — oracle. Только доказанный relative same-origin subset; не транслировать arbitrary PCRE, не обещать parity для base path, absolute URL, query arrays/encoding. Unsupported route явно excluded из frontend allowlist или generation error. Не экспортировать handlers/middleware. Request-dependent URLs оставляем PHP. Никакой авторизации через типы.
5. Deterministic generated output, UTF-8, stable order, no timestamps/absolute paths, check mode без записи, fail on stale/missing/extra owned files, validation before writing; documented atomicity. Default committed generated artifacts + CI --check; менять policy только по evidence.
6. Runtime graphs/locks и M2 gates сохраняются. Dev graph расширяется только обоснованно. Production --no-dev без Spatie/генератора/Node/Vite работает с prebuilt assets. PHP/TS/typecheck/browser/audit без skip/platform bypass. Failure/timeout/cancellation reuse M2 runner.
7. Версии, команды, exit codes, hashes, deviations и ограничения фиксируются по checkpoint; если безопасный subset требует большого type engine, остановиться и согласовать сужение.

## Уточнения после aif-improve (30.11.2026)

- **Обязательный минимальный профиль:** две реальные Tasks pages, TaskData/list, title:string wire, три named routes и page/error/CSRF props. Nullable, optional, enum, вложенные DTO и даты/decimal изучаются на bounded fixtures; дополнительные типы поддерживаются только при доказанной необходимости и согласованной сериализации, иначе явный отказ. Не превращать spike в реализацию полной PHP type system. Core/HTTP не требуют DTO и codegen.
- **Фактический wire:** PropsSerializer уже ограничивает UTF-8, depth=32, nodes=10000, JS-safe integer и finite floats; принимает только arrays/scalars/null, пустой array — list, nested stdClass/enum/DateTime не допускаются. PageDocument/InertiaRenderer отдельно превращают верхний props/errors в JSON object. Не изменять эти guards. Для nested empty map выбрать явно поддержанный способ или исключить такой wire shape; enum/date/decimal экспортировать через явное преобразование в scalar с соответствующим generated типом. Никаких implicit reflection dumps.
- **Не две схемы:** transformer описывает PHP property/PHPDoc types, а PageProps::toArray() может вернуть иной shape. В spike доказать, как одни явные PHP declarations задают wire contract; использовать существующий явный export и контролируемое согласование имён/форматов (не поддерживать второй TS schema DSL). Проверять реальные сериализованные fixtures, включая отрицательные расхождения. Если произвольная toArray() логика не выводится, ограничить typed mode договорённым профилем; не обещать статически доказанную типизацию произвольного PHP. Отдельный runtime schema validator не вводить по умолчанию.
- **Vue integration first:** в spike проверить конкретный generated import в defineProps и useForm на pinned Vue/Vite/Nuxt UI/Inertia, не только tsc интерфейсов. Проверить SFC compiler (его AST-based type resolution может не поддержать сложный mapped/indexed type), vue-tsc и production build. Default именованные плоские интерфейсы page props; page map для resolver/проверок не должна ломать defineProps. Проверить template diagnostics; keep client-only state types local.
- **Metadata routes:** RouteRegistry::metadata() содержит имена переменных и constraints, но не scalar argument types; closure metadata не хранит callable. Для typed exports выбрать явную декларацию scalar parameter contract, проверяемую против frozen metadata/доступной class-method reflection без создания handler, или подтверждённое минимальное расширение canonical metadata. Не выводить int из regex, не читать файл контроллера как текст. Closure/ambiguous handler без доказанного контракта исключить из typed export либо требовать явный проверяемый профиль.
- **Реальный путь URL:** проверяем не только string parity, но и native matcher + ArgumentValueResolver (int принимает строгое десятичное представление и PHP int range). TS helper ограничивает числа safe integer, JS runtime args — exact own keys; unknown name, missing/extra params (включая переменную, не только literal), некорректный тип, inherited/prototype keys, double slash, dot segments и encoded separators не должны превращаться в другой same-origin path. TypeScript structural typing не гарантирует exact keys для всех переменных; runtime guard обязателен. Для unsupported cases документировать исключение вместо универсального regex engine. Root-relative helper явно требует root mount; PHP URLs сохраняются для base path/absolute/query profiles.
- **Порядок интеграции:** нельзя ждать Task 13 для исправления install/lock/copy/analyse/style harness. При первом новом manifest/path repo/dev code обновить affected checks и tests в том же checkpoint. Текущий M1 install() сравнивает --no-dev installed graph с packages+packages-dev; разделить runtime/dev lock graph и доказать regression guard сразу при добавлении require-dev. Не копировать dev vendor в production. M2 prebuilt copy сейчас переносит только фиксированный набор PHP entrypoints и src/*.php; при shared composition file или вложенных DTO обновить явный runtime allowlist в той же задаче, не копировать весь проект. Root copy_source/phpstan/style/lint сейчас не включают arbitrary tooling paths или extensionless bin/types-generate; добавить фактический owned code, не ослаблять checks.
- **Не скрывать stale:** committed generated files default; на clean checkout сначала check existing files, отдельно generate в fresh disposable output и compare bytes, затем build → vue-tsc (Nuxt UI declarations появляются при build). Gate никогда не регенерирует stale checked-in files перед первым --check. Dev consumer install отдельно от runtime consumer --no-dev (две copies), no root vendor fallback. Один reusable generator entrypoint; root dev harness может тестировать его, но example CLI не должен зависеть от корневого vendor. Если CLI/transformer размещены в dev-only package, production declaration/bootstrap не импортирует его классы/attributes как обязательный runtime dependency.
- **Честная приёмка:** добавление обязательного prop не обязательно ломает Vue, который его не читает; доказать ошибку на typed producer/fixture или form initializer, rename/remove/type change — на реальном затронутом caller. Не требовать искусственных uses каждого поля. Проверять ожидаемый TS diagnostic code/symbol, а не только nonzero. Для runtime page tests проверять наличие/отсутствие reserved errors/csrf отдельно от DTO, не считать типизацию проверкой авторизации.

## Commit Plan

- Tasks 1–4: research: validate standalone typed contracts and route generation
- Tasks 5–8: feat: add dev-only deterministic contract generator
- Tasks 9–12: feat: integrate generated task page form and route contracts
- Tasks 13–16: test: verify typed contracts and document M3

## Evidence checkpoint 1–4 (30.11.2026)

- Первый Packagist timeout устранён; повторный Composer update exit 0. Spatie 3.3.1, isolated graph 19 + 1 dev, audit/platform/validate PASS. PHP 8.6 upstream deprecation spl_object_hash() не подавляется; generation PASS.
- Clean fixture install, deterministic output, explicit allowlist, negative mixed/raw/type override/missing reference/collision, pinned Vite build/vue-tsc, actual Index.vue generated props/form; TS2339 template negative PASS.
- Actual Inertia JSON: 13 positive / 14 rejected wire cases; real TaskData/CreateTaskInput + probe pages generated and checked via satisfies; TS2353 serialized key / TS2322 PHPDoc shape mismatch controls PASS.
- Route oracle/matcher/argument resolution: 7 accepted / 40 rejected, 7 route compile-time negatives; native negative matrix, literal metadata, union signatures, optional error key, independent source roots; cold snapshot feeds isolated transformer and pure route export before native parity oracle. Actual bootstrap metadata equality PASS.
- Final combined research gate exit 0, PHPStan 8 and 193 PHPUnit / 674 assertions PASS. M2 runtime/locks unchanged; full strict M2/M3/browser gate not run at this research checkpoint.
- ADR 0005 and reproducible evidence in research/spikes/m3/README.md. Tasks 1–4 implemented; initial review FAIL, all 5 blockers and 3 suggestions addressed; re-review PASS; commit 00b97b9.

## Tasks

### Фаза 1 — Исследование и wire-профиль

- [x] Task 1: Standalone TypeScript Transformer spike.
  - Files: research/spikes/m3/README.md, isolated composer.json/lock, fixtures.
  - Сверить upstream docs/source/tests spatie/typescript-transformer, установить latest compatible stable без Laravel adapter/full Laravel, platform bypass и audit suppression. Зафиксировать PHP 8.6 runtime / ^8.5 baseline, exact graphs/version/лицензии, Composer audit, PHPStan compatibility. Проверить explicit classes, enum, PHPDoc generics, optional/nullable, aliases, names/collisions, error handling. Не обновлять M2 locks. Проверить generated imports в настоящих .vue SFC с defineProps/useForm, Vue compiler build, vue-tsc и template errors. Пробы изолировать от runtime и global toolchains.
  - Logging: none.
  - Приёмка: clean isolated install, настоящие generated TS types и Vue SFC проходят pinned vue-tsc/build; unsupported input не silently any; обоснованный выбор инструмента/ограничений.

- [x] Task 2: Wire serialization и supported type matrix. (depends on 1)
  - Files: research/spikes/m3/contracts/, PHP/TS fixtures and tests.
  - Реальные PageProps::toArray()/PropsSerializer fixtures: scalar/null, optional omitted/present-null, list empty/nonempty, explicit map (empty object), nested DTO, backed enum, finite float, safe int ±(2^53−1) и unsafe int, bigint/decimal string, ISO date/time string. Negative: mismatch PHPDoc/property/serialized key, uninitialized field, recursive/unsupported shape, arbitrary object, nonfinite value, private data. Зафиксировать текущий [] для empty array, top-level errors object, reserved keys и отсутствие nested object support; сравнить actual PageResult snapshot и Inertia JSON, а не только transformer output. Enum/date/decimal explicit scalar conversions, nested DTO explicit exports; не расширять M2 serializer на все объекты. Выбрать точный минимальный supported subset, single PHP wire declaration strategy и TS positive/negative tests.
  - Logging: none.
  - Приёмка: actual JSON и generated TS согласованы; unsupported/secret types дают actionable error, не any. Зафиксировать optional/nullable и wire vs validated/form state.

- [x] Task 3: Named routes parity spike. (depends on 1)
  - Files: research/spikes/m3/routes/, PHP/TS parity fixtures, tests.
  - Текущие RouteRegistry/UrlGenerator и metadata parameters; named href/action без собственного matcher. Сравнить actual PHP URLs для literal path, mandatory params, Unicode, spaces, percent, slash/backslash, dot segments, ?/#, constraints, unsafe number, absent/extra params, invalid/unknown names. Не переносить PCRE вслепую: supported constraint subset, explicit export allowlist, fail closed. Root-relative only; base path/query/absolute вне scope до доказанной parity. Определить explicit scalar parameter type по проверяемому источнику: metadata сегодня не содержит типа аргумента, closure handler недоступен. Проверить matcher/ArgumentValueResolver parity для каждого принятого URL, включая int canonical decimal/range; rejected URLs не направляют на иной ресурс. TS negative typecheck на missing/wrong/renamed route и тип параметра; runtime exact own keys/prototype/extra variable args и unsafe values.
  - Logging: none.
  - Приёмка: положительная parity и негативная матрица документированы; невозможность выражения constraints не превращается в unsafe helper.

- [x] Task 4: Декларативный seam и решение M3. (depends on 2, 3)
  - Files: research/spikes/m3/README.md, docs/adr/0005-typed-contracts.md, architecture.md по необходимости.
  - Проверить actual ApplicationBuilder::declare(), RoutingModule/FrontendModule metadata, shared bootstrap; доказать генерацию без build()/container resolution/controller instantiation/request/DB/secrets. Explicit declarations для wire/export allowlist без копии route/page registry. Выбрать owner dev service, require-dev, naming, generated artifact/check policy, exact public metadata. Зафиксировать способ обозначения typed wire exports без mandatory dev-only attributes в production и standalone dev consumer topology. Рекомендация: один reusable dev package только если нужен независимый consumer; иначе минимальный dev service. Проверить возможность cold generation без session storage/public build, не создавать отдельный "build-only" registry. Зафиксировать, как передаются request-dependent config без runtime I/O и production secrets. Если transformer/route parity/seam не годятся — blocker и решение до Task 5.
  - Logging: none.
  - Приёмка: clean spike + tests PASS, ADR описывает выбор и границы, typed mode opt-in.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2 — Dev-only генератор

- [x] Task 5: Единая декларативная сборка и export metadata. (depends on 4)
  - Files: examples/tasks/bootstrap.php, shared declaration entry, dev tooling, packages/core/routing/frontend только если нужно, contract tests.
  - Вынести общую composition factory, если bootstrap сразу вызывает build(); runtime и CLI получают одинаковый builder snapshot. Explicit wire/export selection с проверкой route/page existence, duplicates/unknown names и literal page policy. Controllers/services/session/DB/secret I/O не запускаются; forbidden runtime access тестировать throwing sentinels. Сохранить sealed bindings/M1 lifecycle и plain Response. Одновременно обновить M2 prebuilt PHP allowlist, если composition вынесена из bootstrap, и PHPStan/style/lint/copy_source для новых owned paths. Проверять metadata equality при реальном build() на disposable config, не конструировать controller/service при declare().
  - Logging: none.
  - Приёмка: metadata equality build vs declare, clean generator без runtime resolution; старые M2 contract tests PASS.

- [x] Task 6: Генерация типов DTO, wire и page map. (depends on 5)
  - Files: chosen dev service/manifest/lock, tests/Contract/Types/, generated fixtures.
  - Тонкая интеграция Transformer: explicit allowlist, deterministic names/imports, collisions, supported matrix Task 2. Page map uses actual component metadata/props class; errors/csrf modeled per actual contract (not all pages have csrf). Unsupported literal maps явно excluded, не false typed; no untyped fallback. DTO field names and wire serialization fixtures, shape/collision diagnostics. Tool не импортируется production modules. В том же checkpoint разделить M1 lock_graph runtime/dev для require-dev, обновить path repo allowlist при новом dev package и negative tests (missing runtime, dev leak, drift); root dev tests и standalone dev consumer должны иметь свои корректные autoload graphs. Не ждать Task 13. Reserved errors всегда JSON object, csrf только на соответствующей странице; описать слой protocol props один раз, не разрешать их пользовательский экспорт. Проверить Vue SFC import shape из spike и отсутствие собственных TS-копий.
  - Logging: none.
  - Приёмка: generated declarations compile; supported shapes/errors covered, private fields absent, unsupported fails before writing.

- [x] Task 7: Typed named-route generator. (depends on 5, 3)
  - Files: dev service, TS generated route helper/types, PHP/TS parity tests.
  - Only frontend-exported route names from canonical metadata; method/required params typed, no duplicate paths, handler/middleware/internal metadata. Apply proved encoding/constraint subset and reject unsafe/unknown parameters at runtime even from JS, including prototype/inherited keys, extra args via variables and unsafe integers. Require same native route/argument resolution for accepted fixtures; supported type/profile checked against metadata, not guessed from regex. Include type-level negative tests and PHP oracle. No regex translator, second router, request host injection or fetch wrapper.
  - Logging: none.
  - Приёмка: TS catches missing/extra/wrong names/types; PHP/TS URLs equal for supported fixtures; unsupported exports fail clearly.

- [x] Task 8: CLI, deterministic output и stale check. (depends on 6, 7)
  - Files: examples/tasks/bin/types-generate, chosen dev service, composer scripts/config if needed, runner tests.
  - Plain PHP CLI, one reusable service (future Console uses it). Explicit project root and fixed owned generated directory/file allowlist; check mode non-mutating and nonzero on missing/stale/extra owned files, safe path/symlink/overwrite boundaries. Refuse non-owned destination content; stage complete outputs and validate before replacing, document per-file vs set atomicity and recovery; no claim of atomic multi-file write if unsupported. New CLI entrypoint (even extensionless) included in lint/PHPStan/style and copied where appropriate. Ensure direct consumer CLI runs with its own dev vendor and fails clearly if no-dev. Stable order, bytes identical across isolated absolute paths, no timestamps/secrets. Dev installation from locks; no HTTP runtime generation or new watcher.
  - Logging: none.
  - Приёмка: two independent runs byte-identical; negative stale/missing/collision/unsafe destination tests; failures don't modify unrelated files; no production generator dependency.

## Evidence checkpoint 5–8 (30.11.2026)

- Shared TaskApplication::configure() used by runtime bootstrap and CLI. Cold declare, typed fixture, sentinel and registry metadata equality tested; runtime copy allowlist already includes flat src/*.php, including new factory.
- Opt-in packages/types: root and standalone Tasks require-dev only, Spatie 3.3.1 lock, native supported-profile validation, explicit aliases, frozen selection, page map and separate protocol props. Actual Tasks pages still literal until Task 9. Generated contracts/pages/routes committed-output policy; no runtime import.
- Root dev graph 97, standalone Tasks dev graph 47 = 29 runtime + 18 dev. Previous runtime lock graph unchanged; no existing dependency versions updated. M1 runner separates lock graphs, rejects missing runtime/dev leak/manifest drift. 11 runner tests.
- Route generator native parity 5 accepted / 32 rejected, union negatives, metadata path/constraint rejection; actual Inertia JSON satisfies typed PageMap, form wire and generated SFC compile; TS2339 template negative.
- CLI --check non-mutating; missing/stale/extra/unknown command and no-dev errors, symlink/hardlink/non-owned checks, independent absolute roots byte-identical. Per-file atomic rename, no set transaction, no concurrent writers. [Usage and limitations](../../docs/m3-types.md).
- Final verify-types.py PASS, root PHPStan 8 and 202 PHPUnit / 743 assertions exit 0 with 1 known upstream PHP 8.6 deprecation. PHP-CS-Fixer via PHP 8.5.13 PASS. Strict M2 final PASS: 11 M1 + 12 M2 runner tests, clean runtime graphs 5/21/22/29 (dev=0), prebuilt SAPI, 7 production + 2 dev Chromium, mandatory negative and cleanup, online audits. Initial strict run rejected exact library constraint (changed to ^3.3, lock unchanged); browser cache restored locally, asynchronous JS asset count uses expect.poll with unchanged threshold >=2. Initial review FAIL; all 4 blockers and 2 recommendations addressed. Regression-first: PHP 19 failures + 1 error and tsc failure before fixes; 30 Types contract tests / 105 assertions and four generated route variants PASS after. Canonical page class in runtime registry, strict selection shapes, canonical absolute output root, uniform route exports and route overlap policy. Re-run verify-types.py and strict M2 PASS; root PHPUnit 223 tests / 779 assertions, 1 known upstream deprecation; PHPStan 8 and style PASS. Re-review PASS; commit e2c34ad.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3 — Tasks и прикладной DX

- [x] Task 9: Typed page DTO и реальные JSON contracts. (depends on 8)
  - Files: examples/tasks/src PHP DTOs, pages.php, TaskController, TaskPageRenderer as needed, PHP contract tests.
  - Replace Tasks/Index and Tasks/Show literal maps with explicit PageProps contracts, reuse TaskData where shape matches. Minimal DTO count. PageRegistry associates correct class, PageResult snapshot unchanged. Actual serialized props match generated fields, errors/csrf handled at adapter boundary. Validate safe integers and explicit conversions as needed; preserve wire shapes unless documented. No generic reflection serializer.
  - Logging: none.
  - Приёмка: HTML/JSON page contracts and PHP tests pass; literal map mode still works outside typed example.

- [x] Task 10: Form/wire type и generated TS imports. (depends on 9)
  - Files: examples/tasks/src/Pages/Tasks/*.vue, generated contracts/page map, src/types.ts, form tests.
  - CreateTaskWire generated from explicit server wire declaration, distinguish form state vs strict validated CreateTaskInput. Reuse title:string contract when identical; maintain raw type/UTF-8/length validation and session flash/CSRF. Upstream useForm typed, no duplicate interface/any/assertions masking mismatch. UForm errors and retention remain. Typed page props consume generated types; resolver parity unchanged.
  - Logging: none.
  - Приёмка: vue-tsc catches required field/type change; actual browser sends expected payload, invalid title rejected server-side and correct form works.

- [x] Task 11: Typed route use in real UI. (depends on 9, 7)
  - Files: Vue pages, generated routes, TaskController only for redundant URL props if justified, browser tests.
  - Use generated helper for task links and form action in supported root-relative scenario. Keep PHP UrlGenerator for redirects and request-dependent URLs; remove redundant url/action/backUrl props only intentionally with contract tests. No hand-coded /tasks paths in app navigation or second Vue Router; actual ULink/useForm use generated URLs and native Inertia behaviour. Verify direct URLs, history, stale version, CSRF, redirects.
  - Logging: none.
  - Приёмка: generated helper actually used, PHP/TS parity and production/dev browser green; typed rename produces frontend error until intended caller fixed.

- [x] Task 12: Change-driven contract tests and DX evidence. (depends on 10, 11)
  - Files: tests/Contract/Types/, temporary fixture mutations, M3 evidence.
  - Disposable copies: add required PHP field, rename route, type change, remove field, nullable vs optional, wrong serialized shape. First --check fails with stale files, generate succeeds; real TS typecheck fails for affected callers where semantically expected (adding required prop alone does not break readers; use typed producer/form initializer fixture). Fix temporary caller and pass. Build SFC before vue-tsc on clean checkout, assert actual diagnostic code/symbol/file and preserve unaffected controls. Verify diagnostics target intended symbol, not missing dependencies. Separate PHP contract/TS compile/runtime parity gates. Count manual edits and generated files separately (full comparison M4); preserve baseline.
  - Logging: none.
  - Приёмка: reproducible proof of no manual TS duplication for typed Tasks, no production secrets.

## Evidence checkpoint 9–12 (30.11.2026)

- Real IndexProps/ShowProps implement PageProps, TaskData reused, actual PageRegistry/TaskController/TaskPageRenderer/JSON contract. Index props tasks/errors/csrf; Show task/errors. Explicit toArray and serializer JS-safe integer boundary. Literal map remains tested separately.
- Intentional wire change: remove tasks[].url, action, backUrl from PHP; all 3 UI navigation sites use generated route(), server redirect unchanged. Two actual Vue SFCs use generated PageMap; useForm<FormState> derives mutable fields from CreateTaskWire. Removed manual src/types.ts. Existing raw validation, session flash and CSRF unchanged.
- Manual application changes: 8 files (2 new DTOs, controller, registry, export selection, 2 Vue pages, removed manual TS interface); 2 of 3 generated artifacts changed, routes.ts unchanged. No dependency or lock updates. No new runtime package/logging.
- Actual controller/adapter JSON emitted as TS literal with satisfies PageMap, fixture session only, CSRF replaced with fixture marker. SAPI/prebuilt assert exact index/show shapes. Chromium verifies exact real POST payload, generated hrefs, back link, history, validation, XSS, stale version, CSRF and isolation.
- tooling/types-mutations.py in verify-types.py: disposable real PHP required field, route rename, scalar type and removed field -> non-mutating --check stale -> generate -> intended real Vue caller TS diagnostic -> caller repair passes; nullable/optional rejected before writes; serializer-only mismatch leaves --check green but actual JSON literal fails TS2353, repair passes. Baseline restored byte-identically after each mutation; unaffected fixture controls retained. Multiline diagnostic parser preserves actual filename/code/symbol.
- verify-types.py PASS with mutations, strict M2 PASS (7 production + 2 dev Chromium, mandatory negative, clean consumer graphs, SAPI/prebuilt, audits, lock hashes). Root PHPUnit 225 / 788 assertions (1 known upstream PHP 8.6 deprecation), PHPStan 8, PHP-CS-Fixer via 8.5, git diff --check PASS. Review WARN without blockers; commit 50255ca. Compile-time mutation limitation recorded for M4.

<!-- Commit checkpoint: tasks 9-12 -->

### Фаза 4 — Независимые installs, полный gate и приёмка

- [x] Task 13: Dev/runtime isolation and dependency graphs. (depends on 8, 12)
  - Files: root/dev and example manifests/locks as needed, tooling/verify-m1.py, tooling/verify-m2.py, tests/Fixtures/Distribution/.
  - Preserve exact Core/HTTP/Frontend/Tasks runtime graphs 5/21/22/29 and dev=0, new dev graph exact and justified. Final consolidation of graph/copy/analysis changes already introduced with Task 5–8/9 (not deferred until now). Split lock packages vs packages-dev, compare both independent installs to their own expected name/version graphs, validate/audit dev and runtime separately; metadata-only lock changes allowed for newly required dev package, existing runtime versions unchanged. Build tool absent in all --no-dev installs (class reflection/installed graph, no root vendor fallback), prebuilt generated JS assets sufficient. No generator/Spatie imports in production packages; expand architecture guard only for new real dev code. Full PHP suite/lint/PHPStan/style includes owned dev code. Preserve historical M0/M1/M2 evidence and previous runtime lock versions. M2 gate uses separate disposable dev build and --no-dev runtime installs, or preserves existing no-dev + committed generated TS build where valid. No copying dev vendor into prebuilt consumer. Preserve all old browser scenario assertions, even if intentional URL props changes require updated expected shape; document these changes. Runtime bootstrap and nested DTO PHP paths copied explicitly, no dev artifacts.
  - Logging: none.
  - Приёмка: frozen installs, validate/platform/audit and graph checks PASS; no generator in production; shared runtime versions unchanged.

- [x] Task 14: Complete M3 strict gate. (depends on 13)
  - Files: tooling/verify-m3.py, tooling/test-verify-m3.py as needed; reuse M1/M2 functions, no duplicate runner.
  - One documented command: strict M2 regression, isolated dev install, generator --check BEFORE any regeneration, independent fresh output compare, PHP/TS checks and serialization/route parity, Task 12 mutation tests, production build → vue-tsc and actual Chromium/HMR, prebuilt-only execution, audits, lock/artifact hashes. Reuse actual M2 browser suite rather than rerunning unchanged identical scenarios solely for counting; exact mandatory scenario reports and no skipped controls. Preserve frozen builds and runtime isolation, no skipping previous tests. Negative controls: stale generated output, unsupported type/route, PHP vs TS parity mismatch, missing required browser/typecheck test, production generator leak. Assert intended failures; no fake PASS, no changes to source locks/generated files, no secrets. Reuse bounded owned_group/timeout/cancellation and temporary workspaces.
  - Logging: none.
  - Приёмка: full clean gate exit 0; each intentionally broken temporary fixture exits nonzero for expected reason; unchanged source hashes.

- [x] Task 15: Документация рабочего API и ограничений. (depends on 14)
  - Files: README.md, docs/m3-runtime.md if needed, examples/tasks/README.md, architecture.md, developer-experience.md, implementation-plan.md, AGENTS.md, .ai-factory/DESCRIPTION.md/ROADMAP.md, ADR 0005.
  - Actual generation/check commands, supported type matrix, form/wire/validated DTO, route subset/unsupported constraints, typed vs literal pages, generated file policy, dev-only setup, PHP 8.6 runtime / ^8.5 baseline, prebuilt production. No arbitrary PHP inference, automatic validation/auth, full Inertia, SSR or DB readiness. Synchronize canonical statuses only by evidence; preserve M0–M2 history.
  - Logging: none.
  - Приёмка: commands/links/examples verified, limitations and clean install match code, M4 not started.

- [x] Task 16: Подготовка финальной приёмки M3. (depends on 14, 15)
  - Files: this plan/evidence, canonical docs after agreed closure.
  - Repeat clean gate independently, inspect diff vs M2 final commit, runtime/API/security boundaries, no logging, no unplanned deps, no duplicated contracts/route registries, no hidden skips. Record date, versions, commands, actual counts, graphs, audits, hashes, deviations and limitations. Task 16 completion ≠ milestone closure: separate final review/fix/re-review, strict verify and agreed commit required; M4 separate plan.
  - Logging: none.
  - Приёмка: Tasks 1–16 implemented with evidence, mandatory checks PASS; ready for review/strict verify/commit.

## Evidence checkpoint 13–16 (30.11.2026)

- Runtime lock name/version baseline from M2 final afbf7a0; dev graph baseline from M3 checkpoint 50255ca. Exact graphs in tests/Fixtures/Distribution/m3-graphs.json. Core/HTTP/Frontend/Tasks 5/21/22/29 runtime packages, dev=0; root harness 97 dev; Tasks standalone 18 dev + 29 runtime = 47. 14 additions to root and 18 to standalone dev graph over M2, no prior version changes. All existing composer/bun locks and generated TS unchanged at Tasks 13–16.
- tooling/verify-m1.py checks actual no-dev autoload and Composer InstalledVersions for framework-types and Spatie in every runtime install. Existing M2 prebuilt allowlist carries runtime PHP, no-dev vendor and compiled public assets; no dev toolchain. Core/HTTP/Routing/Session unchanged from M2; Frontend runtime change only canonical PageRegistry class name (previous checkpoint). No new runtime dependency, framework logging or production deployment claim.
- tooling/verify-m3.py orchestrates existing verify-types and strict M2 (including strict M1), no duplicate browser suite. Frozen lock graphs, source artifact hashes checked before/after; two independent dev installs check committed TS before regeneration and fresh generation equality. Negative CLI unsupported route, existing unsupported types/stale/missing/extra, semantic PHP/TS route mismatch with valid TS, excluded mandatory typecheck source, actual dev autoload leak, frozen graph and artifact drift controls. Existing mandatory browser report and failed assertion/cleanup controls retained.
- First full command and independent repeat: PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin python3 -B tooling/verify-m3.py; both exit 0 (30.11.2026). macOS arm64, PHP 8.6.0, PHP-CS-Fixer via PHP 8.5.13, Composer 2.11.1, Bun 1.4.5, Python 3.15.2; Spatie 3.3.1, PHP platform 8.5.0. PHPUnit 225 / 788 assertions (known upstream spl_object_hash deprecation), PHPStan 8, style, lint, 11 M1 + 12 M2 + 6 M3 runner tests, 7 production + 2 dev Chromium, PHP SAPI/prebuilt, frozen install/platform/online audits, lock/artifact equality. PHP/TS oracle 5 accepted / 32 rejected, four route variants, actual JSON and mutation suite. No skipped required gate.
- README, Tasks README, docs/m3-types.md, DX, ADR and canonical status synchronized. Compile-time mutation repair is not business-feature completion; unsupported nullable/optional/etc remain fail-closed. PHP-FPM/Nginx, full Inertia, SSR/DB/auth not claimed. Source hashes (SHA256):
  - composer.lock: d95b9ce5d056712c816022429a920c8926b980a2eaa6ed019e53ef9fa990912b
  - tests/Fixtures/Distribution/core-only/composer.lock: e6f4b8d27e1518678199b29dc55f02d6d1e098c22e99dc25fb8d0d3b6ab6ecae
  - examples/minimal-http/composer.lock: 7e2b3a8740360dbb8d1a463f29192882b5cccb1a8790dc8b469317737797c62b
  - tests/Fixtures/Distribution/frontend-only/composer.lock: 9dc62394bd45be0b414abbed3402ee47421767583d788a7a34c50c92f722ab2e
  - examples/tasks/composer.lock: ed6316f68b7d4e9309bb268322de1d9724b8ae4913c87d1acaff7c5e77377c6f
  - examples/tasks/bun.lock: 90ab323b1e63c21e02989fa6a2e71416947985d87fd5197ee5903b223b08e1eb
  - examples/tasks/src/generated/contracts.ts: 4084e5c36775c5a85d06a392dbc74725edef2b5c0728964e5ea3f595dafc6452
  - examples/tasks/src/generated/pages.ts: e120c18488ddea77ffea17bc3e88e9cd594f30c29f28ea8d09160309e3b94324
  - examples/tasks/src/generated/routes.ts: f0ebb56a6043825aa91ee0ee9c7f253fe5a28a5fe2975b8364fa4565099a1ae4
  - tests/Fixtures/Distribution/m3-graphs.json: 5f3b6f2e9e5667c84625d702c3e60fe766178a0cd13d8b474cec19daf7f7b091

## Final acceptance (30.11.2026)

- Final review WARN: zero code blockers, one trailing whitespace finding fixed; no runtime changes. Initial final strict verify attempts blocked by Packagist API timeout (Composer audit exit 100, curl error 28); no offline mode or audit bypass.
- After network recovery, standalone composer audit --locked --no-interaction exit 0, no security vulnerability advisories found. Final full strict M3 command above exit 0, execution completed 30.11.2026. All ten recorded source SHA256 match; git diff --check PASS. Third successful full gate including the two implementation runs.
- User approved closure and local commit. M3 complete 16/16. M4 not started. Known upstream PHP 8.6 deprecation and documented supported-profile/deployment limits remain.

<!-- Commit checkpoint: tasks 13-16 -->

## Критерии завершения M3

- PHP declarations canonical for typed pages/wire/routes; build tool does not instantiate runtime or need DB/secrets; literal pages supported without claiming generated types.
- Supported DTO/enum/wire types and serialization verified; unsupported fails explicitly; no any fallbacks, hidden data leakage, false nullable/optional contracts.
- Named routes checked against PHP UrlGenerator plus matcher/argument resolver for supported subset; actual Vue uses generated contracts. Rename/type/remove field caught on affected callers after regeneration; added required field caught on typed producer/form initializer where applicable, not promised for every read-only consumer.
- Generator/check deterministic, stale/missing/unsafe output fails, no partial invalid files or runtime codegen; prebuilt assets usable without dev tooling.
- M2 full HTTP/session/CSRF/browser regression green, independent runtime graphs and locks stable, PHPStan8/style, PHP/TS tests/audits, no logging. Clean M3 gate and negative controls PASS.
- Docs and evidence consistent; final review/strict verify and agreed commit before M3 closed. M4 remains out of scope.
