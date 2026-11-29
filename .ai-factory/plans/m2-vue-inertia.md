# План реализации: M2 — Vue / Nuxt UI, Inertia и первая форма

Branch: master
Created: 2026-11-29
Baseline: 1280469 (M1 strict verify PASS)

## Original Request

давай составим aif-plan

## Settings

- Mode: full; Testing: yes; Docs: yes; Logging: none для каждой задачи.
- PHP ^8.5, PHPStan level 8, PHP-CS-Fixer с concat_space one. Native Symfony/PHP-DI; версии M1 не обновлять без доказанного конфликта.
- Git: master, без новой ветки/worktree/remote/push. Каждый checkpoint: implement → review → fix → повторный review → согласованный commit. В конце strict verify.
- Использовать явно @.ai-factory/plans/m2-vue-inertia.md (старые планы сохранены).
- Только локальная разработка, реальные tests и отдельные временные копии. Не менять глобальные пакеты, другие проекты или инфраструктуру. Bun — первый кандидат для frontend install/scripts, Node — fallback при доказанной несовместимости. Точные compatible stable версии фиксируются в Task 1.
- Никакого встроенного runtime logging, временных debug logs, logger/LogModule/LOG_LEVEL/Monolog direct dep. Исключения, результаты тестов и CLI output допустимы.

## Roadmap Linkage

Milestone: "M2 — сквозная Vue/Nuxt UI страница и форма."
Rationale: доказать PHP-first вертикальный срез на работающем M1, сохранив модульность и upstream client. Scope: implementation-plan.md §5, architecture.md §§6–9, developer-experience.md §§2,5,6, components-research.md §§6,8–9, docs/m1-runtime.md и ADR 0001–0003.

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


## Актуальные решения и границы M2

Active Summary выше исторический (M0); выбор DI/HTTP уже завершён. Используем evidence M1: 151 PHPUnit tests/470 assertions, 9 runner tests, 21 real SAPI requests, независимые Core-only/HTTP graphs 5/21, dev=0. M2 не переоткрывает M0/M1.

Результат M2: локальный однопользовательский task manager на PHP + Vue + Nuxt UI + Inertia 3. Named GET /tasks, GET /tasks/{id}, POST /tasks; список/карточка, создание, ошибки формы, независимые сессии. Завершение задачи, PostgreSQL и оценка полного CRUD DX — M4. Вне M2: auth/ownership, ORM, DB, Console, Queue, SSR, generated TS routes/contracts, partial/deferred/once/merge props, realtime, самостоятельный SPA-протокол, production deployment. TypeScript в example проверяет вручную объявленные ограниченные wire/props types, это не M3. Ссылки и action URL передаются из единственного PHP UrlGenerator, не дублировать paths в Vue. Поддерживаемый профиль Inertia фиксируется по реальному client и upstream tests.

Предлагаемая минимальная структура (имена уточнить по evidence первого checkpoint):
- packages/frontend — opt-in PHP package: PageResult/Page::render, frozen PageRegistry, контролируемая сериализация, Inertia response, Vite assets. Зависит от Core/HTTP/Routing, не наоборот; собственный Composer manifest. Frontend JS только в example, отдельный npm-пакет не создавать до повторного потребителя.
- packages/session — opt-in session lifecycle + CSRF на HttpFoundation/Security CSRF; storage выбирается после SAPI spike. Без auth или собственной криптографии. Явная композиция session boundary вокруг подготовленного HTTP Response через HttpEntrypoint; CSRF остаётся обычным route/global middleware. Не auto-discovery.
- Validation: Symfony Validator напрямую для первого прикладного сценария; отдельный ValidationModule/package только если spike выявит повторно используемый нейтральный input mapping/error contract с реальной пользой. Не проектировать универсальный DSL. Нейтральные ошибки field path/messages, строгий raw → validate → DTO mapping, session adapter и JSON 422 различны.
- examples/tasks — отдельный Composer + JS consumer, public/index.php, bootstrap.php, routes.php, pages.php (одна явная декларация), resources/js, vite.config.ts, src. Session-backed demo store и DTO прикладные. Minimal HTTP не превращать во frontend проект.
- research/spikes/m2 — изолированные probe artifacts с locks и воспроизводимыми командами, отдельное M2 evidence. M0/M1 snapshots не переписывать.

M1 seam: HttpKernelFactory создаёт один native HttpKernel и EventDispatcher; RoutingModule регистрирует sealed HttpKernel, kernel alias, RouteRegistry и UrlGenerator; HttpEntrypoint готовит/отправляет Response один раз. Для PageResult добавить один явный optional result resolver на native kernel.view, предпочтительно class-string neutral interface с resolve(Request, mixed): ?Response, lazy DI resolution только для non-Response результата. RoutingModule получает выбор явно при composition, FrontendModule предоставляет реализацию; HTTP/Routing не импортируют Frontend/Session. Не ослаблять overridable:false; не открывать arbitrary dispatcher/service locator API; не добавлять второй matcher/kernel или универсальную сериализацию. Без resolver неизвестный result сохраняет M1 safe 500, обычный Response не проходит через resolver. Frontend без session допустим для read-only страниц; session/CSRF для cookie-backed mutations обязательны.

Протокол/безопасность: pinned Inertia 3 client/upstream; initial HTML содержит безопасный page JSON script, Inertia JSON согласован по обязательным полям/headers. Redirects и mismatch по upstream, mutation не повторяется. Props явно экспортируемы, неизвестная страница/тип → safe 500. Vary сохраняет существующие значения, персональные страницы/CSRF не кешируются публично. Session storage вне public, random IDs/CSRF upstream, HttpOnly/SameSite и Secure на HTTPS; только Response headers/cookies, не native header()/setcookie()/output. Session открывается до CSRF/handler и сохраняется/закрывается до send, в том числе при исключениях. Проверять отдельно реальные POST → GET, error flash target, expiry/reset и две cookie jars. Не заявлять, что это законченный auth/security module.

### Правила приёмки

