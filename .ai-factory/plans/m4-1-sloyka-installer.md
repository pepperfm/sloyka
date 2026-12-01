# M4.1 — Sloyka: project installer и первая публичная дистрибуция

Branch: master
Created: 2026-11-30
Baseline: 24ee552 (M4 closed, Milestone A NARROW).

## Цель

Название Sloyka / Слойка, целевой GitHub pepperfm/sloyka, Composer pepperfm/sloyka и installer. Пользователь разрешил публичную публикацию. Цель: воспроизводимое создание нового локального PHP-first приложения одной командой, с приятным CLI и без ручной правки path repositories. Это ограниченное продолжение NARROW, не GO на M5. Публичный experimental 0.1.0, без заявлений о production readiness. Текущие факты: GitHub gh авторизован как pepperfm, на момент планирования remote отсутствовал; repo pepperfm/sloyka и точные Packagist pepperfm/{sloyka,sloyka-core,sloyka-app,sloyka-installer} вернули 404 30.11.2026 (не гарантия резервирования). Корневой manifest — project dev harness, 7 внутренних пакетов, локальные path repos, proprietary license. Packagist требует composer.json в корне репозитория пакета. Публичная видимость одобрена; лицензия отдельно не согласована (предложение MIT, не менять до подтверждения).

## Settings

- full; testing yes; docs yes; Logging: none для всех задач. Master, без новых локальных веток/worktrees; checkpoint implement → review → fix → verify → commit. Development repository уже опубликован по прежнему разрешению. Пользователь затем явно запретил дальнейшие публикации: никаких push/tag/package release без нового решения, даже после pre-release gates. Packagist submit выполняет пользователь. Не устанавливать глобальные пакеты в окружение пользователя; global CLI проверять в disposable COMPOSER_HOME. Не менять другие проекты, global PostgreSQL или SSH settings.
- PHP ^8.5, PHP 8.6 текущий, Composer 2.11.1, Bun 1.4.5, PostgreSQL 17.12. Новые deps latest compatible stable после проб и audit, без --ignore-platform-reqs и prerelease. Framework runtime не зависит от installer/TUI.
- M4 evidence/frozen A1/A2/A3–A5 и исторические lockfiles не переписывать. M4 strict на архиве 53efe09 (зафиксированный baseline), current consumer gates на актуальной реализации; не менять baselines ради rename PASS. Старые Framework PHP namespaces сохраняются в первой итерации (не обязательный rename для бренда); переименование package IDs и namespaces оценить отдельно.
- Без auth/queue/SSR/ORM, production deployment, Windows support claims, PHAR и самообновлялки. Не создавать установщик из тысяч строк собственного terminal UI. Никаких Composer plugins или глобальных post-install side effects.

## Целевой UX (проектный, пока не реализован)

```bash
composer global require pepperfm/sloyka-installer
sloyka new my-app
sloyka new my-app --preset vue --yes --no-interaction
```

Два начальных профиля, основанных на существующих проверенных примерах:
- HTTP — Core/HTTP/Routing, без JS, DB, Session.
- Vue + Nuxt UI + PostgreSQL — PHP/Inertia/Vite/Session/typed contracts, отдельная БД. Для first app можно оставить demo Tasks как opt-in пример либо убрать demo feature в отдельном проверяемом minimal starter. Не создавать матрицу неподтверждённых комбинаций. Опция «пустой fullstack» только если доказана чистая page/route/form интеграция.

В wizard: название/путь (или argv), profile select, Git init toggle, dependency install toggle, DB setup выбор configure only / connect to existing dedicated DB / skip (если skip, понятное сообщение что приложение требует настройки). Preflight: PHP/version/extensions по profile, Composer, Bun только frontend, target dir отсутствует, dependencies available. Итоговый review действий + confirm, progress на Composer/Bun/typegen/build, вывод следующей команды и URL. ANSI/TUI graceful fallback для TERM=dumb/no TTY; --no-interaction требует явных параметров, никогда не ждёт stdin; --help и --version работают без DB. Не предлагать способы auth/ORM/DB, которых нет.

