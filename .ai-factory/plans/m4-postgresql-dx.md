# План реализации: M4 — PostgreSQL, прикладной CRUD и сравнение DX

Branch: master
Created: 2026-11-30
Baseline: 5ae2ea4 (M3 final review / strict verify PASS).

## Original Request

ну давай план

## Settings

- Mode: full; Testing: yes; Docs: yes; Logging: none для каждой задачи и пробы. Без logger/LogModule/LOG_LEVEL/Monolog direct dep; штатное upstream поведение не отключать.
- PHP ^8.5, platform 8.5.0, текущий 8.6.0; PHPStan 8, PHP-CS-Fixer concat_space one, style PHP 8.5 при необходимости. Bun; latest compatible stable для новых пакетов после проб, без произвольного обновления M3 зависимостей.
- Master, без ветки/worktree/remote/push; checkpoints implement → review → fix → re-review → согласованный commit. Использовать явно @.ai-factory/plans/m4-postgresql-dx.md. Strict verify в конце.
- Не менять глобальное окружение, сервисы и базы пользователя. Без Docker, ORM/framework repository API, auth/ownership/SSR/queue/ConsoleModule, универсального query builder, автоматических миграций на запросе, production deployment. PostgreSQL-only; no persistent workers.

## Roadmap Linkage

Milestone: "M4 — PostgreSQL и сравнение DX по локальному однопользовательскому профилю A."
Rationale: implementation-plan.md §7, architecture.md §9, developer-experience.md §§12–13 и research/spikes.md#evaluation-protocol--m4-и-профиль-b. Milestone A — отдельное решение пользователя после M4. M5–M7 вне scope.

## Baseline и требования

M3 завершён: 225 PHPUnit / 788 assertions, 29 runner tests, 7 production + 2 dev Chromium, runtime graphs 5/21/22/29, root dev 97, Tasks dev 18. Frozen graphs и generated source hashes привязаны к 5ae2ea4. Не редактировать исторические evidence/ADR ради PASS. Новый M4 baseline отличает прежние и новые graphs; полный старый gate воспроизводить на чистом tracked snapshot 5ae2ea4 (git archive, без worktree и локального vendor). На текущем коде сохранять применимые проверки no-DB consumers, Session/CSRF, Inertia protocol, generated types, architecture и cleanup. Изменённые session-store assertions заменять только явно описанными эквивалентами DB-поведения; не выдавать старую проверку за текущую.

Развиваем existing examples/tasks, не создаём второй фреймворк или дублирующий Tasks UI. Исторический session-backed пример доступен в baseline; M4 заменяет только persistence. Cold generation остаётся возможной без DB credentials/connection/manifest; runtime и CLI получают общий registry snapshot. Проверить seam прежде чем менять composition.

Канонический протокол M0 неизменен: три варианта, одна БД на вариант, одинаковая PostgreSQL/Nuxt UI и схема tasks(id,title,completed,created_at), одинаковые fixtures 20 записей. Список, карточка, создание, завершение, title 1–120 Unicode символов после одинакового trim; 404; rollback на намеренном сбое; restart persistence; CSRF, parameterized SQL, безопасные redirects, XSS-safe serialization, отсутствие stack trace/credentials. Переход 200→120 в нашем Tasks — намеренное изменение профиля A. PHP trim и JS trim различаются: зафиксировать один набор удаляемых краевых символов и Unicode code-point count, reject invalid UTF-8/embedded NUL до SQL; одинаковые граничные fixtures (120/121, astral symbols, whitespace, NUL, non-string). Не выдавать PostgreSQL constraint failure за пользовательскую ошибку валидации. Schema ограничивает id диапазоном 1..9007199254740991, title и completed NOT NULL; не округлять bigint/decimal через float. Зафиксировать schema types, timezone, trim/count semantics, id safety, response semantics и fixtures до сравнения. CRUD здесь без удаления и общего редактирования.

A1 чистый старт/список/карточка; A2 создание/завершение/валидация/persistence; A3 обязательный priority low/normal/high, normal для существующих записей; A4 rename identifier и URL /tasks/{id} → /work/{id}; A5 неверный ввод, отсутствующий ресурс, конфигурационная ошибка и диагностика/исправление. A3–A5 из согласованного A2 или явно записанного наследника в одинаковом порядке; изменения в одноразовых копиях, основной пример остаётся A2. Сравнение невалидно при разных требованиях, данных, скрытых обходах, несовместимых версиях или запрете штатных средств. Не считать compile-time repair завершённой бизнес-фичей (M3 review).

Research Active Summary относится к M0 DI/HTTP и не переносится как требования M4. DBAL 4 и doctrine/migrations — кандидаты из components-research.md §7; актуальные версии/поведение устанавливает Task 2–3. Проверено наличие локальных postgres/initdb/psql и pdo_pgsql; версия кластера, доступность пакетов и запуск ещё не проверены.