- Первым checkpoint проверяем текущие официальные docs/source/tests: Inertia v3, upstream Vue client, независимые PHP adapters, Nuxt UI standalone Vue/Vite, Vite backend integration, Symfony session/CSRF/Validator. Если adapter требует FrameworkBundle/Laravel, не подходит; сравнить простой самостоятельный adapter vs готовый по LOC/обязанностям, не форкать вслепую. Если объём собственного протокола неоправдан, остановиться и согласовать сужение. Не изобретать клиентскую навигацию.
- Прямые runtime dependencies по реальным imports; latest compatible stable и lockfiles, no prerelease/platform bypass/audit suppression. Корневой Composer остаётся dev harness. M1 core-only и minimal-http потребители остаются физически независимыми: не добавлять Frontend/Session/Validator или JS deps туда. При появлении новых packages расширять архитектурный allowlist, source copy/layout и root harness checks в том же checkpoint, а не ждать Task 17. Не ослаблять прежние guard tests и exact consumer graphs; весь актуальный PHP suite должен оставаться доступным runner.
- Реальные frontend tests обязательны: browser (предпочтительно Playwright Chromium, dev-only, проектный install/cache), PHP cli-server + production assets, отдельная dev/HMR проверка. Если браузер/registry недоступны, это блокер, не заменять browser tests jsdom. Не использовать реальные данные, cookies и секреты.
- Task IDs/dependencies неизменны после согласования; конкретные versions, decisions, commands, exit codes, hashes, deviations и tested vs open фиксировать в evidence соответствующего checkpoint. Никаких отметок выполнено заранее.

## Commit Plan

- Tasks 1–4: research: validate Inertia Vue and session integration
- Tasks 5–8: feat: add optional frontend page rendering and asset resolution
- Tasks 9–12: feat: add session CSRF and task form lifecycle
- Tasks 13–16: feat: integrate Vue task pages and browser contracts
- Tasks 17–20: test: verify frontend modularity and document M2

## Tasks

### Фаза 1 — Frontend/session spike и выбор совместимого профиля

- [x] Task 1: Зафиксировать протокол, версии и серверный adapter decision.
  - Files: research/spikes/m2/README.md, реальные isolated Composer/npm manifests/locks по мере probes; ADR 0004 только после подтверждения решения.
  - Сверить https://inertiajs.com/docs/v3/core-concepts/the-protocol, https://inertiajs.com/docs/v3/installation/server-side-setup, upstream inertiajs/inertia и inertia-laravel tests, независимые PHP adapters (включая ранее рассмотренные Symfony bundles). Проверить реальные dependency graphs и лицензию, необходимость Laravel/FrameworkBundle, native Request/Response и explicit renderer integration. Таблица capabilities: initial page object, version, X-Inertia/Vary, redirect control/409, flash/errors, prefetch/history, unsupported extensions; обязательные поля/headers из pinned protocol, отличия v2/v3.
  - Выбрать latest compatible stable @inertiajs/vue3 (v3), vue, @nuxt/ui, vite, @vitejs/plugin-vue, TypeScript, vue-tsc и test runner; peer deps, Bun/Node engine, PHP adapter/Validator/Security CSRF. Зафиксировать точные версии и source links, semver/locks; не обновлять M1 deps за компанию.
  - Проверить также официальный guide Building an Adapter, https://inertiajs.com/docs/v3/core-concepts/the-protocol и https://inertiajs.com/docs/v3/the-basics/redirects. Различать обычный 303, 409 + X-Inertia-Location (полная загрузка), 409 + X-Inertia-Redirect (новый GET visit при fragment redirect). Последний и external redirects не обязательны для tasks example: поддерживать только если нужны pinned client/сценарию, иначе явно вне subset. Проверить обязательные базовые поля и пустые JSON objects, не переносить v2 semantics. Версию клиента/adapter закрепить после проверки registry, а не по версии документации.
  - Logging: none.
  - Приёмка: проверяемый профиль протокола и критерии выбора adapter; dry-run сам по себе не доказательство; решение финализируется Task 4 после runtime.

- [x] Task 2: Standalone Vue/Vite/Nuxt UI spike. (depends on 1)
  - Files: research/spikes/m2/frontend/{package.json,lockfile,vite.config.ts,src/,tsconfig*,test config}.
  - Реальный clean install с выбранным package manager; Vue plugin, ui({ router: 'inertia' }) по текущей официальной документации, CSS/Tailwind, UApp, page resolver и ULink/UForm/UFormField/UInput/UButton. Официальный @inertiajs/vue3 client, no Vue Router for server routes, no Nuxt/Nitro backend. Vite backend integration: dev entrypoint/@vite/client, explicit loopback origin/CORS/HMR, production manifest imports/CSS, no Laravel-specific plugin.
  - Spike shell PHP/fixture только для проверки integration. Build, typecheck, browser smoke initial render/dev HMR/production bundle loading; реальные network and browser evidence. Проверить Bun как основной, Node только при конкретном blocker, один lockfile; без глобальных установок.
  - По https://ui.nuxt.com/docs/getting-started/installation/vue: проверить @nuxt/ui/vue-plugin вместе с Inertia plugin, root UApp, Tailwind CSS, auto-imports.d.ts/components.d.ts и aliases #build/ui в tsconfig. На чистом checkout сначала Vite build (генерирует декларации), затем vue-tsc; не запускать их параллельно. Browser executable установить в disposable/project cache, фиксировать версию browser runner и runtime, проверить cold build без generated declarations.
  - Logging: none.
  - Приёмка: реальные rendered Nuxt UI components, CSS, Link/Form работают с Inertia client, build+manifest, typecheck; рабочая конфигурация без второго router/backend.

- [x] Task 3: Session/CSRF и validation spike через M1 SAPI boundary. (depends on 1)
  - Files: research/spikes/m2/session/ isolated Composer fixture + contract tests + real cli-server probe.
  - Проверить HttpFoundation Session storage и Symfony Security CSRF без FrameworkBundle. Если NativeSessionStorage: доказать управление session id из Request cookie, строгую проверку/генерацию/rotation upstream, отсутствие прямых SAPI headers (cookie emission/cache limiter), сохранение/закрытие session и восстановление request-specific native state. Не обходить защитный SAPI buffer/headers M1. Если native вариант не удовлетворяет контракту, исследовать готовый storage; mock-only storage не выдавать за production choice.
  - Проверить реальную границу RequestStack: M1 global/route middleware выполняются вне native kernel, stack там пуст. SessionTokenStorage/CSRF manager не должны полагаться на RequestStack::getSession() до kernel; использовать upstream storage, явно связанный с Session текущего Request, без push/pop поддельного stack и без singleton session. Если штатный storage требует другого API, доказать решение в spike; не обходить проверку token. Для native PHP session проверить strict-mode с выбранным handler, session.use_cookies/cache_limiter, отсутствие SID в URL, не доверять произвольным session IDs и не полагаться на недетерминированный GC как expiry contract. Сохранить только безопасные cookie attributes в Response.
  - Stateful CSRF token выдача/проверка из согласованного header/form field, missing/wrong/stale token → 403 без mutation, expiration/reset, separate cookie jars, cookie policy Secure/HttpOnly/SameSite, storage вне public. Ошибки storage/cleanup → safe 500; без собственного token generator/crypto. Отдельно Symfony Validator: raw title missing/null/array/number/empty/too long/valid UTF-8, strict string, нейтральные violations, DTO только после success. JSON API 422 vs Inertia errors.
  - Logging: none.
  - Приёмка: реальные POST/GET, CSRF/сессии/headers и cleanup доказаны; принят конкретный минимальный storage/cookie/input contract, no M1 regression.

