# План реализации: M0 — технические пробы DI и HTTP lifecycle

Branch: none
Created: 2026-11-28

## Original Request

давай полный план. без логирования. раз у нас фреймворк

## Settings

- Testing: yes
- Logging: none
- Docs: yes
- Mode: full
- Git: на момент планирования отсутствует, ветка не создаётся; инициализация только при реализации Task 1. После неё актуализировать git.enabled и сохранить git.create_branches: false. При возобновлении и проверке указывать `@.ai-factory/plans/m0-di-http-spikes.md` явно, если автоматическое разрешение плана неоднозначно; отсутствие HEAD до первого коммита — штатное состояние.
- Планирование не означает разрешение на push, публикацию или изменение глобального окружения.
- Logging: none применяется ко всем задачам, включая тестовые fixtures. Не добавлять logger, Monolog как прямую зависимость, LogModule, LOG_LEVEL, автоматические runtime logs или временный debug logging. Оставить исключения, безопасные HTTP-ответы, результаты инспекции и вывод тестов/CLI. Не удалять транзитивные PSR-интерфейсы и не модифицировать upstream-пакеты ради отсутствия логирования. Проектные skill-context overrides имеют приоритет над стандартным verbose default AIF.

## Roadmap Linkage

Milestone: "M0 — технические пробы DI и HTTP; зафиксированы решения и воспроизводимые тесты."
Rationale: M0 проверяет фундаментальные компоненты до написания Core и закрывается только после выбора DI, HTTP lifecycle и PHP baseline по воспроизводимым результатам.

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

## Уточнение политики версий — 28.11.2026

Пользователь явно выбрал latest compatible stable после релиза Symfony 8.2.0. Это уточнение заменяет исходный выбор 7.4 LTS в историческом Research Context (snapshot и hash не изменяем). Все четыре manifests/lockfiles обновлены: Symfony ^8.2, PHPUnit ^13.4; фактически Symfony 8.2.0, PHPUnit 13.4.8, PHP-DI 7.1.1, PHPStan 2.3.7. Composer validate/platform/audit прошли; общий DI-контракт повторно прошёл 34 теста / 196 assertions и PHPStan level 8. История первых проб сохранена. Дальнейшие установки проверяют latest stable и совместимость, не требуют обновления за пределами проекта.

## Границы и методика

Основной план: [implementation-plan.md](../../implementation-plan.md), §3. Архитектурные ограничения: [architecture.md](../../architecture.md), §§3–6, 8, 10. DX: [developer-experience.md](../../developer-experience.md), §§2–3, 12. Правила: [RULES.md](../RULES.md), [rules/base.md](../rules/base.md).

M0 — исполняемые сравнительные эксперименты, не production framework. Не создаём src/Core, новый HTTP-стек, систему модулей, Vue frontend или API публичного пакета. Для экспериментов достаточно research/spikes/ и изолированных Composer manifests. Пути ниже проектные; изменение структуры допустимо только при сохранении эквивалентности проверок и границ.

Обе DI-пробы используют один сценарий, одинаковые ожидаемые результаты и общую минимальную предметную модель. Обе HTTP-пробы получают одну таблицу маршрутов, одинаковые обработчики и требования к результату. Сравнение не требует одинаковой внутренней архитектуры: у HttpKernel можно использовать native events/resolvers вместо искусственной копии thin pipeline. Отдельно фиксируем обязательный integration glue и вспомогательные test fixtures.

Обычный PHP SAPI — исходный режим. Две последовательные операции тестируем намеренно в одном тестовом процессе, но не заявляем поддержку long-running HTTP. Если контейнер не предоставляет безопасный request scope, проверяем изолированное создание operation container или пересборку приложения; не придумываем собственную универсальную scope-систему.

В таблице сравнений отмечаем pass/fail/not supported по каждому сценарию, необходимые адаптации, ограничения и версии. Count Composer-пакетов и собственных строк кода — вспомогательные метрики, не оценка скорости. Никаких обещаний production-ready.

## Commit Plan

