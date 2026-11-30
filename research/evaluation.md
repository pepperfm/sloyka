# Profile A: сравнительная оценка (M4)

Статус: техническая приёмка M4 PASS (20/20, два полных strict exit 0). Review fixes verified. M4 закрыт; Milestone A: NARROW (предварительный выбор пользователя, 30.11.2026).
Reference: profile-a/spec.md, manifest.json, framework-a2.md, controls-a1-a2.md, baselines/, evidence/a3-a5.json and evidence/a3-a5-run.txt (under profile-a/).
Replay: python3 -B tooling/replay-profile-a3.py --through a5, execution 3409bb58-83b6-4ac4-a7a2-79fd761d2f91, exit 0, 155.017 s runner wall clock. Baseline sources checked before/after; absolute local paths normalized in saved output. All changes on independent temporary copies; A2 remains frozen.

## Протокол и воспроизводимость

Одна машина, macOS arm64, оператор ChatGPT + Local Workspace, отдельная человеческая оценка. PHP 8.6.0 (8.5.13 для совместимости/style), PostgreSQL 17.12, Composer 2.11.1, Bun 1.4.5, Node 24.22.1; Vue 3.5.46, Nuxt UI 4.13.1, Tailwind 4.3.5, Playwright 1.65.1, viewport 1280×800. Laravel 13.44.1, Inertia Laravel 3.8.0/Vue 3.11.0, Wayfinder 0.1.23/Vite plugin 0.1.11; Nuxt 4.7.0, nuxt-csurf 1.6.6, pg 8.23.1, node-pg-migrate 9.0.0, Zod 4.6.7. Framework DBAL 4.6.0, Migrations 3.10.0. Точные версии и starter commands — [manifest](profile-a/manifest.json); root и consumer Composer locks сохраняются. Nuxt out-of-range overrides glob 14.0.7/minimatch 11.0.9 обоснованы security evidence, проверены, остаются maintenance exception.

| Frozen input / finish | Framework | Laravel | Nuxt |
|---|---|---|---|
| A1 | Git 5ae2ea43fa067db0c54055d19de2d52f7df28aed | baselines/laravel-a1.json | baselines/nuxt-a1.json |
| A2 sourceDigest | bf98d99736a0db67461296d4bcce111fa7c48e4e1bdfb2007e11f2e9e6da8321 | d838eed8bbc4c126e88ac4cb5dae8019f894e9fe556598a044e160bb00d2e70b | b1457f440ccb86f643c039d86de3cb49ca4677f5d5cc07c813b309244789103a |

Полные SHA256 каждого A1 snapshot, каждого A2 file/lock, A3–A5 start/finish hash и changed paths — [A2 manifest](profile-a/baselines/a2-manifest.json), [A3–A5 manifest](profile-a/baselines/a3-a5-manifest.json), [A3–A5 run evidence](profile-a/evidence/a3-a5-run.txt). Starter sources SHA256 d1a64ae0cedab507c01c0d6a681500832e7fcc1e781c0430f0068117878a5f49. Все три используют один canonical fixture digest 5bfa8210bc1e6a9f648f5cd4ea8de406b2980aec52c50ba6007fcfe115f5f5fc и одну semantic schema. Миграции реальные, seed только в disposable DB. A2 остается неизменным при сравнении последующих операций.

| Команда из корня | Что измерено / проверено |
|---|---|
| `python3 -B tooling/verify-historical-m3.py` | Immutable framework A1; историческое время разработки не измерено |
| `python3 -B tooling/replay-profile-a1.py` | A1 native Laravel/Nuxt restore/install/dev/browser; знакомый warm-cache replay, exit 0 |
| `python3 -B tooling/verify-profile-a.py` | A2 clean functional/security gate, 54/54; post-review exit 0, 67.830 s (execution f5b46d3e-b003-4722-b797-8527611d7a36); Laravel whitespace-only baseline correction thereafter |
| `python3 -B tooling/replay-profile-a3.py --through a5` | A3–A5 clean replay, exit 0, 155.017 s; exact diagnostic/CLI output and stage hashes in evidence |
| `python3 -B tooling/walkthrough-profile-a.py --variant <variant> --stage a4 --smoke` | All three, HTTP and owned resource cleanup, exit 0; не человеческая оценка |

A1 replay (restore/install/dev-ready/browser, seconds): Laravel 0.059/3.894/1.960/1.828; Nuxt 0.054/2.621/3.367/2.940 (execution c6274fc8-2982-4235-9c87-31ea91048272). Исторический M3 не имеет аналогичного исходного измерения. A2 framework elapsed from pre-write sample 1225.101 s включает инструменты/проверки/паузы, исторический A2 strict 321.851 s после review; Laravel/Nuxt интервалы пересекались, активное feature время не измерено. Нельзя ранжировать время по этим цифрам. Подробные исходные наблюдения: [framework A2](profile-a/framework-a2.md), [controls A1/A2](profile-a/controls-a1-a2.md).