- [x] Task 4: Сквозной protocol spike и ADR checkpoint. (depends on 2, 3)
  - Files: research/spikes/m2/ contract/browser fixtures, docs/adr/0004-frontend-protocol.md (предварительное имя), evidence; architecture.md если решение уточняет boundary.
  - Использовать реальный pinned Inertia client, минимальный PHP page response, safe JSON script, navigation между двумя pages, redirect/303, validation POST→GET (session flash, entered values), mismatch/409/control по upstream, invalid non-Inertia response, back/forward. Проверить XSS payload, response caching, assets and session policy в связке; сравнить standalone adapter с готовым кандидатом на том же контракте. Записать объём собственного кода и причины выбора; не включать spike в production packages автоматически.
  - Определить exact supported/unsupported protocol matrix и минимальный production API, конкретный session storage, validator approach и Vite integration. Если обязательный сценарий не проходит или требуется собственный SPA client/большой адаптер — BLOCK, не переходить к Task 5.
  - ADR должен содержать один подтверждённый trace порядка host validation / Session start / CSRF / version check / matching / PageResult / serialization / Response::prepare / SAPI guard / flash commit / save / send. Не потреблять ошибки при HEAD, prefetch, version mismatch или неуспешной подготовке страницы; определить место peek/consume по фактическому итоговому Response, не угадывать по одному Request header. Проверить POST с устаревшей версией: ровно одна mutation и последующий GET/mismatch, без повторного POST. Согласовать минимальный API результата, page map/list policy и способ explicit binding до Task 5.
  - Logging: none.
  - Приёмка: воспроизводимые probes и browser evidence, versions/locks, ADR и ясный supported subset; M1 fixtures unchanged. Review/fix/commit.

**Progress 2026-11-29:** Tasks 1–2 выполнены, Task 3 partial (real M1 SAPI smoke PASS), Task 4 open. Evidence: [research/spikes/m2/README.md](../../research/spikes/m2/README.md). TypeScript 7 несовместим с vue-tsc, принят 6.0.3. Adapter decision остаётся open до Task 4. Первый checkpoint не закрыт; commit не выполнялся. M1 root tests/analyse/style PASS.

**Review fixes 2026-11-29:** HEAD/prefetch и заменённые responses больше не потребляют flash; SAPI regression fail before / PASS after. Реальный payload UForm, Location 303 и негативный POST fixture проверены. Изолированный PHPStan level 8 PASS; same-process native state, HTTPS cookie, storage failure и cleanup PASS. Adapter candidate pinned 0.5.1, graph сокращён с 16 до 7 packages, frozen clean installs PASS. Remaining Task 3: typed DTO mapping; Task 4: реальная сквозная интеграция, protocol mismatch после POST, XSS/history/ADR. См. research/spikes/m2/README.md. Review fixes не означают завершения checkpoint.

**Review fix 2026-11-29 (HTTP lifecycle):** реальный SAPI regression POST invalid → GET prepare-fail → GET tasks сначала падал: flash и session mutation сохранялись до prepare(). Добавлена одна opt-in внешняя граница `HttpEntrypoint::handle/serve(..., aroundPreparedResponse: Closure)`: host validation до boundary, обычный pipeline + единственный prepare внутри next, SAPI guard до возврата в boundary при serve, далее flash consume/save, final SAPI guard/send. Обязателен тот же Request, один next и тот же prepared Response без изменения status/body; headers допустимы. Session fixture теперь подключается через boundary. Проверены prepare failure и запрещённый SAPI output (safe 500 без cookie, сохранение прежних flash/tasks), HEAD и exact-once prepare. HTTP package source изменён минимально и совместимо; существующие consumer fixtures/manifests/locks сохранены. Повторный strict verify M1 PASS (155 tests / 489 assertions), M2 session/PHPStan PASS. Выбор полноценного SessionModule и окончательный ADR ещё Task 4/9; typed DTO остаётся Task 3.

**Review fix 2026-11-29 (request transport):** SessionProbe snapshots исходные method, prefetch и Secure policy до next, не читает изменяемые downstream transport metadata при финализации. Real HttpEntrypoint regression HEAD→GET, Purpose/Sec-Purpose removal и HTTPS→HTTP: fail before / PASS after; следующий GET consumes flash once. Same-process/SAPI/PHPStan PASS. Без дополнительных изменений HTTP package.

**Повторное review 2026-11-29: PASS.** Strict M1 verify, M2 session/state, PHPStan, frontend production/dev/HMR, clean session/adapter installs и lock stability подтверждены. По согласованию фиксируем промежуточный набор Tasks 1–2 и частичной Task 3 с HTTP lifecycle seam; это не завершение checkpoint Tasks 1–4. DTO mapping, протокольная интеграция и ADR остаются открытыми.

**Checkpoint 1 implementation 2026-11-29:** Tasks 1–4 выполнены, review pending. TaskInput readonly DTO только после Validator; StackProbe подтверждает actual RequestStack global/route empty, native handler current request/session. Integrated clean M1 SAPI/Chromium protocol probe: thin и php-forge/inertia 0.5.1 оба 5/5; same-version validation preserves input, history, CSRF, XSS, stale POST exactly one mutation → GET 409 → reload, invalid POST flash survives mismatch, HEAD/prefetch, non-Inertia httpException. Thin выбран: 35 LOC vs 38 bridge + shared 42 LOC, без candidate dependency. ADR 0004: docs/adr/0004-frontend-protocol.md. Task 5 только после review/fix/commit этого checkpoint. Production packages ещё не создавались.

**Review fixes (negotiation/retry):** общая ValidationRequest использует Symfony AcceptHeader с q>0 и предпочтением явно указанных JSON/HTML media types; true/1 Inertia имеет приоритет. Successful mutation очищает только старый bucket errors. SAPI regression fail before / PASS after, same-process notice preservation PASS, оба protocol suites 6/6; усилены JSON cache, 409 headers и XSS dialog assertions. ADR/evidence уточнены без изменения решения. Review pending.

**Checkpoint 1 final review: PASS.** Tasks 1–4 завершены, оба протокольных suite 6/6, session SAPI/state, PHPStan M1/M2, PHPUnit и style PASS. Повторный M1 strict verify отменён на установке Composer, production packages не изменялись; clean M2 installs из кеша PASS. Согласованный checkpoint commit. Следующий этап: Task 5.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2 — Опциональный PHP frontend adapter

