# Контекст для AI-агентов

Проект — самостоятельный прогрессивный PHP-first fullstack-фреймворк. M0 закрыт: Tasks 1–15 выполнены, strict verify PASS. M1 закрыт 29.11.2026: Tasks 1–4 review PASS и commit ded4d33; Tasks 5–8 review PASS и commit c0650a1; Tasks 9–12 review PASS и commit 6c62f89; Tasks 13–16 реализованы, финальные review и strict verify PASS (151 PHPUnit tests / 470 assertions, 9 runner tests, 21 SAPI requests). M2: Tasks 1–4 research checkpoint завершён, review PASS; Tasks 5–8 frontend package реализован, strict M1 verify PASS (183 tests / 646 assertions), review PASS; Tasks 9–12 session package и PHP tasks example реализованы, 193 tests / 674 assertions, clean consumer/SAPI PASS, strict verify PASS (all online audits), review PASS; Tasks 13–16: Vue/Nuxt UI tasks UI и production/dev browser contracts реализованы (7 production + 2 dev, PASS), final review PASS; Tasks 17–20 реализованы: независимые graphs 5/21/22/29 (dev=0), prebuilt-only SAPI, strict M2 gate дважды PASS, 193 PHPUnit / 674 assertions, 9 M1 + 12 M2 runner tests (после re-review fixes), 7 production + 2 dev Chromium, mandatory negative browser/cleanup PASS. M2 закрыт 30.11.2026: 20/20, final review и strict verify PASS на PHP 8.6.0 (style-check PHP 8.5.13); все review fixes приняты. M3: Tasks 1–4 закрыты (00b97b9); Tasks 5–8 закрыты (e2c34ad); Tasks 9–12 закрыты (50255ca); Tasks 13–16 реализованы; M3 закрыт 30.11.2026: 16/16, final review WARN без блокеров, замечание исправлено, финальный strict verify PASS (exit 0). Локальный Git, изолированные Composer fixtures в research/spikes/, реальные packages/core, packages/http, packages/routing, root dev harness, examples/minimal-http, tests/Fixtures/Distribution/core-only и tooling/verify-m1.py; around middleware реализован, прикладной frontend example examples/tasks создан.

## Начало работы

1. Прочитать .ai-factory/config.yaml, .ai-factory/DESCRIPTION.md, .ai-factory/RULES.md и .ai-factory/rules/base.md.
2. Прочитать канонические документы ниже и актуальный план конкретной фазы, если он существует.
3. Различать согласованные цели, проектные гипотезы и результаты реально выполненных проб. Не выдавать эскизы API за существующие классы.

| Файл | Назначение |
| --- | --- |
| README.md, docs/m1-runtime.md | Рабочий API и запуск M1 |
| framework-concept.md | Философия, границы продукта |
| developer-experience.md | Сценарии и гипотезы прикладного API |
| components-research.md | Кандидаты и история исследования |
| research/spikes.md | Evidence M0, Evaluation protocol |
| docs/adr/0001-di-container.md, 0002-http-lifecycle.md, 0003-php-baseline.md | Выбранный фундамент: PHP-DI, HttpKernel, PHP ^8.5 |
| architecture.md | Каноническая архитектура; путь настроен в AIF |
| implementation-plan.md | Общий план и приёмка этапов |
| .ai-factory/ROADMAP.md | Обзор контрольных точек |
| .ai-factory/DESCRIPTION.md | Краткий контекст |
| .ai-factory/RULES.md | Обязательные ограничения |
| .ai-factory/rules/base.md | Предварительные соглашения кода |

## PHP-стиль M4.2

