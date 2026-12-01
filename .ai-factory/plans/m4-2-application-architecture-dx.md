# M4.2 — Application Architecture & Developer Experience

Branch: master
Created: 2026-12-01
Baseline: 11d41a7
Progress: 4/20

## Original Request

Начинаем M4.2 — Application Architecture & Developer Experience.

- MVC с опциональными Services, Repositories и DTO.
- Привычная структура приложения по аналогии с Laravel.
- Разделение PHP и Vue по app/ и resources/.
- Чистые стартовые шаблоны без демонстрационного Tasks.
- Упрощение bootstrap, конфигурации и регистрации страниц.
- Dev-диагностика исключений.
- Команды bake make:\*.
- Документация для разработчика.

Правила стиля PHP:

- Глобальные классы через FQN (`\LogicException`, `\Throwable`, `\Closure`), без use.
- Обычные комментарии через /\* \*/, PHPDoc только для документации типов и контрактов.
- Сложные условия if разбивать по строкам, дешёвые проверки выполнять раньше дорогих.
- При необходимости выносить сложные условия в приватные методы с понятными названиями.
- Пробелы вокруг оператора конкатенации.
- Без встроенного логирования.

Закрепить правила в проектных артефактах и настройках форматтера.



Сначала изучить текущую реализацию и составить подробный $aif-plan.

## Settings

- full; Testing: yes; Docs: yes; Logging: none для каждой задачи. Master, create_branches: false; review → fix → verify → commit по checkpoint. Без push/tag/publish.
- Milestone A: NARROW. M4.1 publication/security tasks не закрывать автоматически. Не начинать M5, auth, ORM, queue, SSR, production deployment. Не менять глобальное окружение и другие приложения.
- Сохранить модульность, metadata-only declare(), границы безопасности и историческое evidence M4. Новые API поверх проверенных primitives. Не переписывать frozen fixtures/lockfiles.
- PHP ^8.6 для текущих starters; stable compatible deps. Без logger, LogModule, Monolog как прямой зависимости, LOG_LEVEL, runtime logs. Исключения, CLI/test output, инспекция допустимы.

## Roadmap Linkage

Milestone: "M4.2 — Application Architecture & Developer Experience"
Rationale: прикладная эргономика перед реальным локальным использованием, не расширение scope M5.

## Аудит baseline

Прочитаны tracked tree и ключевые реализации, тесты при планировании не запускались. Master был чистый.
- Vue starter содержит Tasks, migration, TaskApplication/TaskPageRenderer и /tasks; Welcome уже независима от DB. examples/tasks отдельно содержит действующий интеграционный сценарий.
- App\\ => src/ в обоих шаблонах; Vite, glob Pages, tsconfig и GeneratedFiles::synchronize привязаны к src; последний защищает owned files, symlinks и hardlinks.
- Bootstrap и typegen используют TaskApplication, конфигурация TASKS_*, public/index.php вручную связывает SessionBoundary и ConnectionLifecycle.
- PageRegistry валидирует и замораживает contracts; type-exports.php дублирует выбранные pages/routes/types.
- Bake::application(root, vue) содержит команды в одном классе; dev выводит /tasks, передаёт TASKS_VITE_ORIGIN; migrate связан с vue. Installer Project.php фильтрует TASKS_DB_*, sloyka-browser.mjs проверяет /tasks.
- ErrorMapper скрывает исключения; HttpKernelFactory перехватывает их раньше HttpEntrypoint, serve() имеет отдельную границу bootstrap/SAPI.
- PHP-CS-Fixer уже задаёт PSR12, strict_types, concat_space, short arrays; finder ограничен packages/tests/examples, installer и bake требуют проверки.

## Целевая структура (предложение, подтвердить spike)

```text
app/
  Http/Controllers/
  Http/Middleware/       # по необходимости
  Models/                # plain PHP, не ORM
  Services/              # опционально
  Repositories/          # опционально
  DTO/                   # опционально
bootstrap/app.php
config/app.php
config/database.php      # DB capability
config/frontend.php      # Vue capability
routes/web.php
routes/pages.php         # если нужен отдельный explicit registry
resources/js/app.ts
resources/js/Pages/Welcome.vue
resources/js/Components/
resources/js/generated/
resources/css/main.css
database/migrations/     # без demo migration
public/index.php
storage/
bake
composer.json
package.json             # Vue only
vite.config.ts
tsconfig.json
router.php
README.md
```