- [x] Task 5: Добавить minimal result seam и package boundary. (depends on 4)
  - Files: packages/http/src/ (нейтральный result resolver contract), packages/routing/src/{RoutingModule,HttpKernelFactory}.php, packages/frontend/composer.json и реальные начальные классы, root Composer manifest/lock, tests/Contract/Http/.
  - Сначала регрессия M1: Response/JsonResponse/RedirectResponse не меняются, unknown result → safe 500, route short circuit не создаёт resolver, native kernel и один match сохранены. Единственный optional kernel.view handler, выбор resolver явно при composition, lazy DI; если resolver не зарегистрирован или возвращает null, действует штатная ошибка HttpKernel. Не давать произвольному модулю менять sealed bindings; no global dispatch registration. Скопировать structural metadata без PHP references. Проверить exception safety и отсутствие повторной нормализации.
  - Конкретный seam: один optional class-string resolver в RoutingModule, sealed HttpKernelFactory binding передаёт его в factory; listener на KernelEvents::VIEW вызывает DI get только при non-Response. Контракт в HTTP, реализация во Frontend; FrontendModule зависит от routing, обратной зависимости Module::dependencies нет. Не позволять замене sealed kernel/registry/renderer нарушить page metadata; explicit config и существующая provenance policy. Unknown/missing/invalid resolver или его исключение → safe 500. Metadata содержит только идентификатор resolver. Regression: RequestStack текущий внутри VIEW, route/global unwind получает Response, cleanup stack на exception, no resolver construction при Response/short circuit; без frontend listener не нужен. Не добавлять список универсальных result handlers/extension bus.
  - Реальный frontend manifest, PSR-4 и path repository; одновременно минимально адаптировать tooling/verify-m1.py и его tests к новому package, сохранив прежние consumer graphs. Без session/JS runtime deps в HTTP/Routing. Регистрация FrontendModule с явным dependency contract, без глобального состояния. Если принятый upstream adapter требует иной seam, ограничить изменение ADR и теми же контрактами.
  - Logging: none.
  - Приёмка: resolver opt-in, native lifecycle доказан; M1 suite и architecture guard не ослаблены, PHPStan level 8.

- [x] Task 6: PageResult, PageRegistry и exportable props. (depends on 5)
  - Files: packages/frontend/src/{Page,PageResult,PageRegistry,FrontendModule}.php и минимальный serializer, tests/Contract/Frontend/.
  - Page::render(component, props) создаёт readonly value без Request/DI; pages.php/explicit declarations, frozen registry, уникальное валидное имя/contract class. Metadata page name + props class/explicit literal mode, доступна до runtime; не создавать DTO/controllers ради declare. Registry и renderer согласованы, проверка class/name mismatch, unknown page, late mutation/references, duplicates.
  - Экспорт только разрешённых полей: explicit DTO export или явно разрешённые array props; recursive scalar/null/list/map, только документированное enum преобразование. Никаких generic object dumping/ORM/reflection/private props. Reject invalid UTF-8, recursive values, unsupported object/resource, non-finite floats и int вне безопасного JS диапазона; ограничения depth/size по необходимости зафиксировать. Даты/decimal/bigint и полноценный DTO type generation — M3, не молчаливо преобразовывать. Reserved protocol props errors/CSRF не разрешать перезаписывать.
  - Явно определить JSON wire shape: props и errors — objects даже пустые, коллекция tasks — array даже пустая; PHP [] сам по себе неоднозначен, renderer знает форму map/list из контракта, не использовать JSON_FORCE_OBJECT глобально. Числовые ключи/sparse arrays и nested values либо однозначно нормализуются по заявленному типу, либо rejected. Разрешить только явное DTO export, рекурсивно валидировать результат export; глубина и лимит рекурсии обязательны. Проверить идентичные initial HTML/JSON page object и отсутствие передачи raw DTO/Session/Container. Связь PageRegistry↔Vue resolver проверяется в build/contract Task 13, без второго PHP registry.
  - Logging: none.
  - Приёмка: no runtime I/O during declare, same registry for runtime/metadata, unknown page → safe 500; serialization positive/negative/XSS regressions.

- [x] Task 7: Vite assets resolver и HTML root. (depends on 4, 6)
  - Files: packages/frontend/src/ asset resolver/template/config, tests/Fixtures/Frontend/ manifest+HTML contracts.
  - Explicit dev mode + проверенный URL, @vite/client и entrypoint, no implicit hot file/remote host trust. Production manifest path configured, entrypoint и dependency imports/CSS в документированном порядке, no missing assets fallback to dev. Reject malformed/missing manifest, cyclic graph, traversal/absolute URLs в manifest, небезопасные schemes и attribute injection; allow only public build root assets. Stable asset version from build evidence (manifest/build ID), dev policy pinned by spike; не использовать request data/секреты.
  - HTML shell minimal, root id и script according to pinned Inertia protocol; JSON encode с escaping (включая закрывающий script, кавычки/HTML/Unicode), no untrusted raw HTML, CSS/module tags безопасны. Content-Type/charset, HEAD via M1. Не строить HTML template engine или собственный Vite plugin.
  - По https://vite.dev/guide/backend-integration.html: проверить configured entry isEntry, manifest .vite/manifest.json, CSS entry и static imports с дедупликацией, modulepreload optional, dynamic imports загружает Vite; не добавлять второй обход в клиент. Проверять реальные files/realpath в build root, symlink escape, malformed encoded paths, missing dynamic chunk при build gate. Для dev выбрать один explicit origin, server.strictPort, correct asset origin и modulepreload polyfill если нужен. JSON script не HTML-entity encode; безопасный JSON_THROW_ON_ERROR + подходящие JSON_HEX flags, отдельно escape HTML attributes. Config/manifest I/O только runtime, декларации не требуют build.
  - Logging: none.
  - Приёмка: fixture contract + actual production manifest; начальный page JSON читается клиентом, missing/bad config → safe error.