- Глобальные PHP-классы, interfaces, traits и enums — через FQN (\LogicException, \Throwable, \Closure), без use для классов без namespace. Namespaced imports и use function DI\... сохраняются. Не добавлять FQN глобальным функциям/константам автоматически; aliased global imports исправлять при ревью.
- Обычные комментарии — /* ... */ (в том числе пояснения класса/метода без контракта). PHPDoc — только для типов, generics, array shapes, callable contracts, @throws, @internal, @deprecated и других значимых аннотаций/контрактов. Не удалять PHPDoc, используемый статическим анализом или runtime reflection. Особые tool directives и текст с */ не конвертировать механически.
- Сложные условия if/elseif: открывающая скобка после if, каждый логический операнд на отдельной строке, ||/&& перед операндом, закрывающая скобка отдельно. Дешёвые guards раньше regex/reflection/IO только при семантической эквивалентности (сохранить порядок побочных эффектов, short circuit и null/type guards). Выносить сложное условие в приватный predicate с понятным именем, если читабельнее.
- Конкатенация: ровно один пробел с обеих сторон точки.

Проверять composer style:check, composer analyse и тесты. Правила Pun находятся в `pun.toml`, а локальные правила комментариев и глобальных классов в `tooling/php-style`; условия и смысл PHPDoc дополнительно проверяются при review. Не менять frozen examples/tasks и research. Logging: none.

## Starter layout (M4.2)

- `sloyka-installer/templates/http` и `sloyka-installer/templates/vue` — чистые приложения, точный файловый состав в `sloyka-installer/distribution.json`.
- `app/Http/Controllers/HomeController.php`, `bootstrap/app.php`, `config/app.php`, `routes/web.php`, `public/index.php`, `bake` — entry points нового приложения.
- Vue дополнительно: `routes/pages.php`, `resources/js/{app.ts,Pages,generated}`, `resources/css/main.css`, `type-exports.php`, `config/migrations.php`, `database/migrations/.gitkeep`. Миграции user-authored, metadata schema provisioned by owner.
- `tests/Fixtures/InstalledStarter/{GeneratedPage,TypedPage,Tasks}` — тестовые overlays только для независимых установленных consumers; `tooling/installed-starter.py` управляет проверками. Не переносить их в installer templates и не изменять frozen `examples/tasks`.

## Bake CLI (M4.2)

- packages/sloyka-console/src/Bake.php — регистрация явных capabilities; Commands/{ServerCommands,TypeCommands,MigrationCommands,MakeCommands}.php — группы команд; Process.php — прежний pcntl_exec handoff.
- Generators/{Name,ScaffoldWriter,PhpScaffold,VueScaffold}.php — проверенные имена, no-clobber запись и минимальные stubs. Не генерировать маршруты или exports автоматически, не навязывать ORM/слои. Legacy двухаргументный Bake API сохраняет список команд.
- Генераторы только для owner-controlled app tree (ext-posix), никакой гарантии race-proof при hostile same-UID mutation. Тестовые fixtures и CLI проверки не поставляются в installer ZIP.

## Рабочий процесс

- M0 — завершённые технические пробы; M1 — реализация Core и минимального HTTP-приложения, не всего фреймворка. R1–R9 закрыты на уровне документации, а не работающего кода; перед реализацией проверять актуальные критерии приёмки. Новый активный AIF-план создаётся для конкретной фазы; implementation-plan.md не является таким планом.
- Использовать plan → improve → implement → review → fix → verify; отмечать выполненное только по evidence.
- Не устанавливать глобальные пакеты, не менять другие проекты, не публиковать и не пушить без отдельного основания.
- Git инициализирован на master; пользователь разрешил публикацию development repository pepperfm/sloyka; AIF git.enabled: true, create_branches: false. Завершённые планы: .ai-factory/plans/m0-di-http-spikes.md, .ai-factory/plans/m1-core-http.md, .ai-factory/plans/m2-vue-inertia.md. HEAD существует; M0–M3 закрыты; активный план M4: .ai-factory/plans/m4-postgresql-dx.md. M5–M7 и опциональные серверные модули одобрены автором 01.12.2026; отдельное согласование каждого milestone не требуется. Работать этапами с review/fix/verify; ORM исключён.
- Выполнять отдельные команды явно, с ограниченным scope и понятными exit codes; не склеивать независимые операции в непрозрачный shell chain.
- Во всех AIF-фазах Logging: none. Не добавлять логирование в код фреймворка или проб, даже если общий skill рекомендует verbose. Применять проектные overrides в .ai-factory/skill-context/. Ошибки, результаты и evidence сохраняются.
- Воспроизведение M0: `python3 research/spikes/verify-clean.py` (изолированные installs, PHPUnit/PHPStan, metadata, loopback SAPI). Latest compatible stable, lockfiles, без prerelease и обхода platform/security checks.
- Воспроизведение M1: python3 tooling/verify-m1.py (clean Core/HTTP consumer installs, raw SAPI, архитектурные и dev checks). M1 закрыт после финального review/fix/strict verify; M2 начинать по отдельному согласованному плану.
- Не создавать лишние обёртки, абстракции, пустые каталоги и дублирующие документы. Если документы расходятся, фиксировать решение, не угадывать.
- Обновлять этот файл при значимых изменениях фактической структуры.