TUI кандидат laravel/prompts (актуальная совместимая stable версия проверяется в Task 4) + Symfony Console (standalone, проверить совместимость с ^8.2). Использовать Symfony Process либо стандартный argv-based process runner, без shell interpolation. Источник: https://packagist.org/packages/laravel/prompts, https://getcomposer.org/doc/articles/vendor-binaries.md, https://getcomposer.org/doc/articles/scripts.md. Composer bin, not plugin. post-create-project-cmd допустим только в application root как одноразовая явная/неинтерактивная подготовка; обычный install/update не должен повторно открывать wizard, делать миграции, менять глобальные настройки или запускать сервисы. Installer и create-project используют одну setup-реализацию, без двойного выполнения.

## Tasks

### Фаза 1 — Упаковка и контракт установки

- [x] Task 1: Release layout spike. Сравнить (A) монорепо + automated split package releases, (B) один публичный aggregate с optional dependencies; измерить реальный Composer graph, no-dev types isolation, cold install и стоимость release. Не создавать вручную 7 независимых поддерживаемых репо. Предпочитать автоматический split если сохраняет доказанные physical module boundaries; aggregate допустим только если не разрушает optional install, явно доказать это. Определить ровно одну release topology и ADR, package IDs, namespace compatibility, source of truth, release version pin/constraints, где лежат installer и starter. Проверить все итоговые имена через registry.
- [ ] Task 2: Security/publication preflight. Проверить весь Git history и tracked tree на credentials, private endpoints, personal/test data, internal project references, upstream code/notices; не переносить secret-bearing history. Проверить licenses всех зависимостей/fixtures, согласовать собственную лицензию и copyright. Не публиковать до решения. Составить allowlist release files, exclude research/test fixtures/private docs from dist where appropriate; не считать export-ignore достаточной защитой публичной Git history. Документировать experimental support.
- [x] Task 3: Freeze distribution contract. Новые manifests и locks только в новой release topology; root dev harness stays dev-only, package IDs соответствуют выбранному бренду, dependency ranges stable; PHP namespace migration не обязательна. Проверить external clean consumer без path repo, root vendor, repository-specific absolute paths и transitive dev deps. Поднять local file/VCS/dist registry fixture без глобальных Composer settings; deterministic versions (0.1.0 test tag only in fixture). Сохранить historical M4 archive runnable.
- [x] Task 4: CLI spike. Проверить Symfony Console + Laravel Prompts (select/confirm/text/spinner/validation, no TTY, SIGINT, terminal width, UTF-8), subprocess progress/cancellation/failures. Выбрать минимальные совместимые stable dependencies, audit, exact lock evidence. Не включать в runtime framework. Зафиксировать wizard flow и command/flags, UX output errors.

### Фаза 2 — Starter и installer

- [x] Task 5: Independent HTTP starter: application root manifest, namespace, bootstrap/routes/controller/public, gitignore, env sample без секретов, readable README, no JS/DB; actual external install + GET 200/404. Сгенерированный проект не зависит от checkout, research tooling или absolute path.
- [x] Task 6: Independent Vue/Nuxt UI/PostgreSQL starter: использовать работающую Tasks composition как основу, no copies of verification harness, route/DTO/typegen/migration scripts с честными именами; решить default demo vs blank through actual smoke. Env explicit, owner/runtime roles, safe local defaults; generated TS checked; exact Bun lock and dev-only migration/types; no implicit JS runtime in PHP serve.
- [x] Task 7: Installer binary via Composer bin. Validate project name/destination (no overwrite, no symlink escape, spaces/Unicode considered, commands argv arrays). Stage project in owned temp adjacent to destination, atomic publish or clear partial state; Ctrl+C/failure does not delete чужие файлы. Pin compatible template release, no arbitrary git clone URL or shell execution. Composer binary proxy works standalone and global via isolated COMPOSER_HOME. Tests for invalid paths, existing dirs, process failure.
- [x] Task 8: TUI and non-interactive mode, summary confirmation, progress, actionable diagnostics. Install Composer/Bun, generate contracts, build/typecheck for Vue profile; Git init optional. DB setup configure-only or skip; explicit connection check/migration in installer excluded by user agreement; never provision or reset DB implicitly, no password in argv/output/history, no credentials committed; skip option leaves clear next steps. Reuse shared installer service for post-create-project hook (only if topology has separate starter package). Verify --no-interaction, failed Composer/Bun, cancel, repeated install, no existing dir overwrite, no secret echo.

### Фаза 3 — Verification и release