## Results and limitations

A1/A2: the previous clean A2 gate passed 54/54 scenarios, including browser, security, migration/rollback and restart (see individual evidence). A1 historical framework development time is unavailable; control setup/replay timings are not human feature development. A2 development intervals overlap and cannot be ranked. See manifest and frozen baseline files for versions, locks and source hashes; fresh audits in A3–A5 also passed.

| Scenario | Framework | Laravel + Inertia | Nuxt/Nitro |
|---|---|---|---|
| A3 full feature and persisted backfill/rollback | PASS | PASS | PASS |
| A3 wrong actual page data type | TS2339, exit 2 | static FAIL, exit 0; HTTP mismatch detected | TS2339, exit 2 |
| A3 missing required form initializer | TS2345, exit 2 | TS2345, exit 2 | TS2345, exit 2 |
| A4 stale route identifier | TS2345, exit 2 | TS2614, exit 2 | TS2345/TS2322, exit 2 |
| A4 missing route parameter | TS2345, exit 2 | static FAIL, exit 0; runtime error reproduced | TS2322, exit 2 |
| A4 fixed browser, create/redirect, old 404, restart | PASS | PASS | PASS |
| A5 invalid input/missing resource/DB failure and recovery | PASS | PASS | PASS |

All expected negative stages are followed by repair and positive gates. Form initializer checks alone do not prove PHP-to-TS page guarantees. Laravel and Nuxt use manually specified form contracts for this test; framework derives the relevant form type from generated contracts. Nuxt page producer inference is native; Laravel page props are manually synchronized. Laravel findings apply only to the tested Wayfinder version and setup, not every possible Laravel integration.

| Stage | Framework manual/generated paths | Laravel manual/generated paths | Nuxt manual/generated paths |
|---|---:|---:|---:|
| A3 | 9/1 | 5/3 | 6/0 |
| A4 | 5/1 | 3/3 | 4/0 |
| A5 | 0/0 | 0/0 | 0/0 |

Counts are source paths, not declarations, LOC or effort. Nuxt internal generated build artifacts are excluded; Laravel preparation regenerated two tracked paths before A3 and this is separately recorded. A4 Nuxt counts the move as removal/addition and includes one Nitro middleware to make the retired page return an actual HTTP 404 rather than a SPA fallback HTTP 200. Actual changed paths, source digests, diagnostics and stage elapsed are in the saved evidence. Strict replay compares the stage digests and changed files against baselines/a3-a5-manifest.json; the Nuxt A4/A5 baseline update is restricted to the explicit HTTP 404 change. Replay elapsed (38.251/50.201/60.471 seconds) includes automation, install, build and test work and is not feature development time. Clean active coding time, operator pauses and subjective ratings are not measured; no speed ranking.

### Контракты и ручная синхронизация

| Операция | Framework | Laravel | Nuxt |
|---|---|---|---|
| A2 changed manual/generated source paths (historical counts) | 16/3 | 13/5 | 17/0 |
| A2 declarations | 4 generated PHP→TS aliases (CreateTaskWire, TaskData, IndexProps, ShowProps); PageMap 2 pages; 4 route definitions | 1 manual Task interface; Wayfinder generated routes/actions | TaskRow interface + inferred taskWire/read API; typed pages/routes from native Nuxt |
| A3 changed contract declarations | 4 PHP source classes (CreateTaskInput, TaskData, IndexProps, ShowProps; latter two PHPDoc wire); 2 generated TS aliases change shape | PHP controller wire/PHPDoc + manual Task interface and typed useForm initializer; generated Wayfinder artifacts updated, not page contract | TaskRow + Zod input schema + explicit form type/error shape; page wire inferred, native transient declarations not counted |
| A4 changed contract | 1 named GET route and export selection; generated routeData/RouteCall; manual controller/renderer and client caller | 1 named GET route, controller redirects and generated Wayfinder exports; manual imports | 1 file-based page identifier, 2 callers and useRoute, Nitro retired-route middleware; native transient typed route declarations |
| A5 | No source declaration changes | No source declaration changes | No source declaration changes |

A2 counts follow recorded implementation evidence, not equivalent whole-repo LOC; framework record separates 23 verification paths, control manifests separate changed lock paths (Laravel composer.lock, Nuxt bun.lock). A1 snapshot includes starter/generated files; comparable A1 manual declaration counts not measured. A3/A4 count changed files including new/deleted paths; exhaustive native internal generated declarations/LOC, human active effort, tool/agent/user pauses **not measured**. Нельзя превращать количество строк generated types в меру продуктивности.