- Воспроизведение M2: python3 tooling/verify-m2.py; Chromium setup и границы в docs/m2-runtime.md. M2 milestone закрыт после финальной приёмки.

- M4: optional packages/sloyka-database + PostgreSQL Tasks A2, research/controls Laravel/Inertia и Nuxt/Nitro; 54 mandatory A2 scenarios и A3–A5 replay всех вариантов PASS. A2 manifest заморожен, включая examples/tasks/README.md (сохранять его byte-identical). A3–A5 changes только в disposable copies. Текущий strict: `python3 -B tooling/verify-m4.py`; exact versions, prerequisites, DB roles и runtime boundaries в docs/m4-database.md. [Evaluation](research/evaluation.md), [walkthrough](research/profile-a/walkthrough.md). M4 20/20, две независимые strict M4 PASS, review fixes verified; M4 закрыт. Milestone A: NARROW, решение пользователя 30.11.2026. Пробное отдельное локальное приложение, личный DX ещё не оценён. Это историческое решение; 01.12.2026 разрешено развитие по удобству автора, без автоматической миграции пользовательских проектов.

- M4.1: пользователь выбрал имя Sloyka / Слойка и разрешил публичную публикацию. Активный план .ai-factory/plans/m4-1-sloyka-installer.md. MIT, split topology и installer реализованы, monorepo tag v0.2.13 подтверждён; остаётся сверить M4.1 publication evidence. Не публиковать dev harness или неподготовленный Git history.

Для `composer style:check` и `composer style:fix` нужен Pun в PATH.

## Namespace 0.2

В текущем runtime, installer, генераторах, новых примерах и тестах используется корневой PHP namespace Sloyka\\. Bake остаётся Sloyka\\Console\\Bake. Не добавлять runtime-алиасы Framework\\. Исторические examples/tasks и research не менять; текущие M1–M4 проверки используют examples/tasks-current и отдельную проекцию исторических lock graphs. PHP namespaces сторонних библиотек (например PHPUnit\\Framework) не переименовывать. Split release 0.2.0 требует согласованных 0.2.x зависимостей; Локальные и публичные Composer names совпадают: pepperfm/sloyka-*.

## Starter infrastructure ownership

New starters keep only application-owned entrypoints, composition and configuration. The root bake script uses named multiline arguments. CLI server routers, typegen and migration execution belong to packages/sloyka-console/src/Runtime, not application router.php or bin/. Bake launches the installed package scripts; installer invokes bake types:generate. На HEAD 5fb475a (tag v0.2.13) starter pins остаются 0.2.12. При следующем релизе синхронизировать split tags, constraints и installer; публикация всех split v0.2.13 ещё не подтверждена. Frozen evidence and legacy regression consumers remain unchanged.

## Unified package identities and current PHP workflow

All active Composer packages use pepperfm/sloyka-* in development and publication. Source directories packages/sloyka-* and sloyka-installer match split repository names. The distribution builder validates identities instead of rewriting them. PHP 8.6 and Pun are the current verification environment; PHP 8.5 is required only when replaying the immutable historical archive. Existing low-level PHP ^8.5 constraints are not raised by this tooling change.