## Commit Plan

- Tasks 1–4: research: validate PostgreSQL DBAL and evaluation baseline
- Tasks 5–8: feat(database): add optional connection module and migrations
- Tasks 9–12: feat(tasks): persist typed tasks in PostgreSQL
- Tasks 13–16: test(dx): build equivalent profile A controls
- Tasks 17–20: test: evaluate profile A and verify M4

## Tasks

### Фаза 1 — Исследование и условия эксперимента

- [x] Task 1: Freeze profile A и безопасное окружение.
  - Files: research/spikes/m4/README.md, research/profile-a/spec.md, fixtures/schema/acceptance spec.
  - Inventory PHP/extension, Postgres binaries/version, Bun/Node, Composer, Chromium, registries. Проверить конкретные пути postgres/initdb/pg_ctl и совместимость версий; не устанавливать глобальные пакеты без согласования. Зафиксировать canonical protocol, 20 deterministic fixtures и исходные условия A1–A5, Unicode normalization, safe id, bool, UTC, CSRF/errors. Не менять критерии после результатов. До Task 2 предварительно проверить доступность совместимого общего Nuxt UI для контрольных стеков (без установки приложений и обновления M3); зафиксировать шаблон evidence/clock, definition of done A1/A2, начальные состояния, границы setup/feature/test time, последовательность операций для всех трёх стеков. Измерять наши A1/A2 перспективно с воспроизводимого стартового состояния, не реконструировать время M0–M3. Если нужен минимальный starter, это документированная исходная точка из M3, не новый installer. Отдельно записать framework development time и agent/tool/user pauses; субъективное DX не измерять агентом.
  - Только disposable initdb cluster в owned temp path, private socket directory 0700 и/или loopback с SCRAM, свободный порт, без TCP trust; отдельные базы и non-superuser роли без CREATEDB/CREATEROLE/REPLICATION. Административная роль исключительно provisioning; отдельно выбрать owner/migrator и runtime grants (DML/sequence usage, без DDL), протестировать одинаковые полномочия во всех стеках. Запретить fallback на default socket/5432, inherited PG*/DATABASE_URL и внешние DSN; connect только к созданному runner endpoint, затем проверить database/user и marker. No password in argv/output/evidence. Проверить identity/data_directory перед destructive operations; cleanup только owned resources; timeout/cancel controls. Не обращаться к existing server, не менять Homebrew/services, не заменять PostgreSQL SQLite.
  - Logging: none.
  - Приёмка: безопасный воспроизводимый setup/cleanup, immutable acceptance spec до реализации контролей.

- [x] Task 2: Standalone DBAL 4 + PDO PostgreSQL spike. (depends on 1)
  - Files: research/spikes/m4/dbal/{composer.json,composer.lock,probe.php,verify.*}.
  - Проверить актуальные стабильные upstream docs/releases/API, clean install/platform/audit, PHP ^8.5/8.6 и pdo_pgsql. Actual driver bool, bigint safe/unsafe, numeric precision, timestamps/timezone, null, parameter binding/types, injection-like literal. Commit/rollback on exception, nested savepoints, SQLSTATE constraint violations, failed transaction recovery, close/reconnect, no credential leakage. Native API, без обёртки над драйвером.
  - Logging: none.
  - Приёмка: реальные SQL assertions и negative tests, exact versions/graphs/types, platform/audit без bypass.

- [x] Task 3: Doctrine Migrations standalone spike. (depends on 2)
  - Files: research/spikes/m4/migrations/{composer.json,composer.lock,fixtures,verify.*}.
  - Latest compatible stable, совместимость DBAL и lock graph. Native configuration/DependencyFactory или штатный CLI без полного Symfony/Laravel; explicit paths, isolated metadata table. Up/down/up, status, повторный migrate, empty DB, rollback failed DDL/data migration, constraint checks. Runtime/CLI split, migrations не нужны no-dev app. Проверить exit codes и cleanup только owned DB.
  - Logging: none.
  - Приёмка: реальные миграции, reverse/failure behavior, обоснованное opt-in подключение.