### Объём собственного кода: что придётся сопровождать

Для ориентировочного, inspectable scope A2 (не LOC всего приложения, включены комментарии/пустые строки и некоторые starter config): framework 581 lines in TaskStore, TaskApplication, TaskController, TaskCsrf, TaskId, TaskPageRenderer, config/database.php, bin/migrate, initial migration, type-exports and 4 wire classes; Laravel 396 lines in TaskController, HandleInertiaRequests, AppServiceProvider, bootstrap/app.php, config/database.php, config/inertia.php, initial migration, types.ts and routes/web.php; Nuxt 181 lines in server/utils/{database,title}.ts, server/middleware/{00-host,01-task-id}.ts, server/plugins/database.ts, bin/migrate.mjs, initial migration and 4 server/api/tasks handlers. Это подсчёт выбранных integration/contract paths, **не чистый собственноручно написанный LOC и не равноценные объёмы**, особенно Laravel starter config (183 lines). Framework packages Core/HTTP/Routing/Frontend/Session/Types/Database и их тесты за пределами этих 581 lines; sunk costs не скрываются.

## Diagnostic and maintenance observations

Framework route generation catches stale identifiers and missing parameters, but a manual route identifier in TaskPageRenderer was missed by static checks and initially broke CSRF issuance after A4; browser caught it. The fix is included in replay. Laravel missing parameter resulted in an undefined-toString runtime failure, not a static error. Nuxt's native typed routes detected both tested negatives. A5 isolates the same unreachable owned database endpoint; framework migration status, Laravel artisan migration status and Nuxt migration CLI were executed with the same owner role before, during and after the fault (exit 0/1/0); a Unix socket probe confirms ENOENT. Laravel native output includes the endpoint path and is not retained; framework/Nuxt CLI messages can be generic, so connectivity is established by the controlled differential test and socket probe, not by claiming that the message itself identifies ENOENT. The persisted evidence is normalized and credential-free.

Framework owns database config, driver mapping, transaction/migration wiring, CSRF/HTTP integration and PHP-to-TS generation; estimate: ongoing compatibility/security maintenance is materially greater than adopting mature integrations. Laravel owns less of the infrastructure in application code, but manually synchronized page/form contracts can drift. Nuxt owns SQL/migration/config glue and has native TypeScript inference; temporary security overrides remain documented. These observations are qualitative, not a measured maintenance cost. Framework sunk development (M1–M4) is excluded from incremental app counts, not erased from investment decisions.

## Preliminary recommendation: narrow

Preserve the working PHP-first prototype and assess the personal DX benefit before expanding scope. Static guarantees are demonstrably useful relative to the tested Laravel control, but Nuxt matches these particular checks and the framework needed more manual source paths in A3/A4. This supports neither a general productivity win nor replacement of existing projects. Do not start M5 or extrapolate to profile B. User walkthrough: profile-a/walkthrough.md; A4 smoke for all three variants exit 0, HTTP/owned resource cleanup verified; subjective DX still not measured. Два clean strict M4 и исправления review подтверждены. Recommendation narrow сохраняется; пользователь выбрал NARROW авансом; фактическая личная оценка DX ещё не получена.

## Финальная техническая приёмка

30.11.2026: два независимых полных `python3 -B tooling/verify-m4.py` exit 0: ad40eb3f-e74b-45fc-a3a5-98f0e5ed57ea (547.291 s включая preflight tests) и 7308d2fc-d428-4644-906f-4b09800d613b (570.066 s). Две ранние неудачные попытки не засчитаны; целевые повторы прошли, первичная причина не установлена. Никаких skip. Source/lock/manifest digest неизменен: 927e4a6e73d2b6a185bec6387431e7d2a7722d40ceb743379c12ddb36a7c58b3 (445 paths, sorted path+NUL+bytes+NUL; excludes *.md and research/profile-a/evidence/). Строгий gate, команды и все exit codes в [плане M4](../.ai-factory/plans/m4-postgresql-dx.md). Это время проверок, не разработки.


## Решение Milestone A — NARROW (30.11.2026)

Пользователь: «ну авансом можно сказать **NARROW** путь ... я попробую». Это явное согласие на ограниченное продолжение, не утверждение о доказанной личной продуктивности. M0–M4 сохраняются, M5–M7 отложены. Технические критерии профиля A пройдены, но выигрыша в количестве ручных изменений или сопоставимом времени разработки нет. Пользователь попробует отдельный локальный проект; оценка понятности PHP-кода, ручной синхронизации, диагностик и нагрузки будет получена из реального опыта. Не переносить действующие приложения, не заявлять production-ready/auth/SSR/queue и не расширять framework без конкретной потребности. Повторное решение GO/NARROW/STOP после такого опыта, без автоматического M5.