- [x] Task 8: Inertia response, navigation и version/redirect control. (depends on 6, 7)
  - Files: packages/frontend/src/ renderer и минимальное protocol middleware при необходимости, tests/Contract/Frontend/, ADR.
  - Реализация pinned subset Task 4: initial HTML/JSON page object, required fields and headers, Vary append (не затирать другие), correct content type/status, private/no-store policy, normal Response untouched except explicitly applicable protocol middleware. Redirect semantics (303 after POST, required X-Inertia-Redirect/409/X-Inertia-Location по версии), same-origin named destinations, no untrusted external open redirect/host. Version mismatch для GET navigation согласно upstream, flash preservation hooks для Task 10, mutation не повторять; unsupported headers — документированный upstream-compatible safe fallback или явный отказ, не объявлять partial/deferred/once/merge support.
  - Tests: plain GET vs X-Inertia, version equal/mismatch/absent, HEAD, redirect with/without Inertia, unsupported options, invalid page/props, 404/405/500 and normal JSON not converted, Vary merge, XSS and cache. Не реализовывать client routing/history.
  - Уточнить по pinned protocol: X-Inertia: true, а не наличие произвольного header; Vary: X-Inertia на HTML и JSON, не терять existing Vary / Vary:*; non-empty server version сравнивать с absent client version как empty string. GET mismatch → 409, X-Inertia-Location и current X-Inertia-Version, без X-Inertia:true и page body; POST не отменять/replay. Проверять версию на page routes/поддерживаемых visits, не переписывать 404/405/500 и обычный JSON. Page URL из validated request (path/base/query, без session token), redirect target только server-generated same-origin; исключить //, backslash/control/unsafe schemes и непроверенный Host. Prefetch/background/partial unsupported: отключить в example и явно проверить поведение, не потреблять flash. X-Inertia-Redirect для fragment redirect не смешивать с обычным 303, вне subset если нет сценария. Поведение v3 сверить с конкретным pinned release в Task 1/4.
  - Logging: none.
  - Приёмка: PHP protocol contract tests с реальными native Request/Response, compatibility matrix, M1 clean gate; review/fix/commit.

**Checkpoint 2 implementation/fix 2026-11-29:** Tasks 5–8 реализованы, повторный review pending. Optional native kernel.view + lazy ResultResolver, sealed frontend bindings, readonly PageResult, explicit PageProps export, depth 32/nodes 10000, JS-safe integer, finite float, UTF-8, nested lists/maps; nested [] — list, props/errors — objects; enum/object export не поддерживается. Explicit local dev origin (/build, version dev), production realpath manifest + SHA-256 manifest bytes, static CSS order/dedup, dynamic assets checked. Thin renderer, GET-only version conflict, full fallback for partial/prefetch, private no-store, named GET-only 303 redirect; session-facing flash/CSRF — Task 10. Review fixes: reject POST-only/fragment destinations and malformed manifest null/object arrays, symlink escape, invalid dev origins; PHPStan fixed, missing/invalid resolver, sealed bindings, Vary append/wildcard and fallback covered. Actual pinned Vite production manifest PASS; strict M1 verify PASS (180 tests / 605 assertions, 9 runner tests, 21 SAPI requests, audits/platform checks PASS, lock hashes unchanged). No new third-party dependencies or runtime logging. Task 9 only after review/commit.

**Review fix (original transport):** HttpEntrypoint owns sealed RequestTransport, captures original Request after host/method validation before middleware; instance-local WeakMap, clone on access, leave in finally. Same original transport is used for prepare and Inertia renderer (method, headers, origin, URI). Renderer has no fallback to mutated request. Regression HEAD→GET / POST→GET remains 200, GET→HEAD stale version 409; mutated X-Inertia/version/host/HTTPS retains original conflict URL; clone isolation and cleanup on success/404/500/exception, same Request reuse. DTO test fixture moved to PSR-4 path for independent test execution. Strict M1 verify PASS, 183 tests / 646 assertions, PHPStan/style PASS. Review pending.

**Checkpoint 2 final review: PASS.** Tasks 5–8 завершены, strict M1 verify PASS (183 tests / 646 assertions), повторные PHPUnit/PHPStan/style/runner checks PASS. Новых блокеров нет. Согласованный checkpoint commit. Следующий этап: Task 9.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3 — Session, CSRF и серверная форма

- [ ] Task 9: Опциональный SessionModule и request-scoped lifecycle. (depends on 3, 5)
  - Files: packages/session/composer.json, packages/session/src/SessionModule.php, middleware/config/storage integration, root Composer manifest/lock, tests/Contract/Session/.
  - Реализовать только storage contract, подтверждённый Task 3; native HttpFoundation Session API, upstream ID generation/validation. Typed config с явными cookie name/path/lifetime, storage dir вне public, secure policy; no env discovery/global mutable request state. Session middleware создаёт session из текущего Request, доступна через Request API; не инжектировать session singleton в долгоживущий сервис. Session start до CSRF/handler, save/close после успешного Response::prepare и SAPI guard, до send, finally cleanup и release locks при exception/short circuit. Не допускать native headers/output, не менять SAPI guard; emit cookie только в Response. Ошибка сохранения не выдаёт success/redirect, не раскрывает данные.
  - Проверить missing/malformed/unknown/expired ID, новый session id, upstream rotation/reset, HttpOnly/SameSite/Secure на HTTPS, strict input cookie, два независимых clients, последовательные operations в одном процессе и через реальный SAPI. Никаких auth helpers/Redis/DB adapters без сценария. Не создавать session на неподключённом HTTP-only маршруте.
  - Решение Task 3 фиксирует точный storage adapter, expiry policy, lifetime/clock fixture и invalidation. Различать cookie expiry и server-side session expiry: тест не зависит от sleep или GC. При отказе storage исключить stale session reuse; проверять finally при downstream exception и save exception. Не утверждать transaction rollback session при 500 без доказанного контракта; выбрать явную policy и тест. Два независимых клиента и повторный запрос после ошибки не получают чужой ID/data. RequestStack активен только внутри native kernel, session middleware использует переданный Request.
  - Logging: none.
  - Приёмка: lifecycle tests + реальные cookie jars; session package опционален, M1 HTTP-only graph не меняется. При добавлении session package обновить root harness и runner allowlist/copy checks в этом же checkpoint.