- [x] Task 4: Lifecycle seam, regression baseline и ADR 0006. (depends on 2,3)
  - Files: research/spikes/m4/README.md, docs/adr/0006-database.md, research/spikes/m4/lifecycle/ (standalone proof до появления root DBAL; постоянные tests/Fixtures/Database/ — после Task 5).
  - Actual ApplicationBuilder::declare/build/get, lazy DI factory Connection, отсутствие DSN/password в metadata/debug/error, независимость two applications, close в explicit entrypoint finally без изменения Core/HTTP API, failed connect/transaction/error behavior. Проверить HttpEntrypoint::serve/handle и единственную aroundPreparedResponse closure: соединение не разрешается ради cleanup при host reject/CSRF reject/static asset, закрывается только если создано, незавершённая транзакция rollback до close, ошибки cleanup остаются внутри safe error boundary. Не добавлять глобальный application singleton или mandatory request scope. router.php сейчас bootstrap-ит приложение ради HostPolicy: доказать отсутствие DB I/O на static assets и сохранить безопасный fallback. Минимальный owner packages/database с Core/DBAL/ext-pdo_pgsql; migrations отдельный opt-in dev/CLI, не mandatory dependency. Измерить graph delta, определить migration ownership и cold generation seam с config отсутствующей в dev CLI, без второго registry. Проверить TaskApplication::configure($root)->declare() из bin/types-generate и tests/Fixtures/Types/Fixture.php; runtime и CLI одинаковые page/route metadata, не подставлять рабочий DSN, не записывать connection config в frozen metadata. Проверить throwing sentinel на Connection, controller/store, и отсутствующий env/недоступную БД; не вводить вторую композицию. Зафиксировать historical M3 gate и current M4 regression coverage. Если DBAL/lifecycle не доказаны — остановить checkpoint.
  - Logging: none.
  - Приёмка: ADR содержит proved profile, lifecycle и dependency boundaries; все spike gates PASS, M3 baseline неизменён.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2 — DatabaseModule и миграции

- [x] Task 5: Database package / explicit configuration. (depends on 4)
  - Files: packages/database/composer.json, src/DatabaseConfig.php, src/DatabaseModule.php (имена по ADR), root composer manifests/locks, tests/Contract/Database/.
  - Native DBAL Connection DI binding; readonly validated config, explicit driver/host/socket/port/database/user/password without ambiguous URL parsing, sensitive params redacted, no env reads/network during register/declare. No global state/facade/ORM/Repository base. Module depends on Core only, binding provenance/override policy per Core rules; invalid config fails clearly. Secret config runtime only, no metadata export; явные __debugInfo/redaction и sensitive parameters там, где это требуется. Проверить var_dump, exception text из CLI и HTTP, invalid port/host/socket combinations, отсутствие секретов в definition inspection; не обещать sandbox доверенного PHP. Update architecture guard, allowed path repos, dev harness lint/style/PHPStan. Keep previous versions unless proven conflict.
  - Logging: none.
  - Приёмка: DI tests, no-DB declaration sentinel, bad config and duplicate/override checks; no changes to no-DB runtime graph.

- [x] Task 6: Connection lifecycle and DB-only consumer. (depends on 5)
  - Files: packages/database/src/, tests/Fixtures/Distribution/database-only/, tests/Contract/Database/, tooling/verify-m1.py or shared helpers.
  - Native Connection directly, prove lazy creation, one per application graph, independent config, explicit close on success/throw, no unfinished transaction across operation; no persistent worker claim. Native exception handling at HTTP boundary, safe 500 and no leaked credentials/SQL values. Consumer own mirrored vendor/no root fallback; require ext only for DB consumer; frozen install/validate/platform/audit, exact runtime graph. Actual DB and rollback, no connection in Core-only. Unit suite остаётся исполнимой без DB credentials; отдельный обязательный integration suite/runner с explicit owned endpoint, отсутствие БД = fail этой стадии, не skip. Root phpunit.xml не должен автоматически обнаруживать standalone control tests; PHPStan/fixer/lint анализируют owned Database/CLI/test paths, не vendor чужих стеков.
  - Logging: none.
  - Приёмка: DB-only independent install and tests, failure cleanup, preserved 5/21/22 Core/HTTP/Frontend-only graphs.

- [x] Task 7: Optional migrations entrypoint and schema. (depends on 3,5,6)
  - Files: examples/tasks/migrations/, migration config and bin/migrate or upstream CLI, composer require-dev as needed, tests/Integration/Database/.
  - Schema id identity positive JS-safe wire mapping, title 1–120, completed default false, created_at timestamptz/UTC; deterministic fixtures 20, explicit seed/reset only test tooling. Same connection config/native API, no duplicate secrets or root vendor. До миграции Tasks в Task9 добавить самостоятельный CLI config/fixture, не менять прежний runtime bootstrap; dev stage готовит schema в отдельной БД, runtime --no-dev её только использует, не запускает миграции. Не копировать migrations/config/env в prebuilt HTTP consumer; при отсутствии schema безопасный отказ, никаких auto-create. Validate up/down/up and failed migration rollback with metadata; no destructive normal startup; no dev migration package in runtime. No generic runner if upstream sufficient.
  - Logging: none.
  - Приёмка: fresh schema/fixture/constraint tests, migration rollback, no auto schema side effects, exact CLI errors.