App\\ maps to app/. Controller переводит HTTP в операцию/результат, Vue — View, Model — предметное состояние/поведение. Services для нетривиальных use cases, repositories для нужной изоляции persistence, DTO/typed props для границ. Не навязывать ORM, base classes, interfaces, пустые слои, service locator, сканирование и DDD. PHP authority, explicit modules, PageProps и TS contracts сохраняются. HTTP preset PHP-only; Vue preset сохраняет существующие DB/session capabilities, но без обязательной настройки БД для Welcome. Не вводить новую матрицу presets.

Предлагаемые команды: php bake make:controller HomeController; make:middleware, make:model, make:service, make:repository, make:dto, make:page Dashboard/Index. make:migration только при доказанной пользе и безопасной native Doctrine интеграции. Не редактировать PHP routes автоматически; показывать точные следующие шаги.

Конфигурация: определить единый namespace env (SLOYKA_* либо APP_*/DB_*), explicit environment profile > ignored local config > defaults, без обязательного dotenv. Dev diagnostics только explicit local opt-in и проверка loopback, production opaque. DB runtime/owner credentials раздельно, no implicit connection/migration. Legacy local consumers — документированная миграция, не менять их автоматически.

## Commit Plan

- Commit 1 (Tasks 1–4): "docs: define application architecture and PHP style"
- Commit 2 (Tasks 5–8): "feat: simplify bootstrap and frontend contracts"
- Commit 3 (Tasks 9–11): "feat: provide clean HTTP and Vue starters"
- Commit 4 (Tasks 12–14): "feat: add Bake application generators"
- Commit 5 (Tasks 15–17): "feat: add safe local exception diagnostics"
- Commit 6 (Tasks 18–20): "test: verify application DX and document Sloyka"

## Tasks

### Фаза 1 — Архитектурный контракт и стиль

- [x] Task 1: Baseline/inventory. Files: packages, installer/templates, examples, tooling/verify-sloyka*.py, manifests. Зафиксировать HEAD, версии, exact dependency graphs, все TASKS/path/manifest/env coupling, существующие composer test/analyse/style:check и distribution/installer gates (проверить --help). Исторический strict M4 только на archive, если доступны prerequisites. Gate: baseline evidence, existing failures отдельно, не ослаблять tests. Отдельно зафиксировать PHP support matrix: packages/core/http/routing/frontend/session/database/types ^8.5, console/installer/starters ^8.6; root Composer platform 8.5.0. Проверить реальные executable, root lock, старые и актуальные dist graphs; не повышать baseline низкоуровневых пакетов из-за CLI. Исторический PHP-CS-Fixer запускался на 8.5.13; выбрать совместимый PHP для formatter без отключения platform checks. Снять baseline current strict release runner и installer отдельно. Logging: none.
  - Evidence baseline 01.12.2026, HEAD 11d41a76468eb8f3c2d2049d64ab7ec260919b7c: PHP 8.6.0; PHP 8.5.13 для PHP-CS-Fixer; Composer 2.11.1; Bun 1.4.5; PostgreSQL 17.12. composer test exit 0 (256 tests / 837 assertions; upstream Spatie spl_object_hash deprecation PHP 8.6), analyse exit 1 (два missingType.iterableValue в Bake::execute), style:check exit 8 (форматирование Bake.php). Это исходные дефекты, не регрессия M4.2.
  - Baseline local ZIP gates: verify-sloyka-dist.py PASS core 5/0, http 21/0, frontend 22/0, database 10/0, tasks 33/26, aggregate 43/0 (runtime/dev); deterministic 7 module archives. verify-sloyka-installer.py PASS (оба presets, no-db Welcome, PTY, cancellation, env isolation); verify-sloyka-release.py PASS PHP 8.6 HTTP/Vue ZIP/no-dev/audit и browser create/restart. Эти scripts не обрабатывают --help как help, поэтому фактически запустились. Следующий вызов verify-m4.py --help начал current M4, остановлен SIGTERM после test-cluster PASS; не считать историческим strict PASS. Frozen archived M4 53efe09 не повторялся на этом checkpoint; historical evidence остаётся неизменным, supplementary rerun на Task 19.
  - Coupling inventory: installer/distribution.json, installer/src/{Project,Template}.php, installer/bin/sloyka, both starter composer/autoload/bootstrap/public/routes/bake; Vue config/database.php, src/Task*, src/Pages, src/app.ts, src/css, src/generated, type-exports.php, pages.php, vite.config.ts, tsconfig.json, package.json, bin/{migrate,types-generate}, migrations and README; packages/console/src/Bake.php, frontend/ViteConfig.php, types/GeneratedFiles.php; tooling/{verify-sloyka-installer,verify-sloyka-release,verify-sloyka-dist,sloyka-browser,tasks-db} and dist allowlists. Legacy defaults and historical fixtures remain; no package PHP baseline change.