- **Commit 1** (после Tasks 1–4): "chore: prepare reproducible framework spikes"
- **Commit 2** (после Tasks 5–8): "test: compare DI and request lifecycles"
- **Commit 3** (после Tasks 9–12): "test: compare HTTP dispatch implementations"
- **Commit 4** (после Tasks 13–15): "docs: record framework foundation decisions"

Checkpoint означает остановку для проверки и согласования коммита, не автоматический push. До первого коммита проверить, что в staged files нет vendor, секретов, локального вывода команд и временных каталогов. Долговременные артефакты: исходники проб, manifests/lockfiles, тесты, инструкции и решения.

## Tasks

### Фаза 1. Подготовка воспроизводимого окружения

- [x] Task 1: Подготовить локальный Git и проверить исходное состояние.
  - Files: .gitignore, .ai-factory/config.yaml; существующие документы оставить на месте.
  - Проверить cwd и список файлов; Git отсутствовал при планировании. Если по-прежнему отсутствует, инициализировать локальный репозиторий с master; remote не добавлять.
  - Исключить vendor, node_modules, локальные env/секреты, временные файлы и кеши тестов. Composer lockfiles проб не игнорировать. После git init обновить git.enabled через штатный config helper, сохранить create_branches: false и skip_push_after_commit: true.
  - Приёмка: git status работает, единственный full-план остаётся обнаруживаемым и после переключения git.enabled; remote не создан. До первого коммита не требовать существующего HEAD/base branch и не делать stash/reset исходной документации. Сохранить ожидаемые незакоммиченные файлы проекта.

- [x] Task 2: Проверить реальные возможности окружения. (depends on 1)
  - Files: research/spikes/README.md (секция Environment).
  - Записать PHP CLI path/version, Composer version, доступные расширения (включая PDO drivers), наличие Bun/Node, PostgreSQL и доступность нужных локальных портов. Не запускать и не менять глобальные сервисы: M0 не требует БД или JS.
  - Проверить текущий PHP и кандидат platform.php 8.5.0; уточнить доступность целевого production runtime по имеющимся данным, отметить непроверенное. Не утверждать поддержку другого окружения по одному CLI.
  - Приёмка: команды, версии, exit codes и ограничения воспроизводимы; отсутствие необязательных инструментов не блокирует M0.

- [x] Task 3: Создать изолированные manifests для DI и HTTP fixtures. (depends on 2)
  - Files: research/spikes/di/php-di/composer.json, research/spikes/di/symfony-di/composer.json, research/spikes/http/thin/composer.json, research/spikes/http/kernel/composer.json; lockfiles рядом; research/spikes/README.md.
  - DI: PHP-DI ^7.1 и Symfony DI 7.4.* как отдельные установки; HTTP: HttpFoundation + Routing 7.4.*, второй вариант дополнительно HttpKernel 7.4.*. Зафиксировать одинаковые версии общих пакетов где совместимо. Проверить реальные актуальные constraints PHPUnit и PHPStan (dev-only); использовать один совместимый runner и анализатор для сравниваемых fixtures.
  - Для новых manifests: composer validate (без требования существующего lockfile), composer update с platform PHP 8.5.0 для первичного lock, composer install, composer validate --strict, composer check-platform-reqs, composer audit. Повторные проверки — install по зафиксированному lockfile, не update. До HTTP-сравнения после выбора DI обновить оба HTTP manifests/lockfiles согласованно (Task 9); повторно проверить общий набор версий. Не использовать --ignore-platform-reqs, не обходить security advisories. Не добавлять полный Laravel/Symfony FrameworkBundle, Monolog или production root composer.json.
  - При несовместимости зафиксировать конфликт, выбрать ближайшую обоснованную стабильную версию, не менять глобальное PHP. Если baseline не выполним, отметить блокер и не продолжать с неподтверждённым требованием.
  - Приёмка: lockfiles и vendor graphs отдельно воспроизводимы, фактическое исполнение на текущем PHP возможно; известные advisories не игнорируются.