- [x] Task 9: Strict installation gate. Fresh isolated install of published-shaped artifacts (no local repositories in consumer), two presets, TUI PTY + non-interactive, actual GET/404, Vue browser create/validation/CSRF/restart on owned disposable DB; production-like build and composer install --no-dev graph, dev CLI excluded where appropriate, audit both Composer/Bun. Test PHP 8.5/8.6 and available POSIX environment, no unsupported OS claims; run historical strict M4 unchanged (two success records from prior M4 remain historical). Test install from release dist ZIP, not symlink or root vendor. Record commands, digests, exit codes.
- [ ] Task 10: Public release docs/security review. README Sloyka, install commands matching actual binary/package names, supported profiles/extensions, license, third-party notices, security contact, 0.x/experimental API and known limits, changelog, release/version procedure. Review installer filesystem/process/credential boundaries and package manifests; confirm public Git history safe. User agrees license and release scope. Do not tag broken package or publish before gates.
- [ ] Task 11: Public development GitHub repository pepperfm/sloyka разрешён заранее; проверить remote, подготовить release topology artifacts и GitHub Actions for deterministic split/tag workflow if chosen. Push approved commits and v0.1.0 only after Task 9/10; dry-run release first. Подготовить точные public package repo URLs для самостоятельного Packagist submit пользователем; не обращаться к его API и не запрашивать credentials. Проверить индексирование после подтверждения пользователем. Configure webhook/auto-update only where explicitly authorized.
- [ ] Task 12: Real post-publication gate. Verify Packagist metadata stable tag, composer global require in isolated home, actual sloyka new two presets from public registry, generated project install/build/typecheck and loopback/browser where applicable, no checkout dependency. Record URLs, versions, package graph, checksums and support caveats. Only then mark release complete; if registry availability/auth blocks, leave status explicit. No M5.

## Acceptance

- Public distribution independently installable, not root dev harness masquerading as library. Runtime boundaries verified; no installer/prompts/transformer dev leakage.
- One clear interactive command with non-TTY fallback, two tested starter profiles, safe cancellation/failure; app independent of framework checkout.
- No changes to existing applications, global services/Composer settings or user data. No logging. Historical M4 intact, strict gates pass.
- Explicit license/notice and public history audit; user approved publication, first tag/indexing and clean install observed, not merely promised.
- NARROW retained; installer usability test is practical next step; no M5/M6/M7 expansion.

## Commit plan

1. Tasks 1–4: research(release): settle Sloyka distribution and installer contracts
2. Tasks 5–8: feat(installer): add interactive project setup
3. Tasks 9–10: test(release): verify standalone Sloyka installation
4. Tasks 11–12: release: publish Sloyka 0.1.0 (actual external result required)

## Development repository publication

30.11.2026 пользователь отдельно разрешил публичный push текущего development repository до реализации installer и оставил Packagist submit за собой. Предварительный scan Git history (25 commits, 1243 named objects) не обнаружил private keys и токенов известных форматов; URI/credential matches относятся к тестовым fixtures. Это pattern-based check, не формальный security audit. Upstream starter notices добавлены отдельно. Собственная лицензия не изменена. Без release tag, без публикации dev harness в Packagist. Task 11 остаётся открытой до готовности release topology, Task 12 до реального install.


## Checkpoint 1 — локальная техническая часть (30.11.2026)

- Tasks 1/3/4: локальные пробы и контракт приняты для следующей итерации. [ADR 0007](../../docs/adr/0007-sloyka-distribution.md): split distribution, семь runtime/dev module roots и installer, namespace Framework сохраняется. Eager aggregate отклонён. Измерены чистые каталоги с warm read-only Composer cache; cold network timing, реальная registry resolution и release sync остаются Task 9/11/12.
- Task 2: предварительный history scan/notice есть; собственная лицензия, полный license audit и allowlist финальных installer/starter artifacts не завершены. Не закрывать Task 2 и не блокировать ею локальные Tasks 5–8. Новых публикаций нет.
- Review/fix: архив из committed blobs, запрет symlinks и collisions, общий изолированный Composer env, PCNTL/POSIX child group with handshake, TERM/KILL and exit confirmation, объявленные extensions и version-specific fallback. После второго review fixtures извлекаются из того же commit; Ctrl+C во всех режимах завершает wizard с 130 до создания child.
- Повторная проверка: CLI execution a09fcf19-6a94-4f04-8841-3da10564a8c4 — exit 0, PHP 8.5 rich PTY, PHP 8.6 fallback, TERM=dumb, cancellation/timeout group cleanup, fresh audit PASS. Первый вариант обработчика Ctrl+C не прошёл: Symfony QuestionHelper повторял вопрос; заменён тип исключения на Symfony Console RuntimeException. Regression/dist/M4 integrity+graph execution 1cb564c7-3752-46ea-a606-f0df0193c65d — exit 0 (4 regression tests, 5 split profiles, aggregate, types). Полный historical M4 strict не перезапускался, он предусмотрен Task 9. Snapshot eda407a, framework sources/locks не изменены.
- Следующий checkpoint Tasks 5–8 после согласованного коммита. No logging, no publication, no M5.