- [x] Task 2: ADR архитектуры (depends on 1). Files: architecture.md, developer-experience.md, docs/adr/0008-application-architecture.md, DESCRIPTION.md. Утвердить paths, namespaces, обязанности слоёв, минимальный HTTP/Vue route→controller→PageResult→Vue, без ORM/обязательных абстракций; описать compatibility/migration прежних локальных consumers. Gate: единая схема, явная композиция, no framework-wide MVC rewrite. Синхронизировать ADR с уже существующими docs/adr/0001–0007 и implementation-plan.md; закрепить, что app/ и resources/ относятся к consumer, packages/*/src остаются. Не вводить framework-wide Application namespace. Уточнить, какие файлы нужны именно HTTP и Vue; не создавать пустые папки, если их не использует CLI. Logging: none.
- [x] Task 3: Composition spike (depends on 1,2). Files: disposable fixture/tests, ADR. Compare existing modules + thin app bootstrap versus composition helper; explicit PageRegistry vs route/page declaration helper. Preserve typed PageProps, dynamic page handlers, duplicate/unknown/mismatch checks and explicit export selection. Verify declare() without DB/session/Vite assets, actual GET and Inertia navigation. Choose smallest API, exact signatures, count required files/registrations; avoid scan/reflection/implicit exports. Gate: working vertical slice, no hypothetical API. В spike сначала использовать существующий RoutingModule(resultResolver: InertiaRenderer::class): InertiaRenderer уже implements ResultResolver и поддерживает literal pages. Не писать новый resolver для Welcome. Выбрать минимальный composition API и точные env/config names до Tasks 5–6; допускается оставить routes/pages.php раздельными. DeclarationExports::select запрещает literal page в typed exports и требует отдельно exported DTO: сохранить это, проверить empty ExportSelection и typed page. Не связывать Routing с Frontend или Types напрямую. Logging: none.
  - Evidence: ADR 0008 composition spike; existing ApplicationBuilder + InertiaRenderer, 4 tests / 26 assertions (PHP 8.6 exit 0; same upstream deprecation). Named routes and supported asciiSlug constraint; literal pages not typed; explicit new Vite entry; DB/session/build-free declarations. No new runtime abstraction. Config names and SLOYKASID cookie fixed in ADR; next tasks consume this contract.

- [x] Task 4: PHP conventions and formatter (depends on 1,2). Files: AGENTS.md, .ai-factory/{RULES.md,rules/base.md,DESCRIPTION.md}, .php-cs-fixer.dist.php, style fixtures. FQN global classes/interfaces/traits/enums (\\Throwable, \\Closure, \\LogicException) in code/types, namespaced classes imported normally; no confusion with functions/constants. Ordinary comments /* ... */, PHPDoc for generics/array shapes/callables/type and contract docs only; no conversion of meaningful annotations. concat_space one. Complex if multiline, operators on new lines, cheap checks before expensive only if semantically equivalent, preserve short-circuit and side effects; use named private predicates where clearer. Check actual fixer rule availability (global_namespace_import import_classes false, comment/docblock rules), positive/negative fixtures; avoid sweeping risky rules; manual review for cost/readability and narrow token check where useful. Extend finder to installer source/templates, extensionless bake/bin/sloyka and owned root config; exclude vendor/node_modules/build/cache/frozen evidence. Verify PHP 8.6 compatibility, idempotent format, lint/static/test green. Separate style-only diff from behavior. Gate: rules documented, supported automatic checks enforced. Учитывать PHPDoc @internal/@deprecated/@phpstan-impure и прочие семантические аннотации: не превращать их в обычный комментарий. Проверить PHP-CS-Fixer global_namespace_import и single_line_comment_style/phpdoc_to_comment на маленьких fixtures перед применением, включая global namespace, attributes, class strings, catch/union/intersection и executable shebang. Не превращать use function DI\\* в FQN. Стиль старых examples допускает лишь изменения вне frozen evidence; style-only commit перед любыми функциональными изменениями. Не распространять formatter на vendor или сгенерированный TS. Для consumer README документировать тот же стиль; не добавлять обязательный formatter в runtime. Logging: none.

  - Evidence Task 4: rules in AGENTS.md, RULES.md, rules/base.md, DESCRIPTION.md and starter READMEs; PHP-CS-Fixer global_namespace_import + no_unused_imports + two project-local token fixers (ordinary block comments, unimported global class references in global scripts). Preserve annotations/directives/strings/shebang, fixtures cover alias, union/intersection, attribute, catch and class-string contexts. Complex guards formatted without changing operand order, except TaskId cheap length guard moved before regex after string check. Semantic ordering and exceptional aliases remain review requirements.
  - Existing Bake PHPStan missing iterable types fixed by type PHPDoc (no behavior change). Current PHPUnit PHP 8.6: 263 tests / 889 assertions exit 0, same upstream Spatie deprecation; PHP 8.5: 263 tests / 889 assertions exit 0; PHPStan level 8 exit 0; PHP-CS-Fixer 3.95.32 on PHP 8.5.13 dry-run exit 0/idempotent; PHP lint 160 own PHP files passed; frozen A1/A2 digests PASS; git diff --check PASS. PHP-CS-Fixer rejects PHP 8.6 syntax version; no bypass, documented compatible PHP 8.5 invocation. Baseline ZIP/release gates in Task 1 concern HEAD 11d41a7, not uncommitted changes. Current checkpoint ready for review, no commit/push.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2 — Bootstrap, config, страницы