- [x] Task 4: Подготовить общий тестовый контракт DI и HTTP. (depends on 3)
  - Files: research/spikes/shared/Di/, research/spikes/shared/Http/, research/spikes/README.md.
  - Минимальные fixtures: interface и реализация, зависимый consumer, immutable config со scalar, operation identity, shared stateless service, factory и исключение. Для HTTP здесь достаточно определить общую структуру тестовых данных и правила сравнения; конкретные маршруты, handlers и expected responses создаются единожды в Task 9.
  - Общий список сценариев и expectations не зависит от конкретного DI/dispatcher. Test runner запускается с bootstrap соответствующей изолированной установки; не загружать два vendor autoload одного namespace в один PHP-процесс. Общий код не превращать в универсальную реализацию контейнера или адаптера.
  - Приёмка: DI-контракт содержит ожидаемые результаты, включая негативные сценарии Tasks 5–8; независимые тестовые команды готовы к подключению реализаций. HTTP-контракт детализируется в Task 9 до написания обоих dispatcher fixtures.

<!-- Commit checkpoint: tasks 1-4 -->

### Фаза 2. DI и границы операции

- [x] Task 5: Реализовать пробу PHP-DI. (depends on 4)
  - Files: research/spikes/di/php-di/src/, tests/, phpunit.xml, phpstan.neon.
  - Проверить constructor injection, alias interface → implementation, явную factory, immutable config, shared service и обработку отсутствующей/неоднозначной зависимости. Применять нативные definitions и autowiring; не добавлять универсальный DI DSL.
  - Приёмка: реальные тесты PHP-DI проходят для поддерживаемого поведения; неподдерживаемые возможности отмечены явно, исключения не подменены mock-ами.

- [x] Task 6: Реализовать эквивалентную пробу Symfony DI. (depends on 4)
  - Files: research/spikes/di/symfony-di/src/, tests/, phpunit.xml, phpstan.neon.
  - Использовать ContainerBuilder/definitions/aliases и доступный compile-time механизм. Проверить тот же контракт Task 5; отдельно учитывать необходимость compilation, visibility и registration.
  - Приёмка: тесты на том же контракте; зафиксированы отличия в native API и объёме необходимого glue, не искусственно уравнены абстракциями.

- [x] Task 7: Проверить shared/operation lifecycle обоих контейнеров. (depends on 5, 6)
  - Files: research/spikes/shared/Di/, research/spikes/di/*/tests/OperationLifecycleTest.php и минимальные fixtures.
  - В одном тестовом процессе выполнить операции A и B с разными identity и request-specific данными, затем ошибочную операцию и C. Проверить отсутствие stale identity и ссылок из shared service, освобождение ресурсов в finally, повторное выполнение после exception.
  - Сравнить native lifecycle и простую пересборку графа на операцию; отдельно указать, какие объекты действительно переиспользуются. Для fresh container shared означает один экземпляр внутри графа, а не между запросами. Не называть пересборку нативным scope и не заявлять persistent worker. Добавить отрицательный контроль с намеренно захваченной operation identity: проверка должна обнаруживать stale state; не скрывать утечку очисткой тестовой переменной. Cleanup подтверждать наблюдаемым состоянием тестового ресурса после success и exception, а не лишь наличием finally в коде.
  - Приёмка: поддерживаемый безопасный способ показан для обоих вариантов либо documented fail; режим SAPI отделён от будущего long-running runtime.

- [x] Task 8: Сравнить явность bindings и выбрать DI. (depends on 7)
  - Files: research/spikes/di/*/tests/RegistrationTest.php, research/spikes.md, docs/adr/0001-di-container.md.
  - Проверить duplicate binding, explicit override, происхождение регистрации, missing alias, scalar/union ambiguity, circular dependency и lazy resolution после freeze деклараций. Не строить второй DI-контейнер ради одинаковых гарантий; фиксируем доступность диагностики нативным механизмом и минимальным composition glue.
  - Сравнить PHP-DI/Symfony DI по test results, ясности регистрации, lifecycle, статическому анализу, количеству собственного кода и обновляемости. Illuminate Container только если оба основных кандидата не удовлетворяют обязательному контракту; проверять по тому же сценарию, не расширять тесты бесконечно.
  - До выбора разделить обязательные требования (constructor injection/alias/factory/config, понятный отказ при ошибочной зависимости, безопасная изоляция в заявленном SAPI-режиме) и желательные преимущества (native operation scope, compile-time диагностика и меньший glue). Кандидат с провалом обязательного сценария не проходит, даже если fail задокументирован. Если оба проходят, предпочесть более прозрачную интеграцию с меньшим объёмом собственного механизма; при равенстве — меньшая стоимость сопровождения. Приёмка: ADR содержит один выбранный вариант и отклонённую альтернативу с evidence либо обоснованный блокер. Task 9 и далее не начинают интеграцию на неподтверждённом DI.