- [ ] Task 10: CSRF и одноразовый error/flash lifecycle. (depends on 8, 9)
  - Files: packages/session/src/ CSRF middleware/token integration, packages/frontend/src/ session-facing bridge только при необходимости и без обязательной session dependency; tests/Contract/{Frontend,Session}/.
  - Использовать standalone Symfony Security CSRF manager/storage или проверенный upstream механизм из spike. Явно подключённая защита state-changing routes; token scoped to session/action according to decision. Issuance в приватных page props либо approved header/cookie flow; не доверять произвольным headers/props, не помещать секретный token в URL, логи, публичный кеш. Клиент отправляет token по согласованному header/form field; missing/wrong/stale/foreign session token → 403 до handler, без mutation; GET/HEAD безопасны.
  - Взять ровно один proven transport token (предпочтительно explicit header из текущих page props). Если pinned client автоматически отправляет X-XSRF-TOKEN, либо согласовать его с выбранным upstream flow, либо не использовать auto-cookie механизм; не принимать случайный client-supplied token как источник истины. Проверять duplicate/ambiguous header, malformed input, missing session; session-bound token storage без RequestStack до kernel, token generation/validation upstream. Не принимать token через query или fallback на другой способ после невалидного header.
  - Field errors/flash: session-stored, consume exactly once только целевым GET; HEAD/asset request/другой маршрут не потребляют. Version mismatch/full reload сохраняет error bag по pinned protocol; fresh GET после consume не содержит errors; history snapshot клиента не считается повторной выдачей сервером. Не смешивать ошибки валидации с CSRF/server error. Если bridge требует optional integration, явная композиция в example или узкий adapter без зависимости Frontend→Session; не вводить общий shared-props service locator.
  - Один default bag для одной формы: target named GET route, field→first message string, пустой errors={} в page object. Не реализовывать named error-bag framework API; unsupported X-Inertia-Error-Bag не меняет произвольно storage keys. Сначала peek, затем consume только при успешном page response целевого GET после version/protocol decision; при serialization/handler failure, 409, HEAD, prefetch и чужом route bag остаётся. Сохранить результат до send; не обещать доставку ровно один раз при сетевом обрыве, гарантия — однократное server-side потребление в поддерживаемом sequential flow. History encryption, защита от stale snapshots после logout и конкурирующие tabs вне M2; session reset не очищает уже загруженную историю браузера.
  - Logging: none.
  - Приёмка: real POST/GET, две cookie jars, rotation/expiry, no leakage, error bag one-time и mismatch preservation.

- [ ] Task 11: Demo task store и input validation. (depends on 9, 10)
  - Files: examples/tasks/{composer.json,composer.lock,src/TaskData.php,src/CreateTaskInput.php,src/TaskStore.php}, validator integration и tests/Integration/Tasks/.
  - Store только прикладной: session-backed list/detail/create, stable positive integer IDs внутри сессии, title string, completed=false. Не универсальный repository API, no DB/ORM. Проверка raw input до typed DTO: поддерживаемый form encoding/JSON payload из реального client, missing/null/array/number/empty/whitespace/too long/invalid UTF-8/valid Unicode, strict string, neutral errors; unknown fields ignore/reject явно, CSRF/transport fields отдельно. Symfony Validator напрямую, не изобретать Rule DSL; ValidationModule только при доказанной пользе Task 4 и explicit decision. Safe JSON API 422 отдельный contract fixture, не page POST.
  - До тестов создать working consumer manifest/lock, PSR-4 autoload и dev test autoload strategy (без зависимости от случайного порядка двух vendor/autoload.php). Root harness должен явно разрешать Example/Tasks classes и Symfony Validator для анализируемых tests; consumer mirror не подменять root vendor. Зафиксировать title trim/length=200 Unicode characters согласно принятой политике, exact raw body shape и accepted content types; malformed JSON/unsupported content type → safe 400/415, валидный JSON с невалидным field → validation bag или JSON 422 по endpoint contract. Не использовать form/query merge, numeric coercion или implicit getPayload conversion до проверки. Не хранить raw input, session ID/CSRF token или DTO object в demo state: только нужные scalar/array values.
  - Проверить mutation только после success validation + CSRF; отсутствие задачи → 404; session reset/expiry удаляет demo state, между clients state не разделяется. Не добавлять complete/edit/delete, auth или persistence из M4.
  - Logging: none.
  - Приёмка: unit/integration store+validator tests, no mass assignment/TypeError as validation.

- [ ] Task 12: Серверное приложение examples/tasks. (depends on 6, 8, 10, 11)
  - Files: examples/tasks/{composer.json,composer.lock,bootstrap.php,routes.php,pages.php,public/index.php,src/}, tests/Integration/Tasks/.
  - Явная композиция HttpModule, RoutingModule, FrontendModule, SessionModule, demo app module при необходимости; middleware order Session → CSRF → handler, explicit result resolver. GET /tasks name tasks.index, GET /tasks/{id} name tasks.show, POST /tasks name tasks.store. PageResult Tasks/Index и Tasks/Show, explicit props DTO/array, links/action URL из M1 UrlGenerator, никаких manually duplicated PHP/TS route paths. POST valid → 303 named destination; invalid → store field errors, 303 целевой GET, entered values сохраняет upstream client в Task 14. CSRF failure → 403; unknown id → 404; thrown exception → safe 500.
  - В bootstrap сделать один явный порядок session start → protocol/version handling (если нужен pre-match hook, доказать в ADR) → match → route CSRF → handler/VIEW → protocol/flash decision → session save/close → prepare/send; никакого second RequestStack. Сохранить HTTP-only API: generic HttpException M1 не маппится автоматически в произвольный статус, поэтому missing task возвращает явный native Response 404 (Response|PageResult), CSRF short-circuit возвращает native Response 403. Не вводить новый global exception mapping. Named redirects relative/same-origin.
  - Реальный PHP entrypoint через HttpEntrypoint::serve, public-only document root; negative test routes только fixtures. Сессии сохраняются перед redirect; проверка distinct HTTP requests, raw HEAD, invalid method/host, normal JSON response. README предварительные команды.
  - Logging: none.
  - Приёмка: Composer clean install server consumer и PHP integration/SAPI contracts, stable page registry/metadata. Для server-only проверки использовать воспроизводимые manifest fixtures или build из spike с явным назначением; production build реального example и browser gate только после Tasks 13–16. Обновить root test harness/copy layout для новых example tests в этом же checkpoint. Review/fix/commit.

<!-- Commit checkpoint: tasks 9-12 -->

### Фаза 4 — Реальный Vue/Nuxt UI интерфейс и browser contracts

- [ ] Task 13: Frontend entrypoint и страницы examples/tasks. (depends on 2, 8, 12)
  - Files: examples/tasks/{package.json,lockfile,vite.config.ts,tsconfig*,resources/js/,resources/css/}, public/build (generated), tests browser configuration.
  - Перенести только подтверждённую в Task 2 конфигурацию: standalone Vue + Vite + Nuxt UI, upstream createInertiaApp, page resolver с explicit mapping/glob согласно pinned client, UApp, CSS/Tailwind, TypeScript strict. Установка совместимых версий из spike с reproducible lock; Bun либо согласованный Node fallback. No Nuxt/Nitro, Vue Router, SSR, universal client framework или обязательный npm runtime package.
  - Build before typecheck on clean checkout: generated Nuxt UI declarations/aliases, include in tsconfig, ignore generated d.ts; никаких вручную созданных заглушек типов. Проверить case-sensitive path Pages/Tasks vs registry component names даже на case-insensitive macOS; page resolver выбирает только known build-time glob/map, не произвольный path import. Сверить exact component names в PHP metadata и JS resolver в contract/build check, не вводить TS generator M3. Peer/transitive vue-router package допустим, second router instance/routes — нет.
  - Tasks/Index: UContainer/UCard, список, empty state, ULink на карточку, UForm/UFormField/UInput/UButton. Tasks/Show: название, статус, ссылка к списку. Все href/action из серверных props. Ручные узкие props/wire types только в example, no any, не строить генерацию TS. Не копировать PHP URL rules и validation rules как источник истины; браузерная подсказка допустима.
  - Logging: none.
  - Приёмка: build/typecheck PASS, начальный реальный HTML монтируется, страницы отображаются с рабочими стилями Nuxt UI; неизвестный component диагностируется.