- [ ] Task 5: Single composition root (depends on 3,4). Files: bootstrap/app.php, public/index.php, bin/types-generate; core ApplicationBuilder only if spike justifies. One builder for HTTP and typegen, separate declare/build, explicit modules and user bindings. Simplify SessionBoundary/ConnectionLifecycle orchestration with optional module or app helper, no Core imports of HTTP/DB/Frontend. Ensure finally close on failure, one prepare/send, request isolation, no global state. Tests: existing SAPI/metadata, module omission, DB-free boot, cleanup. Gate: no TaskApplication in starter. ConnectionLifecycle::close() marks graph closed permanently, rollback loop owns transaction cleanup; do not cache Application across requests or resolve Connection while closing. Verify failure of session boundary before next(), bootstrap exceptions, rollback/close failure, one graph per request. Preserve RequestTransport original request and prepared-response invariants. Introduce no new Core dependency. Logging: none.
- [ ] Task 6: Config contract (depends on 5). Files: config/{app,database,frontend}.php, bootstrap, installer/src/{Project,Template}.php, Bake dev, bin/migrate. Define env names and precedence, validate ports/hosts/paths/debug, secret-free samples, runtime/owner DB separation, preserve all-or-nothing explicit DB profile. No silent fallback/mixed credentials; DB connection lazy; no DB typegen; migration explicit owner. Test invalid/missing/env/local profile, install skip DB, subprocess env sanitization and CLI parity; legacy naming documented. Gate: no TASKS_* in new starter/console. Inventory SLOYKA_PHP_BINARY/PORT/VITE_PORT used by package.json dev scripts and legacy TASKS_*; do not sanitize away required runner vars. New subprocess environment strips inherited old/new DB profile, debug and dev-origin variables from installer build/typegen; preserve Composer allowlist. Use names frozen in ADR 0008 (SLOYKA_APP_DEBUG, SLOYKA_VITE_ORIGIN, SLOYKA_SESSION_DIR, SLOYKA_DB_*; explicit SLOYKASID cookie), bool parser and owner/runtime profile semantics, explicitly reject ambiguous mixed legacy/new profile rather than selecting silently. Keep existing env contract for existing apps via explicit compatibility adapter only if needed. No dotenv package unless justified. Document pdo_pgsql required by current Vue preset even without live DB. Logging: none.
- [ ] Task 7: Page registration/results (depends on 3,5). Files: frontend PageRegistry/FrontendModule/InertiaRenderer/Page, routing, routes/{web,pages}.php, tests/Contract/Frontend. Chosen explicit minimal DSL, freeze metadata and typed props; default basic PageResult renderer without TaskPageRenderer. CSRF/flash only opt-in via existing boundaries, no implicit exports. Test literal Welcome, typed page, unknown/duplicate/mismatch, redirect/validation and full Inertia headers. Gate: clear recipe with no filesystem auto-discovery. Reuse InertiaRenderer directly for basic PageResult (no new resolver). Keep custom ResultResolver support and existing typed PageRegistry+DeclarationExports metadata; leave literal Welcome out of typed page exports, optionally export named home route explicitly. Prove CSRF/flash existing Tasks behavior independent of starter. If no simpler DSL is proven, retain existing explicit pages.php and document the reason. Logging: none.
- [ ] Task 8: Resource paths/typegen (depends on 5,7). Files: types GeneratedFiles/ContractGenerator/ExportSelection, frontend Vite*, starter JS/Vite/tsconfig/type-exports. Explicit relative generated directory (retain src/generated default for legacy callers); validate each path component, reject absolute/traversal/symlinks/hardlinks/nonowned files, preserve prevalidation and atomic per-file writes, read-only --check. Update manifest entry and PHP resolver, glob/imports/CSS. Verify stable three generated files, TS build/typecheck/HMR, stale detection, legacy fixtures, no DB needed. Gate: M3 contracts unchanged. Pass explicit ViteConfig entry resources/js/app.ts rather than change legacy default src/app.ts. Coordinate GeneratedFiles target with export script (including legacy signature synchronize(root, files, check)), Vite manifest, CSS relative imports, tsconfig include and generated imports. Tests cover both old/new root paths, missing parent vs symlink at resources/js, nonowned files, no writes on --check, no partially changed output on invalid input. No blanket recursive scanning. Logging: none.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3 — Clean starters