- [x] Task 8: Current graph and regression infrastructure. (depends on 5–7)
  - Files: tooling/verify-*.py, tooling/test-*.py, tests/Fixtures/Distribution/m4-graphs.json.
  - Preserve frozen M3 at 5ae2ea4; explicit M4 graph manifest root/DB-only/Tasks planned delta, separate dev/runtime (migration and generator only dev), exact versions/historical comparison. No silent baseline rewrite. Audit all hard-coded PACKAGES/TASKS_GRAPH/expected counts, copy_source allowlists, verify_architecture, verify_manifest_paths, verify_sapi, verify-m2.py prebuilt_sapi/report_contract and verify-types.py independent installs. Include database-only and migrations sources, exclude actual DB state/credentials/cache. В Task8 Tasks ещё session-backed: сохранить его текущий graph до Task9, root dev delta уже проверить, затем в Task9 одновременно обновить Tasks graph и все зависимые проверки (не оставлять checkpoint со сломанным runner). Historical M3 проверять архивный tracked tree по полному commit ID, проверять archive contents/digest и read-only source; current gates не должны требовать сравнения изменившегося root lock с историческим. Reusable disposable cluster helper from Task1, ownership negative tests, ports/timeouts/cancellation; same PostgreSQL version for all variants. Current M1/M2 checks for unchanged modules still run; historical M3 runner executes immutable snapshot with explicit browser cache and compatible toolchain, no root vendor/nested process leak. Document historical vs current-code gates, no duplicate runner.
  - Logging: none.
  - Приёмка: no-DB and DB-only gates pass; lock/graph drift and wrong DB target rejected; historical gate reproducible.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3 — Вертикальный срез нашего фреймворка (A2)

- [x] Task 9: Tasks DB persistence / composition. (depends on 7,8)
  - Files: examples/tasks/src/{TaskApplication,TaskStore,TaskData,TaskController}.php, bootstrap.php, manifests/locks.
  - Replace session-backed TaskStore with direct DBAL Connection constructor, parameterized queries, stable order, create persisted row/id, missing→null, explicit mapping actual driver values (bool not string truthiness, bigint safe int before serializer, UTC). No generic repository/interface/ORM. All local sessions see shared DB, CSRF/errors remain session-specific. Runtime config explicit, safe error/cleanup, common composition for generator without DB env/connection; no duplicate registry. Обновить examples/tasks/public/index.php и router.php только если нужно для доказанного lifecycle, TaskApplication::configure/bootstrap, TaskController больше не передаёт session в TaskStore. Проверить invalid host/static asset/rejected CSRF и холодный --check без открытия Connection. Не использовать реальные DSN в default config. Prebuilt allowlist runtime PHP only.
  - Logging: none.
  - Приёмка: DB create/list/show/restart tests, cold codegen without DB, no leaks/root vendor fallback.