- [ ] Task 14: Inertia navigation и form UX end-to-end. (depends on 10, 12, 13)
  - Files: examples/tasks/resources/js/Pages/Tasks/, browser tests.
  - ULink интегрируется с официальным Inertia Link, page visits/history без reload; проверить прямой GET, переход, back/forward. useForm upstream, CSRF header/form field по Task 10, pending/disabled submit, validation bag, сохранение typed values при ошибке, повторная отправка и success redirect; на valid input одна запись, исключить повторную mutation в mismatch/redirect flow. Не создавать свои form/router/history abstractions.
  - Browser scenarios: empty list → invalid title → field error and retained input → corrected title → POST 303 → GET updated list → show → back/forward. Проверять HTTP request count/method/status/headers и DOM, не только screenshot. Fresh GET очищает ошибки, history может показать прежний snapshot. Второй browser context не видит данные и ошибки первого.
  - Проверить непустой невалидный title (например whitespace или слишком длинный) для retained input, не ограничиваться пустым полем; form не блокируется только клиентской валидацией, серверный POST действительно состоялся. UForm использует upstream useForm, не дублировать ручным router.post; no unhandled page/browser exceptions. После valid submit reset form/error только по success, проверка одного mutation и native back/forward. Для доказательства SPA navigation сохранить JS document identity, а не только отсутствие нового URL.
  - Logging: none.
  - Приёмка: реальный Playwright/approved browser runner PASS; Vue/Nuxt UI использует upstream form/navigation, PHP владеет данными и маршрутизацией.

- [ ] Task 15: Негативные browser/HTTP protocol сценарии. (depends on 14)
  - Files: tests browser fixtures/contracts, tests/Contract/Frontend/, tests/Contract/Session/.
  - Реальный production build и браузер: asset version mismatch на GET, upstream control response/full navigation, отсутствие повторной POST mutation, flash preservation в поддерживаемом профиле. Проверить malformed/foreign CSRF, expired/replaced session, missing cookies, safe redirect, unknown page/asset/route, safe server failure и восстановление следующего запроса. Для JSON/HTML/X-Inertia несовместимых responses — штатная реакция pinned client, не выдавать 500 HTML за валидный page object.
  - XSS props (title со script/HTML/кавычками/Unicode) в initial HTML и navigation JSON: literal text в DOM, никакого исполнения; проверить private/cache/Vary, отсутствие токенов в URL и raw exception message. Negative fixtures только в тестовом entrypoint, no public debug routes.
  - Обязательные регрессии: mismatch GET после успешного POST и после invalid POST (ошибки сохранены до итоговой страницы, mutation не повторяется); HEAD/неподдерживаемый prefetch не потребляют bag; два клиента с разными CSRF; отсутствие 409 на POST; invalid Host/redirect и normal JSON/404/500 не превращаются в page/control response. Проверять cookie/session reset отдельно от history snapshot. Для XSS payload использовать инертный browser assertion, не вводить публичные debug routes.
  - Logging: none.
  - Приёмка: negative scenarios подтверждены browser + HTTP evidence, CSRF/session isolation и protocol control cases не заменены моками.

- [ ] Task 16: Dev workflow и production assets. (depends on 13, 15)
  - Files: examples/tasks/README.md, Vite scripts/config, public build policy, reusable test runner helpers при необходимости.
  - Реальная dev integration: PHP cli-server + Vite на loopback, HMR изменённого Vue component без полной перезагрузки согласно supported behaviour, корректный CORS/origin; temporary edits только disposable copy. Production: clean frozen JS install, build, PHP assets manifest, CSS/chunks; browser tests без запущенного Vite/JS server, правильные MIME types. PHP built-in server static assets только из public build root; безопасная маршрутизация, исключить доступ к src/vendor/storage/config и traversal. Никаких глобальных сервисов, Node/Nitro backend.
  - У PHP cli-server с router script запросы assets не должны автоматически попадать в HttpEntrypoint и получать 404. Использовать отдельный dev/test router script или документированную эквивалентную конфигурацию: return false только для существующих безопасных статических файлов под public/build, после проверки normalized path/realpath containment и allowlist типов, без PHP/dotfiles/manifest/source/storage/symlink escape; прочие запросы проходят public/index.php. Не превращать HTTP package в static-file server. Проверить реальные JS/CSS/dynamic chunk requests, MIME, недоступность config/vendor/storage, asset missing/traversal, безопасный 404. Для dev HMR использовать strict ports, explicit origins, readiness checks; после остановки Vite production browser suite должен работать.
  - Команды install/dev/build/typecheck/test, owned process cleanup, version policy, generated artifacts/ignore rules. Production-like PHP execution использует prebuilt assets, не npm vendor на runtime.
  - Logging: none.
  - Приёмка: dev/HMR и build+production SAPI доказаны отдельно; browser suite зелёный, README воспроизводим; review/fix/commit.

<!-- Commit checkpoint: tasks 13-16 -->

### Фаза 5 — Независимые установки, финальный gate и документация

