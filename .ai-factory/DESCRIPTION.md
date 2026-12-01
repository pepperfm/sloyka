# Описание проекта

**Состояние:** M0 закрыт: Tasks 1–15 выполнены, strict verify PASS; локальный Git на master, четыре изолированных Composer fixtures и общие тестовые классы. M1 закрыт 29.11.2026: Core и root dev harness закоммичены (Tasks 1–4, ded4d33); HTTP/Routing закоммичены (Tasks 5–8, c0650a1); around middleware, lifecycle, diagnostics и examples/minimal-http закоммичены (Tasks 9–12, 6c62f89); Tasks 13–16 реализованы, финальные review и strict verify PASS (151 PHPUnit tests / 470 assertions, 9 runner tests, 21 SAPI requests). M2: Tasks 1–4 research checkpoint завершён, review PASS; Tasks 5–8 frontend package реализован, strict M1 verify PASS (183 tests / 646 assertions), review PASS; Tasks 9–12 session package и PHP tasks example реализованы, 193 tests / 674 assertions, clean consumer/SAPI PASS, strict verify PASS (all online audits), review PASS; Tasks 13–16: Vue/Nuxt UI tasks UI и production/dev browser contracts реализованы (7 production + 2 dev, PASS), final review PASS; Tasks 17–20 реализованы: независимые graphs 5/21/22/29 (dev=0), prebuilt-only SAPI, strict M2 gate дважды PASS, 193 PHPUnit / 674 assertions, 9 M1 + 12 M2 runner tests (после re-review fixes), 7 production + 2 dev Chromium, mandatory negative browser/cleanup PASS. M2 закрыт 30.11.2026: 20/20, final review и strict verify PASS на PHP 8.6.0 (style-check PHP 8.5.13); все review fixes приняты. M3: Tasks 1–4 закрыты (00b97b9); Tasks 5–8 закрыты (e2c34ad); Tasks 9–12 закрыты (50255ca); Tasks 13–16 реализованы; M3 закрыт 30.11.2026: 16/16, final review WARN без блокеров, замечание исправлено, финальный strict verify PASS (exit 0). Изолированный JS spike существует; прикладной frontend example examples/tasks создан.

## Назначение

Самостоятельный прогрессивный PHP-first fullstack-фреймворк для приложений любой сложности. Цель: уменьшение когнитивной и структурной нагрузки, выразительный и предсказуемый прикладной код, явная композиция возможностей. Не облегчённый Laravel, не форк, не общий UI инструментов разработки.

## Целевой стек

- PHP — серверная логика, маршрутизация, доступ к данным, авторизация.
- Vue 3 + Nuxt UI — опциональный frontend; TypeScript для клиентского кода.
- Выбранный фундамент: PHP ^8.5, PHP-DI, Symfony HttpFoundation/Routing/HttpKernel. Кандидаты: Symfony Validator/Console, Doctrine DBAL, Inertia 3, Vite, Spatie TypeScript Transformer.
- Не навязываем ORM, отдельный REST API для каждой страницы, SSR, Docker или архитектурные слои прикладному коду.

Composer validate/install/platform/audit и общие smoke-тесты прошли во всех четырёх fixtures. DI: два реальных контейнера проверены, 34 исполнения тестов и 196 assertions, PHPStan level 8 без ошибок. PHP-DI выбран для HTTP-проб по ADR 0001. HTTP: оба кандидата прошли 76 исполнений тестов / 314 assertions; PHPStan level 8 без ошибок. Symfony HttpKernel выбран по ADR 0002. Чистые installs и 13 реальных HTTP-запросов cli-server, 15 декларативных маршрутов подтверждены; [ADR 0003](../docs/adr/0003-php-baseline.md) фиксирует PHP ^8.5, испытан 8.5.13. PHP-FPM/Linux не проверены; standalone frontend build и browser/HMR подтверждены в M2 на macOS.

## Архитектура

Композиционное ядро и явные модули, готовые библиотеки на границах. Канонический документ — [architecture.md](../architecture.md). DI выбран по [ADR 0001](../docs/adr/0001-di-container.md): PHP-DI, новый граф на операцию. HTTP lifecycle выбран по [ADR 0002](../docs/adr/0002-http-lifecycle.md): Symfony HttpKernel. Latest compatible stable: Symfony 8.2.0, PHP-DI 7.1.1, PHPUnit 13.4.8, PHPStan 2.3.7.

## Документация и план