## Checkpoint 2 — installer implementation (30.11.2026)

- Предыдущий checkpoint committed: 154e934. Tasks 5–7 implemented: installer/templates/http, installer/templates/vue (Tasks demo, App namespace, no Playwright/research harness), отдельные package manifest/Bun lock, installer/bin/sloyka, Project, OwnedProcess. Composer bin proxy из локального ZIP в disposable COMPOSER_HOME. Exclusive target mkdir, private staging, incomplete marker; неатомарный перенос, при ошибке файлы сохраняются. No global modifications.
- Task 8 частично: interactive prompts/fallback, non-interactive flags, confirm/summary, dependency execution, Git toggle, config-only/skip DB. Connection-check не реализован, никаких автоматических migrations. Actual installer PTY/cancel during install ещё не подтверждены (spike tests отдельно). Не закрывать Task 8 до review/verification.
- tooling/verify-sloyka-installer.py execution efe934f3-365c-430d-89ae-81feda50b7ed exit 0: global proxy, invalid/existing target, dangling symlink, Unicode/space parent, no-install/DB skip, оба профиля install + HTTP 200/404; Vue types/build/typecheck и реальная миграция disposable PostgreSQL; искусственные ошибки Composer/Bun с сохранённым staging и нетронутым target. Первые прогоны выявили две ошибки теста (экранированный JSON Inertia и shebang fixture), исправлены. Не публичный registry, не strict Task 9.
- Никаких push, tags, publication. Tasks 2,8–12 открыты.

### Checkpoint 2 — review fixes

- H1: project-scoped Composer overrides reset (manifest/vendor/bin, scripts/plugins disabled), user auth/cache/registry preserved; Git overrides stripped, no external templates. Credentials not forwarded to non-Composer commands. Test both profiles with external fake manifest/vendor/bin paths and external bare Git repository, verify unchanged.
- H2: owner-controlled non-group/world-writable parent, private staging/target, device/inode/permissions checks before subprocesses and each rename; exclusive target reservation, preserve partial state, no overwrite in supported local scenario. No claim of atomicity or isolation from concurrent hostile same-UID processes. Shared parent/concurrent destination tests PASS.
- M1: installer uses update only for absent lock, install when present; both resulting local dependency graphs exactly match M4. Do not invent public ZIP URLs or ship fixture file:// locks. Portable starter release locks deferred to Task 9/11 gate before public release; current first resolution is not globally reproducible.
- M2: actual Composer proxy PTY rich PHP 8.5, PHP 8.6 fallback, TERM=dumb cancellation; real installer Ctrl+C/SIGTERM during controlled dependency execution with stubborn descendant, no surviving group/target, staging preserved. Full local verifier f8415d44-3656-454b-8bf7-bd6c4c03cd0c exit 0.
- M3: real gitignored config/database.local.php, explicit environment profile all-or-nothing. Runtime with populated isolated local config and explicit env both PASS; partial env cannot merge. No dotenv dependency, no provisioning, no migrations by installer.
- Task 8 local wizard/install/config-only path implemented and tested; optional explicit DB connection-check not implemented (keep open pending review of scope). Release locks, audit/allowlist, public package graph and historical strict gate remain open. No publication or new commit.

### Checkpoint 2 — acceptance (30.11.2026)

- User agreed to close Task 8 without optional DB connection-check. Runtime local config and migration explicit environment remain separate; no automatic DB changes.
- Shared installer/distribution.json allowlist for packaging and copying, regular-file/path validation, deterministic ZIP; local-only files excluded. Migration CLI requires complete explicit environment and never evaluates local runtime config.
- Review PASS (0 Critical/High/Medium): execution 8e3996c2-8be5-4af1-96d8-81590aa7cb16 exit 0; 6 installer + 4 module regressions, actual installer integration, M4 integrity/graphs. PHP syntax separately verified. Tasks 5–8 accepted locally.
- Tasks 2, 9–12 remain open. No publication or tag without explicit authorization. Portable release locks and actual external registry remain release gates.