<!-- Commit checkpoint: tasks 5-8 -->

### Фаза 3. HTTP lifecycle

- [x] Task 9: Подготовить маршруты и общий HTTP-контракт. (depends on 4, 8)
  - Files: research/spikes/shared/Http/, research/spikes/http/*/tests/, research/spikes/http/{thin,kernel}/composer.json и composer.lock.
  - Использовать HttpFoundation Request/Response и Symfony Routing; один набор деклараций: GET /health (closure), GET /hello/{name}, числовой маршрут с constraint, POST /tasks и именованный маршрут для URL generation. Обязателен class/method handler с constructor injection, Request и typed route parameter; дополнительный явно зарегистрированный argument resolver проверяет приоритет источников. Контроллеры и middleware без глобального состояния и persistence. Добавить один выбранный в Task 8 DI в оба HTTP manifests, зафиксировать согласованные версии и lockfiles, повторить platform/audit checks; не использовать разные DI ради упрощения отдельных проб.
  - Проверять path/query separation, URL encoding, именованные URL (включая base path), приоритет статического и динамического маршрута, дубликат имени и одинакового method/path, 404/405/Allow (сравнивать множество методов), HEAD без тела на подготовленном к отправке Response, строгое преобразование route parameters (нечисловое значение, overflow, отсутствующий аргумент). Неверный constraint → 404, ошибка преобразования входного параметра → 400, ошибка конфигурации/resolver или неизвестный return type → developer error/500 без утечки деталей. Не смешивать TypeError прикладного кода с 400. Проверить непроверенный Host: не использовать его для абсолютных URL, определить доверенный host/context. Не изменять Symfony matcher.
  - Приёмка: один executable contract suite и матрица ожидаемых статусов, headers, body, результата DI и последовательности наблюдаемых эффектов используются обеими реализациями. До Task 10 обозначить обязательные сценарии и желательные возможности; не ослаблять обязательные ожидания задним числом для удобства кандидата.

- [x] Task 10: Проверить thin dispatcher. (depends on 8, 9)
  - Files: research/spikes/http/thin/src/, tests/, phpunit.xml, phpstan.neon.
  - Минимально соединить Request, matcher, handler invocation, route/global middleware и Response. Обязательно создать class/method handler через DI из Task 9, проверить Request/route parameters/explicit resolver и приоритет источников. Проверить порядок входа/выхода middleware тестовым массивом событий (не runtime logging), short-circuit, исключения до matching, в matching, middleware, handler и нормализации. Exception boundary охватывает весь pipeline; cleanup выполняется и при исключениях. Проверить 404/405 через тот же global middleware, не только happy path.
  - Публичные HTTP-типы HttpFoundation; не создавать отдельный Request/Response или matcher. Декларативный результат страницы проверить на минимальном test-only value object и его явной нормализации, без Inertia/Vue.
  - Приёмка: общий HTTP contract suite реально исполнен; обязательные сценарии pass либо явно провалены для этого кандидата. Ошибки без раскрытия stack trace и секретов; middleware, DI, нормализация и cleanup подтверждены. Состояние запроса не переносится между вызовами в поддерживаемом режиме.

- [x] Task 11: Проверить Symfony HttpKernel. (depends on 8, 9)
  - Files: research/spikes/http/kernel/src/, tests/, phpunit.xml, phpstan.neon.
  - Настроить HttpKernel, routing, native controller/argument resolvers и events/listeners только в объёме общего контракта. Не подключать FrameworkBundle; не имитировать thin dispatcher поверх HttpKernel. Обязательно использовать тот же DI для создания class/method handler, что и в Task 10. Указать механизм разрешения Request, route parameters и explicit resolver; записать необходимый glue.
  - Проверить эквивалентные результаты, включая порядок observable effects, short-circuit, исключения, PageResult-подобную нормализацию и отсутствие утечек между запросами. Различия native lifecycle допустимы, если сохраняется требуемая семантика.
  - Приёмка: тот же executable contract suite выполнен с теми же fixtures и ожиданиями; обязательные сценарии pass либо явно провалены для кандидата. Exception boundary и cleanup охватывают ошибки matching, middleware, handler и нормализации; код не превращается в обход HttpKernel.

- [x] Task 12: Сравнить HTTP реализации и выбрать фундамент. (depends on 10, 11)
  - Files: research/spikes.md, docs/adr/0002-http-lifecycle.md.
  - Запустить обе реализации на общей матрице; сравнить нативные механизмы, собственный glue, API обработчиков, читаемость pipeline, error mapping, обратимость выбора и стоимость поддержки. Отдельно перечислить механизмы, которые thin dispatcher фактически дублирует из HttpKernel.
  - Кандидат допускается к выбору только при прохождении всех обязательных сценариев из Task 9. Если оба проходят и thin dispatcher требует существенного повторения HttpKernel, предпочесть HttpKernel; иначе обосновать выигрыш в прозрачности и сопровождении. Если ни один не проходит, выявить минимальную причину, повторить ограниченную пробу либо зафиксировать блокер; не ослаблять тесты и не создавать третий стек. При недостаточной ценности собственного ядра рассмотреть тонкую Symfony-интеграцию как контрольную альтернативу.
  - Приёмка: один выбранный HTTP lifecycle или явный блокер, обоснование выбора по evidence; не поддерживать оба варианта в будущем Core.

<!-- Commit checkpoint: tasks 9-12 -->

### Фаза 4. Верификация решений и переход к M1

- [x] Task 13: Проверить воспроизводимость и согласовать PHP baseline. (depends on 8, 12)
  - Files: research/spikes/README.md, research/spikes.md, docs/adr/0003-php-baseline.md.
  - Из чистых изолированных каталогов повторить composer install по lockfiles, platform checks, audit, PHPUnit и PHPStan; записать точные cwd, команды, exit codes и версии. Использовать фиксированный совместимый уровень PHPStan для обоих кандидатов, без новых ignoreErrors или baseline ради прохождения. Проверить отсутствие прямой зависимости от полного Laravel/Symfony и встроенного логирования. Проверить версии всех общих пакетов и отдельно отметить несовпадающие транзитивные версии. Отдельно выполнить минимальный HTTP smoke test выбранного lifecycle через реальный PHP SAPI (локальный временный loopback PHP server или доступный изолированный SAPI): последовательные запросы, HEAD, 404/405, ошибка без утечки, query/path и успешный handler. Не оставлять процесс и не занимать чужой порт; при невозможности явно отметить непроверенный SAPI, а не подменять его CLI-вызовом Request::create().
  - Проверить декларативный путь регистрации без разрешения controllers/services, подключения к БД и production-секретов. Не реализовывать генератор TypeScript; достаточно теста доступности единой metadata-таблицы.
  - Разделить минимальную версию (кандидат ^8.5, platform.php 8.5.0 для разрешения) и реально испытанный PHP patch/runtime. Реальный PHP 8.5.x подтверждает только испытанный patch и окружение; SAT-проверка 8.5.0 не равна выполнению на 8.5.0. Не менять глобальный runtime ради теста. Если обязательное поведение не проверено на доступном поддерживаемом PHP 8.5.x и нет другого обоснованного baseline, это блокер выбора. Непроверенные patch/platform/production SAPI явно ограничивают заявление о поддержке; WARN допустим только для необязательной проверки с понятным следующим шагом.
  - Приёмка: воспроизводимые команды, версии, exit codes, результаты тестов и ограничения. Неподдерживаемые возможности и ошибки не замаскированы подавлениями.

- [x] Task 14: Зафиксировать протокол будущего сравнения DX. (depends on 13)
  - Files: research/spikes.md (раздел Evaluation protocol), при необходимости уточнить implementation-plan.md §7.1.
  - Профиль A: локальный однопользовательский CRUD, PostgreSQL, формы, минимальная защита, типизированные маршруты/данные; без auth/queue во всех вариантах. Профиль B: дополнительно auth, ownership и фоновая операция после соответствующих этапов.
  - Согласовать одинаковые операции и ожидаемое поведение, использование актуальных штатных инструментов Laravel+Inertia и Nuxt, функциональные/security gates, ручные повторения и затронутые контракты, диагностику и объём собственных integration/security glue. Отдельно отмечать время, версии, эффект знакомства со стеком, стоимость обновления upstream и ограничения. Не задавать искусственный процент выигрыша.
  - Приёмка: протокол пригоден для воспроизведения на M4, заранее определяет условия недействительного сравнения и аргументированного go/no-go. Реализация контрольных приложений в M0 не входит.

- [x] Task 15: Синхронизировать документацию и подготовить M0 к strict verification. (depends on 13, 14)
  - Files: architecture.md, developer-experience.md, components-research.md, implementation-plan.md, .ai-factory/DESCRIPTION.md, .ai-factory/ROADMAP.md, AGENTS.md; ADR и research/spikes.md как источники фактов.
  - Уточнить реальные решения по DI, HTTP lifecycle и PHP baseline; проверить совпадение гипотетического DX и выбранных API. Сохранить историю и отличать tested/accepted/open. В components-research.md добавить фактические результаты вне блока Active Summary; не изменять его и встроенный Research Context активного плана до завершения verification (иначе возникнет research drift). Статусы M0 в implementation-plan.md и ROADMAP.md остаются незакрытыми до review/fix/strict verify. Documentation checkpoint через aif-docs с сохранением канонической структуры.
  - Не создавать src/Core, не устанавливать frontend, БД или auth; не расширять план до реализации фреймворка. Если какая-либо обязательная проба заблокирована, оставить M0 незавершённым и указать конкретный блокер.
  - Приёмка задачи: все обязательные тесты и проверки доступны по зафиксированным командам; решения обоснованы, контекст актуален; замечания для review/verify явно указаны. Закрытие milestone — отдельное действие после успешного strict verify, а не условие, которое Task 15 объявляет выполненным самостоятельно. M1 требует отдельного плана.

<!-- Commit checkpoint: tasks 13-15 -->

## Критерии завершения M0

1. Два реальных DI-кандидата и два HTTP lifecycle проверены на эквивалентных сценариях; сравнение не основано на предположениях или только Composer dry-run.
2. Выбран один DI и один HTTP lifecycle; для PHP зафиксирован проверенный runtime и отдельно минимальное требование с корректным статусом подтверждения. Нет ложных заявлений о worker/SSR/production-ready.
3. Тесты, статический анализ, проверки platform/security и воспроизводимый install подтверждены; результаты и ограничения сохранены в README/ADR.
4. Явная регистрация, отсутствие request leak в поддерживаемом режиме, ошибки и нормализация результатов подтверждены тестами. Собственного встроенного логирования нет.
5. Зафиксирован протокол сравнения DX для M4 и отдельного профиля B. Все архитектурные и roadmap-изменения согласованы с проектными правилами.
6. Review → исправления → strict verify по явному пути активного плана. Если gate FAIL или отсутствует evidence обязательного сценария, M0 не закрывать; WARN допустим только для необязательных ограничений с явным решением о продолжении. После успешной проверки синхронно закрыть M0 в основном плане и roadmap, затем при необходимости обновить Active Summary для нового плана. Не пересчитывать hash исторического Research Context. Коммиты только локально и после согласования; никаких push.

**Результат:** технически обоснованный фундамент для отдельного плана M1. План M0 не является разрешением начинать M1.

## Результат strict verify

28.11.2026: PASS, 15/15, все обязательные проверки прошли. M0 закрыт в основном плане и roadmap отдельным шагом после gate. Evidence: research/spikes.md, раздел «Итоговый gate M0». Исходный Research Context и Original Request сохранены. M1 требует отдельного плана; коммит последнего checkpoint только после согласования.