- [Концепция](../framework-concept.md) — цель и принципы.
- [DX](../developer-experience.md) — гипотезы прикладного API.
- [Исследование](../components-research.md) — кандидаты и Composer evidence.
- [План](../implementation-plan.md) — этапы и приёмка.
- [Roadmap](ROADMAP.md) — обзор контрольных точек.

M0 и M1 имеют раздельное evidence. M1: clean Core-only/HTTP installs (5/21 runtime-пакет, dev=0), native SAPI и dev gates через python3 tooling/verify-m1.py. [Рабочий API](../docs/m1-runtime.md). Первый milestone — профиль A: локальное однопользовательское приложение с Vue, формой, PHP→TS и PostgreSQL (без полноценного auth и очередей). Профиль B добавляет ownership, auth и фоновую операцию после соответствующих этапов. Расширение зависит от сравнения эквивалентных сценариев с Laravel + Inertia и Nuxt. Ревью R1–R9 устранено на уровне спецификаций; DI/HTTP/SAPI и воспроизводимость проверены, протокол DX закреплён. Review/fix/strict verify M0 завершены; M1 закрыт по отдельному плану; M2 и M3 завершены; M4 реализован по отдельному плану; техническая приёмка PASS. Не публиковать прототип и не переносить работающие приложения без отдельного решения.

M4: реализован optional DatabaseModule (native DBAL 4.6, PostgreSQL 17.12, explicit lifecycle), Tasks uses persistent DB and generated types. DB-only 10 runtime packages; Tasks 33 runtime / 26 dev, Core/HTTP/Frontend-only 5/21/22 unchanged. Migrations dev-only. Три независимых A2 приложения и A3–A5 воспроизводимый replay; все функциональные и security checks отдельных опытов зелёные. M4 20/20, strict дважды PASS 30.11.2026; M4 закрыт. [API](../docs/m4-database.md), [evaluation](../research/evaluation.md). Milestone A: NARROW (30.11.2026), пробное локальное приложение без автоматического расширения scope. Личный DX ещё не оценён; M5 не начинать без нового решения.

Название Sloyka / Слойка согласовано; M4.1 installer и public experimental release одобрены по scope, лицензия и release layout требуют решения. См. [план M4.1](plans/m4-1-sloyka-installer.md). Пока пакеты не опубликованы.

M4.2 (NARROW, в реализации): [ADR 0008](../docs/adr/0008-application-architecture.md), [план](plans/m4-2-application-architecture-dx.md). Consumer MVC convention (App\\ → app/, Vue resources/), optional Models/Services/Repositories/DTO, explicit composition, clean starters, Bake generators, local diagnostics; без ORM и логирования. Низкоуровневые packages ^8.5, console/installer/starters ^8.6; root Composer platform 8.5.0. Новые starter/CLI API пока не реализованы.

PHP style M4.2: FQN глобальных классов, block comments, PHPDoc only types/contracts, multiline complex guards, concat spaces; PHP-CS-Fixer + local token rules for comments/global scripts, review for semantic guard ordering. Frozen examples/tasks и research исключены.

M4.2 Tasks 1–4 приняты (0e3ebad, review и strict M1 PASS). Tasks 5–8 реализованы: общие bootstrap/app.php, явные config/routes, безопасная request boundary, новые resources/js и resources/css, backward-compatible GeneratedFiles target. Проверки PHP 8.5/8.6, PHPStan, formatter, typed contracts, DB lifecycle и локальные ZIP installs/release с browser HMR PASS. M4.2 checkpoint Tasks 5–8 принят (70ae8ee). Tasks 9–11 реализованы: чистые HTTP/Vue starters, App → app/, прямой InertiaRenderer, empty exports/migrations, explicit owner metadata config, independent test-only TypedPage/Tasks overlays. Strict local installer/release/dist gates PASS, включая HMR, no-DB navigation, owned migrations и browser CRUD/restart. M4.2 checkpoint Tasks 9–11 принят (5c123b0, documentation WARN до Task 18). Tasks 12–14 реализованы: Bake capabilities и отдельные command groups, Process handoff, make:controller/middleware/model/service/repository/dto и Vue make:page. No-clobber ScaffoldWriter, explicit __invoke route support; legacy API сохранён. Strict local installer/release/dist, installed generators and browser navigation without DB PASS; M4.2 progress 14/20, review checkpoint pending. Diagnostics и handbook/strict verification впереди.