- [x] Task 10: Complete operation and UI. (depends on 9)
  - Files: examples/tasks/routes.php, src/TaskController.php, src/TaskStore.php, pages.php, type-exports.php, src/generated/*.ts, src/Pages/Tasks/*.vue, src/{TaskCsrf,TaskPageRenderer}.php.
  - Explicit POST named completion route, positive safe id, CSRF middleware; atomic idempotent mark completed, 404 missing, 303 through PHP UrlGenerator, no GET mutation. Проверить id=0, negative, noncanonical decimal, JS-unsafe int, PHP_INT_MAX и overflow сверх PHP int; явно задокументировать статус существующей safe routing/validation policy, не расширять framework routing глобально ради app-specific DB. Текущий TaskCsrf::ACTION = tasks.create, TaskPageRenderer выдаёт CSRF только Tasks/Index, type-exports.php у Show csrf=false: явно выбрать и документировать либо одну scope для локальных task mutations, либо раздельные action scopes с соответствующими полями PageMap. Не переиспользовать token другого action молча. Show с формой получает token и generated contract, Index только при наличии формы; проверить missing/wrong/session-foreign token и stale Inertia versions, no mutation on failure. В рамках M3 per-page csrf boolean профиля не расширять генератор без необходимости. SQL UPDATE ... WHERE id = :id с различением missing vs already completed, без read-modify-write race; POST повтор не создаёт лишний эффект. Create/title normalization exact profile A 1–120; keep raw validation, session flash and error retention. List/detail status and complete action, upstream Inertia form, generated PageMap/route helper (no hand-coded URL). Expose created_at only if fixed common profile needs it. Regenerate/check, no manual TS copies, retain unsupported type policy.
  - Logging: none.
  - Приёмка: browser create/complete, repeat safe, missing id 404, invalid title/CSRF leave DB unchanged, history/reload correct, generated type negatives.

- [x] Task 11: DB/HTTP contract and negative controls. (depends on 9,10)
  - Files: tests/Integration/Tasks/, tests/Contract/Database/, tests/Contract/Types/, tooling/types-mutations.py, browser tests.
  - Real DB 20 fixtures, unicode boundaries, injection-like titles, bool/id/timestamp mapping, missing resources, constraints, deliberate write then throw rollback with row count unchanged, transaction usable after failure, restart same DB and independent sessions, DB unavailable safe error. Preserve M2 Inertia/CSRF/XSS/stale/redirect/private-file tests where unchanged; adjust isolation assertion to shared DB plus isolated flash/CSRF, old behavior tested at historical baseline. Real PHP→JSON→TS oracle uses disposable config; tests/Fixtures/Types/{actual.php,Fixture.php,generate.php}, tests/Contract/Types/* and tooling/types-mutations.py must follow changed TaskStore signatures, completion route/page csrf, validation and actual DB. Preserve cold sentinel separately from actual DB oracle; do not make generation depend on migrated DB. Audit tests/Integration/Tasks/verify.py (201-char negative becomes 121 + boundaries), browser tests counting IDs and empty session, prebuilt SAPI and stale POST tests. Give each test suite/scenario own fresh DB or verified reset+seed, keep restart test same DB; do not rely on global test order, assert one DB write across stale POST and no data loss on session reset. 20 rows for comparable A-profile; empty DB for old empty-list regression where required. Preserve exact negative diagnostic reason/exit and byte restoration; no fake DB mock. Distinguish application integration from static probes.
  - Logging: none.
  - Приёмка: current PHP/SAPI/Chromium with DB, rollback/restart and strict error contracts; negative controls fail intended assertion before repair.

- [x] Task 12: Current strict application gate and A1/A2 baseline. (depends on 11)
  - Files: tooling/verify-m4-app.py (or shared equivalent), docs/m4-database.md, examples/tasks/README.md, research/profile-a/.
  - Clean DB consumer dev/no-dev installs, build/typecheck/audit, --check before regeneration, independent outputs, PHP tests/lint/PHPStan/style, prebuilt assets + runtime vendor without migrations/Spatie/JS, Chromium production/HMR, lock/artifact hashes. Historical and live regression coverage per Task8. Use measurement template frozen in Task1: start recording before Task9, A1 reproducible clean starter (Task1 freeze) and A2 measured changes with commit/digests, commands and acceptance outputs. Re-run from defined starting point if initial timing not captured, label replay/familiarity. No invented retrospective timing. No-dev runtime receives pre-migrated owned DB and runtime-only config; separate DB per production/HMR/SAPI/mutation scenario. A2 functional/security acceptance all pass, freeze feature scope.
  - Logging: none.
  - Приёмка: app gate exit 0 from clean copy, baseline preserved, limitations documented.

<!-- Commit checkpoint: tasks 9-12 -->

### Фаза 4 — Равноправные контрольные приложения

- [x] Task 13: Reproducible control scaffolds and common acceptance harness. (depends on 1,12)
  - Files: research/profile-a/{README.md,manifest.*,fixtures/,acceptance/}, research/controls/{laravel,nuxt}/.
  - Use Task1 frozen protocol, finalize compatible dependency versions before any control timing; validate shared exact Nuxt UI against existing pinned example, same UI affordances/visible content not pixel-identical implementation. If no compatible intersection, record blocker and request explicit scope decision before comparison; no unilateral downgrades. Freeze exact tool versions, same PostgreSQL/runtime hardware, deterministic fixtures/schema, browser viewport and tasks semantics. Native starter/generator choices documented from actual stable docs; isolated vendor/node_modules/locks. Shared black-box acceptance and stack-specific adapters only for protocol/setup, not fake uniform API. Measure commands, manual/generated files, app-owned vs framework-owned glue, time (install/pause separately), diagnosis, maintenance and upgrade tests. Baselines immutable by commit or source digest/manifest; no branches. A1 scaffold/first run measured prospectively, existing framework development sunk cost reported separately; same operator/order, no speed claims from LOC. Записывать operator/agent/model и число попыток, единый способ учёта tool latency; один проход не позволяет делать статистический вывод о скорости. Не вводить обязательную ручную работу пользователя как условие завершения M4.
  - Logging: none.
  - Приёмка: same acceptance spec/executable fixtures, reproducible starting points/record format, fair native tooling enabled before measurements.

- [x] Task 14: Laravel + Inertia + Nuxt UI control A1/A2. (depends on 13)
  - Files: research/controls/laravel/ (actual manifests/locks, migrations, routes/pages, tests, instructions).
  - Latest compatible stable Laravel/Inertia and Nuxt UI with native starter/helpers, Eloquent/query builder/validation/migrations, current official route/props generators when applicable (prove capability, no manual imitation). Same schema/20 fixtures/list/show/create/complete, normalization/CSRF/404/rollback/restart, parameterized queries, error retention and safe serialization. No auth/queue/SSR. Disable exposure of debug/stack traces in actual served acceptance profile without stripping native diagnostic tooling. Verify real DB constraint and session-backed CSRF, not test-mode middleware bypass. Record native command sequence A1→A2, generated vs manual files, version/audit. No changes to user projects. При использовании штатного scaffold не создавать nested .git/worktrees, не переносить starter secrets, personal git settings, installer side effects или неиспользуемые auth/queue features в сравнение.
  - Logging: none.
  - Приёмка: clean standalone start, all shared functional/security gates pass, A1/A2 evidence and baseline captured.

- [x] Task 15: Nuxt/Nitro + Nuxt UI control A1/A2. (depends on 13)
  - Files: research/controls/nuxt/ (actual manifests/locks, migrations, server/routes/pages, tests, instructions).
  - Latest compatible stable Nuxt/Nitro native file/server routing, inference, recommended DB/migration/validation/form modules (choose after actual probe). Same schema/fixtures/operations; cookie-based writes CSRF protected by suitable upstream mechanism, server-side validation, parameterized queries, safe redirects/XSS/errors. No second REST layer for symmetry, no forced manual DTO/route definitions; native typed routes/data tools enabled when available. Use Nuxt SPA client + Nitro server (SSR disabled as comparison scope, not disable Nitro); ensure typed route/data tooling actually enabled in this mode. If native route identifier is path/file name, record equivalent identifier, no artificial route-name API; native typed routes/data guarantees may be absent, measure honestly. No auth/queue/SSR experiment. Record exact commands, Bun/Node runtime, generated/manual counts, audit and native limits.
  - Logging: none.
  - Приёмка: clean standalone start, equivalent shared functional/security gates, recorded A1/A2 and baseline.

- [x] Task 16: Equivalence gate and baseline readiness. (depends on 12,14,15)
  - Files: tooling/verify-profile-a.py, research/profile-a/acceptance/.
  - All three independent DBs, same seed/schema/acceptance; compare logical outcomes not protocol identity. Fresh frozen installs/builds/typechecks/audits, mandatory browser scenarios; no skipped tests, real rollback/restart, cross-session CSRF and error privacy, DB failure. Intentionally broken control proves harness rejects invalid data, missing action or disabled mandatory test. Общий harness проверяет schema semantic equality (тип/диапазон/nullable/default/constraints, не идентичный SQL DDL; служебные migration/session tables не сравнивать) и ordered fixture digest по реальным DB rows, не только seed file; одинаковые начальные записи и содержимое страниц. Успех каждого варианта — реально выполненный сценарий с проверкой ожидаемого статуса/данных в БД/браузере, не exit 0 пустого test script. Браузерные адаптеры stack-specific лишь для transport/селекторов, все assertions общие. Freeze mandatory scenario IDs до реализации. Capture baseline/digests for A3–A5. If one fails, invalid comparison, repair via native tools; do not lower requirements.
  - Logging: none.
  - Приёмка: all functional/security gates pass or explicit blocker; no winner prematurely.

<!-- Commit checkpoint: tasks 13-16 -->

### Фаза 5 — Измерения, strict M4 и подготовка Milestone A

- [x] Task 17: A3 priority and negative page/form contract. (depends on 16)
  - Files: research/profile-a/evidence/a3.*, disposable copies of each control and framework A2.
  - Add mandatory priority low/normal/high, existing records normal, migration up/down or documented equivalent, server validation and DB constraint, form/display, typed page/form data, tests. Backfill existing rows before NOT NULL, reject missing/invalid priority on new requests; distinguish migration default from required field on new writes. В нашем M3 generator использовать string wire + validated allowed values, не расширять enum/nullable/optional profile только ради теста. Проверить persisted values, legacy rows, failed write and rollback, not only generated TS. Отдельно выполнить mandatory page-data negative (несовместимое поле/тип реальных page data или typed producer) и required form initializer negative; нельзя засчитывать только ошибку формы как гарантию page-data. First intentionally incompatible client producer/form initializer or changed server scalar: native generation/typecheck, actual file/code/symbol/exit and runtime alternative if absent. Implement full change across PHP/TS/DB/UI, test green before timing stops; no TypeScript-only repair counted as completed feature. Count manual vs generated declarations/files and infrastructure glue separately; keep baseline unchanged. Сохранить минимальные воспроизводимые tracked change sets (patches/scripts with baseline digest, negative and fixed stages), включая миграции и тесты, но не копии vendor/build/data; предусмотреть применение на независимой копии и восстановление.
  - Logging: none.
  - Приёмка: all three full feature gates green, negative guarantee result honest (our static check mandatory for go), complete evidence.

- [x] Task 18: A4 route rename, A5 diagnosis and manual DX walkthrough. (depends on 16,17)
  - Files: research/profile-a/evidence/{a4,a5}.*, research/profile-a/walkthrough.md.
  - Same saved baseline/order in all variants. Rename route identifier and /tasks/{id}→/work/{id}, verify generated/native links and redirects, прежний URL не обслуживает карточку (404), fresh direct navigation and restart; intentionally keep stale caller and wrong/missing mandatory parameter separately, run native generation/typecheck, exact diagnostics/exit or explicit static FAIL with runtime alternative, then repair and green browser gate. A5 invalid field, missing resource, identical pre-frozen missing/invalid DB configuration (только owned/unreachable endpoint, no fallback), diagnose via native tools and repair; safe HTTP response and actionable sanitized CLI diagnosis, no new logger; no secrets in evidence. Record exact commands/time/diagnostic steps/changed files. Сохранить replayable change sets и fixture inputs аналогично Task17, зафиксировать start/finish digest и ожидаемый diagnostic. Если static guarantee отсутствует у контроля, зафиксировать её FAIL с отдельным passed runtime alternative; не заставлять контроль добавлять custom generator ради нашего контракта, не объявлять всю M4 неуспешной только по этой причине. Prepare short independent user walkthrough on disposable examples with same tasks/baseline; separate agent metrics from user's subjective experience, no fabricated feedback, not measured if absent. No automatic go decision.
  - Logging: none.
  - Приёмка: A4/A5 full feature and safety checks, all 3 negative guarantees recorded, our guarantees mandatory for go; walkthrough ready without touching user projects.

- [x] Task 19: Strict M4 orchestration and regression tests. (depends on 8,12,16,17,18)
  - Files: tooling/verify-m4.py, tooling/test-verify-m4.py, shared runners, docs.
  - One documented strict command: immutable historical M3 baseline gate (or separately invoked mandatory stage with checked exit/digest), current no-DB consumers/architecture, DB-only, actual app types/mutations/browser/prebuilt, real migrations/rollback/restart, all three control gates, replay recorded A3/A4/A5 change sets on independent temporary copies (не повторять ручную разработку/замеры при каждом запуске), exact graph/lock/artifact hashes, mandatory scenario count, online security audits. Reuse shared bounded owned_group/cleanup and existing gates; no duplicate runner/hidden skips/dev package in runtime. Negative controls: wrong DB identity, timeout/cancel and cleanup, stale contracts, runtime dev leak, missing browser/typecheck, fixture/schema drift, negative contract false PASS (отсутствие ожидаемой диагностики, непроверенный сценарий или unrelated failure не засчитывать; явно зафиксированная неподдерживаемая статическая гарантия контроля — результат эксперимента, а не skipped test). Наши три static guarantees обязательны для strict M4 и go; functional/security failure любого варианта блокирует валидность сравнения. Audits/network unavailable = blocker. Historical 5ae2ea4 snapshot not substitute for testing current code. Second independent clean run before final acceptance.
  - Logging: none.
  - Приёмка: strict M4 exit 0, intended negatives fail, source locks/artifacts/DB outside runner untouched; repeat exit 0.

- [x] Task 20: Evidence, API docs и готовность к Milestone A. (depends on 19)
  - Files: research/evaluation.md, docs/m4-database.md, README.md, examples/tasks/README.md, architecture.md, developer-experience.md, implementation-plan.md, AGENTS.md, .ai-factory/DESCRIPTION.md/ROADMAP.md, ADR 0006, this plan.
  - Required deliverable per canonical protocol: measured comparison A1–A5 across three variants, exact baseline/finish digests, versions, commands, exit codes, wall-clock and pauses, manual/generated files/declarations/contracts, diagnostic steps, own integration/security-sensitive code and estimated maintenance (label estimate), limitations and unmeasured values. Explicit static negative guarantee matrix; no pretending runtime test is static. Include sunk framework development vs incremental app costs, familiarity/agent vs human limitations; no arbitrary percentage win or extrapolation to profile B. Recommendation go/narrow/stop supported by concrete evidence; user subjective walkthrough and final decision separate, not assumed. API docs actual connection/migrations/config/cold generation/deployment boundaries, no auth/SSR/workers claim. Sync status by evidence only; final review/strict verify/approved commit close M4; Milestone A unchecked until explicit user decision.
  - Logging: none.
  - Приёмка: reproducible report/docs, strict gate green, recommendations qualified, no M5 work.

**Final status:** 20/20; technical acceptance PASS, M4 closed. A3–A5 strengthened replay exit 0 (review fixes: exact HTTP 404, CLI 0/1/0, owned child cleanup, frozen A3–A5 stage manifest, strict diagnostics); 11 regression tests PASS (including unrelated diagnostic after blank line and scenario stage order); saved evidence in research/profile-a/evidence/a3-a5-run.txt and a3-a5.json. Walkthrough A4 smoke all three variants exit 0 (HTTP and owned resource cleanup); human DX not measured. Task 19 strict M4 twice PASS. Task 20 comparative report and API/docs synchronized. Final review WARN (two Medium) addressed and regression-tested; no blockers remaining from verified gates. Milestone A decision pending.

<!-- Commit checkpoint: tasks 17-20 -->

## Критерии завершения

- Real PostgreSQL, persisted list/show/create/complete, 404/CSRF/validation, rollback/restart, safe driver mapping и errors; не имитация через SQLite или session.
- Database optional, native DBAL Connection, no forced ORM or abstraction; Core/HTTP/Frontend-only graphs прежние, migrations/transformer не в production runtime. Cold generation independent of DB.
- Current regression gates + historical strict M3, frozen graphs and lock/hash equality; owned disposable resources cleaned.
- Three equivalent A2 applications, actual A3–A5 experiments, mandatory negative static contracts evaluated separately. Comparative evidence valid only after all functional/security gates green.
- M4 implementation and strict verify complete, final review/commit agreed. Milestone A requires explicit user go/narrow/stop decision; no automatic M5.

### Финальная техническая приёмка, 30.11.2026

- Повторное review: WARN, два Medium без блокеров; regression-first воспроизведены и исправлены (unrelated TS diagnostic после пустой строки; markers вне соответствующей стадии). `python3 -B tooling/test-verify-m4.py` 11/11 и `tooling/test-profile-a-integrity.py` exit 0.
- Первая полная попытка `PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin PLAYWRIGHT_BROWSERS_PATH="$PWD/examples/tasks/.cache/playwright" python3 -B tooling/verify-m4.py`, execution cb30abca-46a3-4f99-9ed6-5e3557d0066d: exit 1, 67.224 s, DB/cleanup/graphs pass, current types child exit 1; parent не сохранил подробную причину. Не засчитывается.
- Изолированный повтор current `tooling/verify-types.py`, execution 47ac079d-40a8-4139-a8ea-c3a95c841bb1: exit 0, 59.333 s. Причина первой ошибки не установлена; fresh полный run обязателен.
- API/архитектурная документация актуализирована; examples/tasks/README.md уже содержит M4 runtime/CLI/verify instructions и входит в frozen A2 manifest, поэтому оставлен неизменным. Human DX not measured. Milestone A unchecked.

- Вторая полная попытка execution 02c27b6a-d14a-4bbe-8a08-eba9a2801595: exit 1, 32.034 s, остановка на test-negative-gates.py. Изолированный повтор negative gate (218729ce-4e10-4528-aba0-e95aa4d2c71b) exit 0, 9.638 s; оба intended mutant failures подтверждены. Причина полной ошибки не установлена. Никаких skip/retry внутри gate.
- Для дальнейшей диагностики добавлен bounded failure_summary (only normalized categories/known command/exit codes, no raw child output or credentials), включая nested mutation failures; gate-runner regression 7/7 PASS. Non-doc source/lock/manifest digest после изменения 927e4a6e73d2b6a185bec6387431e7d2a7722d40ceb743379c12ddb36a7c58b3 (445 paths, sorted path+NUL+bytes+NUL; excludes *.md and research/profile-a/evidence/). Frozen A2 source integrity PASS.

- Первый успешный полный strict M4: execution ad40eb3f-e74b-45fc-a3a5-98f0e5ed57ea, exit 0, no signal, 17:25:46–17:34:54 UTC (547.291 s включая preflight gate-runner tests/git diff). Все stages в verify-m4.py обязательны; stdout частично фильтруется connector, exit независимо подтверждён. Non-doc source/lock/manifest digest 927e4a6e73d2b6a185bec6387431e7d2a7722d40ceb743379c12ddb36a7c58b3 unchanged. Второй clean strict обязателен.

- Второй независимый полный strict M4: execution 7308d2fc-d428-4644-906f-4b09800d613b, exit 0, no signal, 17:35:10–17:44:40 UTC (570.066 s). Все стадии mandatory, включая historical M3, current DB/types/M1/M2, Profile A 54/54 и A3–A5 replay с точными frozen source manifests. Оба полных успешных прогона подтвердили неизменный non-doc digest 927e4a6e73d2b6a185bec6387431e7d2a7722d40ceb743379c12ddb36a7c58b3, 445 paths.
- Tasks 19–20 accepted technically. Docs synchronized, frozen examples/tasks/README.md deliberately unchanged, no logging/global DB changes, no commit. Milestone A unchecked, human DX not measured. Recommendation narrow, M5 not started.

- 30.11.2026: user approved final M4 commit; M4 closed at this checkpoint, 20/20. Milestone A remains separate, M5 not started.

- Milestone A (30.11.2026): explicit user decision NARROW, provisional until personal application experience. M4 commit 53efe09, no subjective DX claim, no M5 work. See implementation-plan.md §7.2 and research/evaluation.md.