## Checkpoint 3 — strict local acceptance (30.11.2026)

- Installer implementation committed at 74fe199bf4350b79976895a87ef90263926416b9. New gate tooling/verify-sloyka-release.py consumes the exact committed installer/module/fixture snapshot; deterministic ZIP from allowlist (SHA-256 7bee0a8b9aaf88038430e5377cf20cbba6ad971c63ae512077bbc58ef54e1df8), local registry only in isolated Composer home, no local repository definitions in generated manifests.
- PHP 8.5/8.6 × HTTP/Vue: two full matrix runs PASS, including independent install, exact M4 graph, Composer no-dev install, no migrations/types/installer runtime dependencies, Bun build/typecheck/audit, separate prebuilt PHP runtime without JS tooling, real Chromium create/validation/CSRF/complete/restart and owned PostgreSQL persistence. Runs adbc5ff0-8ecd-415e-a7eb-bea201c11cb6 and be92b403-de6f-4e3e-bb29-c91c54b4c8a1 exit 0; second run audits upstream Composer dependencies against public Packagist rather than local fixture registry. Unpublished Sloyka names have no advisory index yet. No audit claim about Sloyka source itself. Actual installer PTY/negative controls and 10 regressions previously PASS.
- M4 baseline 53efe09b45ff48f80372247bc5b72c7dd8f8ea4b: core modules, tests, examples, Composer locks and verify-m4.py unchanged (git diff --quiet). Full current M4 regression run 317ce219-ec05-4dea-ad0e-efcf9f94ce9a exit 0 (563.4 s), unchanged runner including historical M3 archive and profile A gates. Historical archived M4 PASS records retained.
- Portable starter Composer locks, release license/notice and publication preflight, real package URLs/index, release dry-run and post-publication gate remain explicit blockers; no invented URLs or public release actions. Local strict matrix is not a public registry test.

- Task 9 accepted as strict local verification on 30.11.2026. Runtime and installer code verified at 74fe199; subsequent changes are verification tooling and documentation only. Tasks 1,3–9 complete (8/12). Tasks 2,10–12 remain publication gates, not local implementation defects. No further framework/installer expansion. No push, tags, or publishing.

## License and development repository update (30.11.2026)

- User approved MIT for own code and requested only push to existing main GitHub repository. Root LICENSE, active package/installer manifests and template notices updated; historical fixtures unchanged. Upstream notices retained. No tag, split repository or Packagist submission in this step. Tasks 2,10–12 still require release preflight and public registry verification.


## Publication v0.2.15 (02.12.2026)
- Source tag v0.2.15: 2ca60eb2285bd7c4110ee6e938ceb1f3f0320ff8. User explicitly authorized publication of all split packages. GitHub master and annotated v0.2.15 verified in all ten public repositories: core 9e81aaf726d4, http 3171ebc4d1a4, routing f79dd9f3a17c, session dd423ada1993, frontend 8ae32b5d6d93, database aab9ee2bb950, types 269eade9e0de, console 287f051fa98f, installer 4beea50c9695, auth 2b9046d34d7c (new public repository). No existing tag moved.
- Release mirrors built from committed distribution allowlists with MIT/license notices; internal module minimum constraints raised to ^0.2.15 and both installer preset module pins to 0.2.15 in published mirrors. Monorepo source tag and historic locks unchanged. All composer manifests validate --strict; common secret-pattern scan PASS (not exhaustive security audit).
- Packagist public p2 metadata confirms exact v0.2.15 and source references for the nine existing packages (including installer). Fresh isolated COMPOSER_HOME global require installer:0.2.15, actual HTTP and Vue project creation from public registry, audit, Bake list, Vue typegen --check/typecheck and HTTP 200: exit 0. All framework dependencies resolve v0.2.15; no path repo. Public registry probe is a smoke test, not a full public browser/PostgreSQL replay.
- Auth GitHub public VCS composer update, all module versions v0.2.15, AuthModule autoload PASS. Packagist p2 auth still HTTP 404; no auth registration webhook, no configured Packagist API environment credentials. Submit https://github.com/pepperfm/sloyka-auth at https://packagist.org/packages/submit. M4.1 publication evidence remains open for pending registry/security/full post-publication gate. No production readiness claim.
