# Описание проекта

**Состояние:** M0, Tasks 1–12 выполнены; локальный Git на master, четыре изолированных Composer fixtures и общие тестовые классы. Production Core и JS-проект отсутствуют.

## Назначение

Самостоятельный прогрессивный PHP-first fullstack-фреймворк для приложений любой сложности. Цель: уменьшение когнитивной и структурной нагрузки, выразительный и предсказуемый прикладной код, явная композиция возможностей. Не облегчённый Laravel, не форк, не общий UI инструментов разработки.

## Целевой стек

- PHP — серверная логика, маршрутизация, доступ к данным, авторизация.
- Vue 3 + Nuxt UI — опциональный frontend; TypeScript для клиентского кода.
- Кандидаты, не утверждённые зависимости: PHP 8.5, Symfony HttpFoundation/Routing/Validator/Console, Doctrine DBAL, Inertia 3, Vite, Spatie TypeScript Transformer.
- Не навязываем ORM, отдельный REST API для каждой страницы, SSR, Docker или архитектурные слои прикладному коду.

Composer validate/install/platform/audit и общие smoke-тесты прошли во всех четырёх fixtures. DI: два реальных контейнера проверены, 34 исполнения тестов и 196 assertions, PHPStan level 8 без ошибок. PHP-DI выбран для HTTP-проб по ADR 0001. HTTP: оба кандидата прошли 76 исполнений тестов / 314 assertions; PHPStan level 8 без ошибок. Symfony HttpKernel выбран по ADR 0002. Реальный SAPI и frontend build ещё не проверены.

## Архитектура

Композиционное ядро и явные модули, готовые библиотеки на границах. Канонический документ — [architecture.md](../architecture.md). DI выбран по [ADR 0001](../docs/adr/0001-di-container.md): PHP-DI, новый граф на операцию. HTTP lifecycle выбран по [ADR 0002](../docs/adr/0002-http-lifecycle.md): Symfony HttpKernel. Latest compatible stable: Symfony 8.2.0, PHP-DI 7.1.1, PHPUnit 13.4.8, PHPStan 2.3.7.

## Документация и план

- [Концепция](../framework-concept.md) — цель и принципы.
- [DX](../developer-experience.md) — гипотезы прикладного API.
- [Исследование](../components-research.md) — кандидаты и Composer evidence.
- [План](../implementation-plan.md) — этапы и приёмка.
- [Roadmap](ROADMAP.md) — обзор контрольных точек.

Первый практический этап — изолированные технические пробы, затем минимальный Core/HTTP. Первый milestone — профиль A: локальное однопользовательское приложение с Vue, формой, PHP→TS и PostgreSQL (без полноценного auth и очередей). Профиль B добавляет ownership, auth и фоновую операцию после соответствующих этапов. Расширение зависит от сравнения эквивалентных сценариев с Laravel + Inertia и Nuxt. Ревью R1–R9 устранено на уровне спецификаций; сравнение DI и HTTP завершено; впереди проверка SAPI, воспроизводимости и итоговая верификация. Не публиковать прототип и не переносить работающие приложения без отдельного решения.