- [ ] Task 17: Физическая модульность M2 и сохранение M1. (depends on 12, 16)
  - Files: tooling/verify-m1.py (только необходимое расширение), tooling/test-verify-m1.py, tooling/verify-m2.py, tests/Fixtures/Distribution/, consumer manifests/locks.
  - Расширить explicit architecture graph: Core/HTTP/Routing по-прежнему не импортируют Frontend/Session/Validation; новые opt-in packages имеют разрешённые направления по ADR. Root dev harness обновить только для новых фактических packages; сохранить точные existing Core-only и HTTP graphs, 5/21 runtime packages и dev=0, если обновление не обосновано отдельным совместимым решением. Старые fixtures и evidence M0/M1 не ослаблять; проверки manifest/lock drift и unknown imports сохраняются. Новые package refs/locks сверять с исходными manifests.
  - Уточнить ранее возникающую зависимость harness: tooling/verify-m1.py сегодня копирует только examples/minimal-http и выполняет весь PHPUnit/PHPStan suite. При появлении M2 tests/consumers в Tasks 5/9/11/12 обновлять copy/install/autoload configuration одновременно. Если выделяем именованный M1 regression suite, он обязан включать все существовавшие в 1280469 тесты, не использовать skip; default composer test и M2 gate выполняют весь актуальный suite, включая M1. M1 clean install profiles проверяются отдельно до M2 consumer installs, не требуют JS/node_modules/production assets. Анализ всего собственного PHP-кода и M2 test execution обязательны в M2 gate; не исключать собственные файлы ради PHPStan. Не дублировать runner целиком, переиспользовать минимальные existing helpers при реальной необходимости.
  - Clean temporary project copy без local env/vendor/node_modules/git metadata, Composer installs из lockfiles с --no-dev, relative path repo mirror; Core-only/HTTP consumer запускается без frontend/JS/session/validation; отдельно Frontend read-only consumer без Session при заявленном контракте; tasks consumer с нужными modules и prebuilt assets без npm runtime. Проверить реальные installed graphs и autoload, версии общих deps, platform/security/audit, отсутствие Laravel/FrameworkBundle/ненужных модулей.
  - Logging: none.
  - Приёмка: clean installs и реальные execution checks, no root vendor fallback, no absolute paths/lock drift; M1 runner regressions и чистый gate проходят.

- [ ] Task 18: Полный M2 verification runner и его негативные тесты. (depends on 15, 16, 17)
  - Files: tooling/verify-m2.py, tooling/test-verify-m2.py, test config/scripts.
  - Одна documented command воспроизводит M1 regression gate, M2 manifests/Composer/npm frozen installs, PHP syntax/PHPUnit/PHPStan level 8/style, frontend build/typecheck, relevant package audits, protocol/session/CSRF contracts, реальные dev/HMR и production browser/SAPI runs. Не делать composer update или npm lock updates в gate; отдельные timeouts, deterministic exit codes, process ownership/cleanup, temporary storage and copied fixtures. Browser dependency missing → blocking exit, no skip/fake browser.
  - Runner negative controls: local manifest drift, forbidden import, missing/stale production assets, mandatory browser test failure, no accidental public/session files, cleanup on failure. Не требовать глобально установленные пакеты, не трогать чужие порты/процессы; no generated source mutation. Verify M0 unchanged, M1 evidence unchanged, own code no TODO placeholders/debug logging/secrets, no skipped/incomplete required tests.
  - Проверить lock hashes до/после install/build, production assets принадлежат именно текущей disposable сборке (не скопированному local public/build), compiled entrypoints/chunks существуют; prebuilt-only execution отдельной копии без node_modules и Vite. Для browser runner обязательный nonzero test count, expected scenarios, no skip/fixme/only; explicit browser installation/readiness failure — blocker. Audit/package-manager policy зафиксировать в Task 1 и не подменять отсутствие поддержки audit успешным статусом. Для runner negative controls использовать точечные временные мутации, без изменения рабочего дерева, и проверять, что отклонение связано с нужным guard.
  - Logging: none.
  - Приёмка: clean full gate exit 0; deliberately broken temporary fixtures → exit nonzero; source lockfiles unchanged; reproducible exact version/evidence summary.

- [ ] Task 19: Документация рабочего M2 API и tested/open boundaries. (depends on 18)
  - Files: README.md, docs/m2-runtime.md (если нужен отдельный API guide), examples/tasks/README.md, architecture.md, developer-experience.md, implementation-plan.md, .ai-factory/DESCRIPTION.md, .ai-factory/ROADMAP.md, AGENTS.md, ADR.
  - Зафиксировать actual API modules, explicit PageRegistry and serialization, Inertia supported subset, session/CSRF/form contract, dev/build commands, production-like prebuilt assets, direct PHP URLs, isolated graphs, checked versions/platforms. Примеры только из working code. Не заявлять unsupported protocol features, full-stack readiness, auth, SSR, Linux/PHP-FPM/worker без испытаний; M3 generation ещё не начата. Сохранить M0/M1 historical evidence и разделить текущие архитектурные гипотезы.
  - Logging: none.
  - Приёмка: links/commands/examples проверены, canonical docs непротиворечивы; M2 pending final review/verify/commit, M3 not started.

- [ ] Task 20: Подготовить финальную приёмку M2. (depends on 18, 19)
  - Files: этот план/evidence и canonical status docs после согласованного закрытия.
  - Полная проверка критериев ниже и повторный clean gate; подготовить evidence для последующего отдельного review/fix/re-review и strict verify. Проверить diff against 1280469, сохранность M0/M1, архитектурные границы, отсутствие незапланированных deps/abstractions, context gates. Записать версии/команды/exit codes/counts/known limitations; не отмечать закрытие M2 до фактического review + strict verify PASS и согласованного commit. Если конкретный сценарий не проходит, исправить или пересогласовать scope, не ослаблять test.
  - Logging: none.
  - Приёмка: implementation tasks 1–20 подтверждены evidence, все обязательные проверки PASS, M2 ожидает отдельного финального review/strict verify/согласованного commit. Формальные gates не являются условием отметки Task 20, чтобы не образовывать цикл Task completion → verify → Task completion. M3 отдельным планом.

<!-- Commit checkpoint: tasks 17-20 -->

## Критерии завершения M2

1. Реальные PHP routes/pages и Vue/Nuxt UI pages через pinned Inertia 3 client, initial HTML и JSON navigation; отсутствие второй routing table/backend.
2. Native HTTP lifecycle M1 сохранён; PageResult normalizes through one explicit kernel.view seam, normal Response untouched; metadata/freeze не расходятся с runtime, unknown result/page safe 500.
3. Реальные POST/303/GET с session-backed store, strict validation до DTO, ошибки у поля и сохранённый ввод, fresh GET очищает bag; back/forward и version mismatch проверены; mutation не повторяется.
4. Cookie session и CSRF mandatory для mutations; safe props serialization/XSS, private cache, redirect/Host policy, two independent clients, expiry/rotation/cleanup и отсутствие exception details проверены.
5. Рабочие dev/HMR и production build: PHP отдаёт prebuilt assets без Vite server; browser contracts подтверждают UX и protocol, не только HTML snapshot.
6. Независимые clean Core-only, HTTP, Frontend read-only (если заявлен), tasks installs, no optional dependencies in M1 profiles; locks согласованы, M0/M1 evidence сохранены.
7. Полный воспроизводимый gate M2, M1 regression suite, PHP/TS/style/build/platform/audit/browser PASS, no logging. Review/fix/strict verify и согласованный commit, актуальные документы. M3 не начинать.