- [ ] Task 9: HTTP starter (depends on 4–6). Files: installer/templates/http/**, consumer tests. App PSR-4 app/, bootstrap/app.php, routes/web.php, root endpoint with simple HomeController or direct route per ADR; no demo Greeting/ResponseHeader unless needed. Minimal public/router/bake, no Vue/DB/session deps, no artificial empty folders. Gate: independent clean install, 200 root/404/405, no Bun, no checkout refs. Keep HTTP distribution manifest in sync in the same task as path changes; actual standalone install must be green at checkpoint, not wait for Task 11. Verify no Vue/types/DB/session package dependencies, composer scripts and Bake serve with new root route. Logging: none.
- [ ] Task 10: Vue starter (depends on 6–8). Files: installer/templates/vue/**. Minimal Nuxt UI Welcome, no Tasks routes, migration, business classes, generated exports, links or CSRF renderer. Keep existing DB/session capability explicit, empty migrations, no connection needed for root/build/typegen; update paths/manifest/locks/ignore. Test clean install without DB, HMR, production build with Vite off, 404, navigation, new typed page and separate disposable DB test. Gate: no Tasks leftovers in distributed starters. Move migration discovery to database/migrations and namespace App\\Migrations via explicit Doctrine config (autoload if needed). Remove task_migrations.versions coupling: select documented app-specific metadata table/schema, explicit owner provisioning and existing safe role separation; do not silently create schema or migrate existing databases. Ensure empty migrations dir survives ZIP/allowlist (explicit mkdir in installer or tracked placeholder, not a demo migration). Test migrate:status/sync/dry-run and a disposable user-created migration with dedicated owner/runtime roles. Update installer/distribution.json together with template changes. Verify Vue installed app without DB environment, incl generated empty exports, HTTP and actual browser. Logging: none.
- [ ] Task 11: Installer/distribution (depends on 9,10). Files: installer/src/{Project,Template}.php, bin/sloyka, tooling/{build-sloyka-dist.py,sloyka-installer-dist.py,sloyka-browser.mjs,verify-sloyka-installer.py,verify-sloyka-release.py,test-sloyka-dist.py,test-sloyka-installer-dist.py}. Update allowlists, copy/paths/env sanitization, wizard and next URL. Preserve stage ownership, cancellation, no overwrite, noninteractive and failed subprocess behavior. Split fresh starter smoke from Tasks integration in examples/tasks or independent fixture; retain CRUD/validation/CSRF/restart tests. Gate: external ZIP registry install both presets, no root vendor/symlink, / works without DB, Tasks suite green. Files additionally installer/distribution.json and tooling/tasks-db.py only via new independent fixture adapter; never change frozen M4 fixture/schema. Template::files/regularFile and Project stage mkdir/copy are strict allowlist consumers; test exact file list, executable modes, dotfiles, no duplicate entries, ignored runtime dirs, --no-install, ZIP package and template. Preserve owner-controlled staging and fail-closed paths. Separate release-shaped consumer acceptance from actual publication; no version bump/tag/registry writes. Confirm package constraints resolve a coherent local release fixture, not a mix of old public packages and new templates. Do not copy examples/tasks into installed consumer as fallback. Logging: none.

<!-- Commit checkpoint: tasks 9-11 -->

### Фаза 4 — Bake generators

- [ ] Task 12: CLI architecture (depends on 2,5,11). Files: packages/console/src/Bake.php, focused Commands/Generators if needed, README, tests/Integration/Console. Extract commands by responsibility without changing pcntl signal/exit behavior, explicit capabilities not Vue=DB, compatibility of Bake::application or documented shim. Freeze command list, arguments, suffixes, exit codes and help; no DB for make/help/list, no process supervisor. Gate: existing serve/dev/types/migrate work, HTTP excludes unsupported commands. Scope structural CLI refactor to existing commands; Task 6 owns minimal env/root URL compatibility before this task, Task 12 consumes that contract. Preserve public Bake::application(root, vue) for existing callers, distinguish explicit command capabilities and package availability without reading live DB. Avoid additional package or registry abstractions. Keep signal/exit behavior of pcntl_exec; no shell interpolation. Logging: none.
- [ ] Task 13: PHP generators (depends on 4,12). Files: console command classes/stubs, filesystem generator, tests. make:controller/middleware/model/service/repository/dto; plain PHP, correct real signatures, no fake properties or mandatory interfaces. Nested names map to allowed App dirs, validate identifiers/reserved words, reject absolute/traversal/symlinks/hardlinks/case collisions/existing files, atomic no-clobber creation, cleanup owned partials only. No --force default. Test nested names, invalid/path escape, write failure, lint/autoload/static check, noninteractive. Gate: usable code, no DB or outside-root writes. Use owner-controlled root policy consistent with installer; explicitly document threat model (no claim of race-proof behavior in hostile concurrently writable directories in portable PHP). Reject symlink ancestors, use exclusive creation (fopen x) and check identity/ownership, no overwrite even for dangling links; limit name/path lengths, normalize separator only per documented grammar, check case collisions on case-sensitive and case-insensitive FS. Controller/middleware stubs must be invokable/handle with current actual interfaces. Test generated classes using Composer autoload in installed project, not just PHP lint. Logging: none.
- [ ] Task 14: Vue page generator (depends on 7,8,12,13). Files: console make:page, Vue stub, tests. Generate resources/js/Pages/<name>.vue with minimal Vue/Nuxt UI conventions, safe path and no overwrite. Typed props only through tested explicit exports; no implicit PHP route edits; output exact next steps for route, PageRegistry and types:generate. Test HTTP profile unavailable, nested names, invalid paths/collisions, Vue build/typecheck. Gate: clean starter → make:controller/make:page → explicit registration → GET/Inertia without DB. Для make:page обязательны хотя бы проверка существующего PageRegistry и реальный переход между двумя страницами в browser, в том числе production build. Не генерировать typed exports для literal page: если типизированный сценарий выбран, отдельный DTO implements PageProps и explicit ExportSelection должны пройти существующий DeclarationExports::select. Не обещать автоматическую регистрацию. Logging: none.

<!-- Commit checkpoint: tasks 12-14 -->

### Фаза 5 — Dev exception diagnostics

- [ ] Task 15: Diagnostic policy & boundary design (depends on 5,6). Files: packages/http/src/{ErrorMapper,HttpEntrypoint,HttpModule}.php, routing HttpKernelFactory.php, ADR. Trace bootstrap/DI/controller/middleware/renderer/session/DB/prepare errors. Choose single explicit policy/renderer shared by Symfony listener and outer SAPI boundary. Production default opaque; preserve 400/404/405 classification, Allow/HEAD semantics, valid Inertia contract, validation/redirect flow. Dev opt-in only via explicit local config and verified loopback transport (not forwarded/Host trust). Evaluate upstream ErrorHandler only with minimal deps and guaranteed sanitization. Gate: threat model and failing tests before implementation. HttpKernelFactory::create формирует listener KernelEvents::EXCEPTION, HttpModule регистрирует HttpEntrypoint и RoutingModule создаёт kernel через DI. Зафиксировать способ передачи одной policy без изменения optional graph и без request-global state; bootstrap before build требует explicit trusted policy in entrypoint (иначе neutral 500). Не доверять Request::getClientIp при возможной proxy конфигурации; проверять direct transport, document no reverse proxy debug. Define exact HTML error response for Inertia (non-Inertia 500 modal or full page, no fabricated successful X-Inertia response), no-store and HEAD behavior. No debug toggle exposed via request. Logging: none.
- [ ] Task 16: Implement local exception response (depends on 15). Files: HTTP policy/renderer, routing factory, SAPI entrypoint, test fixtures. Useful exception class, safely filtered message or generic fallback, project-relative file/line, bounded stack frames without arguments. Escape HTML/control chars; no raw request/env/body/headers, SQL credentials, DSN, config values or tokens; unknown messages not assumed safe. Renderer failure falls back to neutral 500; no recursion, preserve single send and buffer cleanup. Test real SAPI/direct handle, controller/DI/bootstrap/middleware/prepare, renderer failure, HEAD, malformed input, Inertia request, nonlocal/forwarded header gating, secrets and XSS. Bootstrap before trusted config uses safe fallback. Gate: actionable local diagnostics and no sensitive content. Разделить разрешённые для вывода диагностические данные и arbitrary exception messages: raw message/trace args/previous exception dumps запрещены, безопасные типы ошибок и controlled public messages whitelist, source location project-relative only. Тесты подставляют canary values в DB error, request, exception message, paths и nested exceptions, проверяют body/headers/CLI, no-store, bounded output; production remains neutral. SAPI serve catch должен учитывать bootstrap and assertClean failures, not leak diagnostic error while restoring output/header state. Check renderer itself throwing, session cleanup failures, 400 mapping unaffected. Logging: none.
- [ ] Task 17: Local runner wiring (depends on 6,12,16). Files: Bake serve/dev, config/app.php, public entrypoint, docs. Local loopback-only process explicitly enables dev mode or flag per ADR, direct production SAPI defaults false; no enable from Vite origin/APP_ENV alone or query/cookie. Preserve exit codes, no public dev server. Test invalid config, env precedence, production-like request, HTML/JSON/HEAD/Inertia responses, dev off on build/runtime. Gate: reproducible diagnostic examples without secrets or logs. Контракт конфигурации из Tasks 3,6 и capability registration Task 12 использовать без повторного проектирования. Test actual Bake dev Bun child and standalone serve, ensure explicit dev policy propagated only to PHP process, normal php -S/public/index.php and built assets do not imply debug. Do not remove inherited env blindly in legacy consumers; document separate runner and installer env scopes. Logging: none.

<!-- Commit checkpoint: tasks 15-17 -->

### Фаза 6 — Docs and strict verification

- [ ] Task 18: Developer handbook (depends on 9–17). Files: README.md, docs/new-project.md, docs/application-architecture.md, docs/developer-guide.md, console/installer/starter READMEs. Actual installer, tree/folder roles, routes/controller/model/optional layers, DI, DTO/PageProps/TS, Vue/Nuxt UI, DB owner migrations, env precedence, local exceptions, Bake examples, generate page, production-like build (not production-ready), style and migration from src layout/old env/generated paths. Link examples/tasks separately. Verify copyable commands in disposable app and links. Gate: docs match API, no Tasks as default. Разделить README краткий quickstart и handbook; документировать реально проверенные exact paths, env names, migration metadata/roles, compatible PHP package versions and formatter executable, literal vs typed page examples. Add short checklist old src layout migration with no automatic migration tool. Не заявлять, что make:model предоставляет ORM, make:page automatically registers routes, или Vue preset не требует ext-pdo_pgsql. Logging: none.
- [ ] Task 19: Strict M4.2 gate (depends on 1–18). Files: tooling/verify-m4-2.py or dedicated mode of current gates, tests/evidence. composer test/analyse/style:check and lint including executable templates; two independent fresh external release-shaped ZIP installs of each preset, composer validate/locks/graphs/audit, Bun frozen install/build/typecheck/HMR, types --check/stale/no DB, generator invalid-path and exception policy tests, Tasks browser CRUD/CSRF/persistence with owned disposable PostgreSQL, existing M1–M3 contracts, historical strict M4 archive when prerequisites permit. Verify no root checkout/vendor dependency, no implicit DB connection on root/typegen, no new log facilities, optional graphs preserved. Record commands/versions/exit codes, cleanup owned resources only; missing mandatory checks cannot count as PASS. Gate: all mandatory checks green. Define strict mandatory gates before implementation: root PHPUnit/PHPStan/formatter, fresh HTTP and Vue installer/release tests, new-layout generation/browser/error/migration tests, existing current examples/tasks regression, low-level optional graphs and compatibility. Historical frozen M4 evidence must stay unchanged; archive rerun when prerequisites exist is supplementary and separately labelled SKIP otherwise, not contradictory mandatory PASS. Use existing tooling/verify-sloyka-{dist,installer,release}.py where possible; named dedicated wrapper only for orchestration. Verify current changes to core on declared PHP ^8.5 and new consumers on ^8.6; record formatter PHP separately. Missing mandatory gate => BLOCKED, never PASS. Exercise no-config / no-db startup with DB config sentinel that throws on resolution, not merely absent server. Logging: none.
- [ ] Task 20: Final review, fix, verify, synchronize (depends on 19). Files: plan, ROADMAP.md, implementation-plan.md, architecture.md, developer-experience.md, DESCRIPTION.md, ADR/docs. Review API, file ownership, boundaries/security, style and docs; fix material findings, rerun affected tests and full strict gate, record actual evidence/checklist. No fake completion of M4.1/public release, keep NARROW and known limitations. Gate: final review no blockers, strict verification PASS, docs synchronized, clean tree after commit. Update canonical implementation-plan.md with M4.2 linkage/status and evidence, reconcile only relevant stale description/architecture facts (e.g. actual PHP support matrix); no change to unrelated milestone history. Keep completed checks truthful, confirm 20/20 only after final acceptance. Review plan's original request and project rules, no embedded logging. User approval for final commit follows normal checkpoint workflow. Logging: none.

<!-- Commit checkpoint: tasks 18-20 -->

## Acceptance / out of scope

- Both independent starters install; clean app/resources structure and no Tasks feature; examples/tasks remains regression coverage.
- First page works without DB; simple bootstrap, explicit modules/config and inspectable typed contracts.
- Safe make:* outputs valid understandable code; no overwrite, escape or required empty layers.
- Local exception response useful; production remains neutral, no secrets/logging.
- PHP style codified in project artifacts, supported formatter rules and review criteria. No historical evidence rewrite.
- No Laravel runtime dependency, ORM, auto-discovery magic, new auth/queue/SSR, rewrite of existing apps, broad release/publication or global environment change. No change solely to imitate Laravel.
- M4.2 verifies reproducible developer workflow, not proof that Sloyka beats Laravel in DX. Personal real-project assessment remains separate.
