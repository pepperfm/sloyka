# Результаты технических проб M0

## DI — 2026-11-28

Окружение: PHP 8.5.13 CLI, PHP-DI 7.1.1, Symfony DI 7.4.25, PHPUnit 12.5.45, PHPStan 2.3.7 level 8. Изолированные lockfiles и команды подготовки — [README](spikes/README.md). Общий исполняемый контракт — [ContractTest.php](spikes/di/ContractTest.php); native registration tests в каждом fixture.

Команды в research/spikes/di/php-di и research/spikes/di/symfony-di:

~~~sh
php vendor/bin/phpunit --configuration phpunit.xml
php vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=256M
~~~

Каждый запуск ограничен 60 секундами; циклические зависимости проверяются в отдельном PHPUnit-процессе. Оба exit codes 0 в каждом fixture. PHPUnit: PHP-DI 17 tests / 97 assertions; Symfony DI 17 / 99. Из них по 3 smoke-теста из checkpoint 1; остальные проверяют реальные библиотеки. PHPStan включает shared, общий контракт, src и tests без ignoreErrors.

| Сценарий | PHP-DI | Symfony DI |
| --- | --- | --- |
| DI-01–04 constructor, alias, config, factory, shared | PASS | PASS |
| DI-05 missing service и alias | PASS, ошибка resolve | PASS, alias при compile |
| DI-06 scalar / неоднозначный union | PASS, InvalidDefinition при resolve | PASS, RuntimeException при compile |
| DI-07 цикл | PASS, DependencyException | PASS, ServiceCircularReferenceException при compile |
| DI-08 duplicate / override | Native last wins | Native last wins |
| DI-09 origin / inspection | Имена entries, debugEntry может раскрыть значения | Definition class/arguments, аргументы могут раскрыть значения |
| DI-10 builder freeze / lazy resolve | Builder блокируется после build; container->set остаётся доступен | Builder не принимает новую definition после compile; synthetic services изменяемы |
| LIFE-01–04 fresh graph, exception, cleanup, negative control | PASS | PASS |
| Переиспользование одного графа с заменой identity | Старый captured service остаётся | Старый captured service остаётся |

Обязательные требования выполняются в проверенной модели отдельного графа на операцию. Cleanup в пробе — явно выполняемый finally с наблюдаемым ResourceProbe, не готовый механизм фреймворка. Внутри графа shared service переиспользуется; между отдельными графами — нет. После review дополнительно проверены свежие IdentityCapturingService и идентичность их constructor-injected OperationIdentity на A, B, failure, C. Проверки исключений уточнены по конкретным сервисам, параметрам и причинам отказа. Оба кандидата прошли повторную проверку; вывод ADR не изменился. Нативный reuse проверен PHP-DI set и Symfony synthetic service: stateless consumer с явно переданной identity работает, но уже разрешённая зависимость сохраняет A после замены на B. Native scope, persistent worker и автоматическая очистка не подтверждены.

Оба native API позволяют перезаписывать регистрации. Безопасный provenance по module id не найден в проверенных API: composition root M1 должен хранить id/owner/explicit override в собственных декларациях до передачи в DI. Не выводить аргументы и debugEntry в HTTP-ошибки; проверка с фиктивным значением подтверждает возможность раскрытия. Не внедряем второй DI-контейнер ради этого правила.

Первая серия PHP-DI имела два несовпадения ожидаемого класса исключения и одну избыточную assertion PHPStan; исправлено с точным InvalidDefinition, обязательный отказ не ослаблен. Symfony class выводится при compile, не при register; исправлено ожидание inspection. Последний прогон полностью зелёный.

Сравнение: PHP-DI NativeContainer — 35 строк / 30 непустых, Symfony — 44 / 39; 4 против 6 runtime packages. Это описание конкретных fixtures, не бенчмарк и не доказательство универсальной компактности. PHP-DI autowire concrete classes без явного register; Symfony compile заранее выявляет missing alias/scalar/union/cycle, но требует перечисления сервисов для этого сценария. PHP-DI не тестировался в compiled mode. Измерений production latency/memory нет.

Решение: [ADR 0001](../docs/adr/0001-di-container.md). PHP-DI выбран для HTTP-проб M0; окончательная верификация архитектурных решений после HTTP и SAPI. M1 ещё не реализуется.

## Обновление зависимостей — 2026-11-28

После прямого уточнения пользователя применена политика latest compatible stable. Symfony 8.2.0 вышел 28.11.2026 (https://symfony.com/blog/symfony-8-2-0-released). Все четыре manifests/lockfiles обновлены: Symfony ^8.2, PHPUnit ^13.4. PHP-DI 7.1.1 и PHPStan 2.3.7 уже актуальны. Composer show --direct --latest подтвердил версии; composer update, validate --strict --no-check-publish, check-platform-reqs и audit --locked завершились с exit 0 в каждом fixture. Общие версии пакетов совпадают внутри сравниваемых пар. Исторический Research Context не изменён.

DI повторно проверен на Symfony DI 8.2.0 и PHPUnit 13.4.8: PHP-DI 17/97, Symfony DI 17/99 (тесты/assertions), PHPStan level 8 — exit 0. ADR 0001 сохраняется. В DI-анализе теперь только shared/Di, shared/Tests, общий DI-контракт и собственные src/tests, чтобы появление HTTP-only fixtures не вынуждало устанавливать HTTP зависимости в DI-пробы.

## HTTP lifecycle — 2026-11-28

PHP 8.5.13 CLI; Symfony HttpFoundation/Routing/HttpKernel 8.2.0, PHP-DI 7.1.1, PHPUnit 13.4.8, PHPStan 2.3.7. Использован один исполняемый [контракт](spikes/http/ContractTest.php) и [общие fixtures](spikes/shared/Http/CONTRACT.md). В обеих сборках одинаковый PHP-DI graph. Тестовые наблюдаемые эффекты не являются runtime logging.

Команды в research/spikes/http/thin и research/spikes/http/kernel:

~~~sh
php vendor/bin/phpunit --configuration phpunit.xml
php vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=256M
~~~

Обе сборки после review: 38 tests / 157 assertions, PHPStan exit 0; из 38 тестов 3 — прежние fixture smoke, 35 — общий HTTP-контракт (23 основных data-provider сценария, 6 сценариев с предварительными атрибутами и 6 отдельных тестов). Первый PHPStan выявил nullable Allow; исправлена явная assertion наличия заголовка, expectations не ослаблены.

| Обязательный профиль | Thin | HttpKernel |
| --- | --- | --- |
| Closure, class/method, constructor DI, route/query separation | PASS | PASS |
| Static route, URL decoding, POST, HEAD | PASS | PASS |
| Request → route parameter → explicit resolver → DI | PASS | PASS |
| 404, 405/Allow, constraint, 400 overflow/invalid | PASS | PASS |
| Missing argument, application TypeError, unknown result → safe 500 | PASS | PASS |
| Global/route stage order (events/markers), short circuit, injected failures, cleanup | PASS | PASS |
| PageValue normalization, named URL, base path, Host policy | PASS | PASS |
| Malformed Host, prepopulated controller/params/resolver flag, matched route priority | PASS | PASS |
| Duplicate name/method+path; fresh graph A/B/failure/C | PASS | PASS |

| Показатель конкретного fixture | Thin | HttpKernel |
| --- | ---: | ---: |
| Runtime packages (включая PHP-DI) | 9 | 18 |
| Nonblank lines в variant-specific src | 74 | 109 |
| Файлы variant-specific src | 1 | 3 |

Общий код Routes, Policy, FixtureGraph, предметные fixtures и тесты не включены в variant-specific LOC. Это не сравнение production performance. Thin короче здесь: использует Symfony matcher, но самостоятельно отражает параметры, вызывает handler, выбирает ветку нормализации, маппит ошибки, удерживает lifecycle и cleanup. HttpKernel использует RouterListener, native ControllerResolver с DI-инстанцированием, ArgumentResolver с собственным ValueResolver, ViewEvent и ExceptionEvent, RequestStack; собственные этапы подключаются к native events. Общая Policy нужна в обоих вариантах для нашего приоритета аргументов, строгой конверсии, Host и PageValue.

Выбираем HttpKernel (ADR 0002): более длинный glue в пробе, но меньше ответственности за базовый HTTP lifecycle и меньше риска разрастания dispatcher при расширении. Эксперимент проверяет observable stage order через native events (kernel) или fixture stages (thin), short circuit и явный finally cleanup тестового состояния. Это не доказательство around-middleware API, обработки возвращаемого Response middleware, streaming, session, subrequests или persistent worker. После review добавлены 8 regression cases на каждый кандидат: до исправлений 4 failures у thin и 5 у kernel. Некорректный Host нормализуется в InputError/400; на границе main request очищаются зарезервированные routing metadata до matching. Thin формирует _route_params из результата matcher, kernel использует _route_params от RouterListener. Аргументы и fixture resolver flag берутся из этого набора, не из всех attributes. Произвольные несвязанные атрибуты приложения сохраняются. Модель не защищает от намеренной мутации metadata доверенным кодом после matching; это отдельный контракт M1. Реальный PHP SAPI и чистая воспроизводимость установки проверяются в Task 13. Не заявляем production-ready.

## Финальная верификация проб — Task 13

28.11.2026. Чистая временная копия research/spikes без vendor/cache, затем четыре независимых cwd: di/php-di, di/symfony-di, http/thin, http/kernel внутри копии. Команда из корня проекта: `python3 research/spikes/verify-clean.py`. Скрипт выполняет в каждом cwd:

~~~sh
composer install --no-interaction --no-plugins --no-scripts --no-progress --prefer-dist
composer validate --strict --no-check-publish --no-interaction --no-plugins --no-scripts
composer check-platform-reqs
composer audit --locked --no-interaction
php vendor/bin/phpunit --configuration phpunit.xml
php vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=256M
~~~

| Fixture | install | validate | platform | audit | PHPUnit (tests/assertions) | PHPStan |
| --- | --- | --- | --- | --- | --- | --- |
| di/php-di | 0 | 0 | 0 | 0 | 0 (17/97) | 0 |
| di/symfony-di | 0 | 0 | 0 | 0 | 0 (17/99) | 0 |
| http/thin | 0 | 0 | 0 | 0 | 0 (38/157) | 0 |
| http/kernel | 0 | 0 | 0 | 0 | 0 (38/157) | 0 |

PHP 8.5.13 CLI, Composer 2.11.1, Symfony 8.2.0, PHP-DI 7.1.1, PHPUnit 13.4.8, PHPStan 2.3.7 level 8. Все общие пакеты в каждой сравниваемой паре имеют одинаковые версии (diff пуст). SHA256 lockfiles до/после install совпали. Нет laravel/framework, symfony/framework-bundle, monolog/monolog; psr/log транзитивно допустим. Отсутствие advisories не является полным аудитом.

Из cwd временного spikes: php http/metadata-probe.php thin и kernel (exit 0; одинаковые 15 route metadata entries; guard блокирует autoload контейнера, DI fixtures и controllers; процесс получает PATH, без production env). Routes::build не содержит DB/I/O. Это узкая проба route metadata, не общий sandbox, не готовый registry/type generator.

Из того же cwd: python3 verify-sapi.py (exit 0). PHP -S на временном loopback-порту, Request::createFromGlobals и Response::send в http/kernel/sapi-router.php; PHP_SAPI cli-server подтверждён заголовком пробы. 13 проверок: health, number с query, новая identity B, safe 500, новая C, 404, 405/Allow, POST 201, encoded name, overflow 400, два Host 400, HEAD 200 с пустым телом на уровне wire. Процесс остановлен в finally, временная копия удалена. Нативный вывод PHP server не является логированием фреймворка. PHPStan включает новые PHP probe scripts, без suppressions.

PHP baseline и ограничения: [ADR 0003](../docs/adr/0003-php-baseline.md). Проверен 8.5.13, не 8.5.0 и не production FPM/Linux. M0 gate ещё не закрыт.

## Evaluation protocol — M4 и профиль B

**Зафиксировано до реализации контрольных приложений, 28.11.2026.** Это протокол будущего эксперимента, не результаты сравнения. Использовать фактически актуальные совместимые стабильные версии на дату начала сравнения, lockfiles, один локальный компьютер, одинаковую PostgreSQL и Nuxt UI, одинаковые данные. Не менять требования после просмотра результатов.

### Профиль A: локальный вертикальный срез

Одна тестовая база на вариант с одинаковой схемой: tasks (id, title, completed, created_at), одинаковые fixtures и 20 записей. Список, карточка, создание, завершение задачи; обязательный title с одинаковой нормализацией/валидацией (1–120 символов после trim); отсутствие записи → 404; rollback на намеренном сбое записи. После перезапуска записи сохраняются. Одинаковое содержимое/компоненты страниц и доступные операции, не требовать идентичных внутренних HTTP-протоколов. Cookie-based формы защищены CSRF даже без auth, проверяются безопасные redirects, XSS-safe serialization, серверная валидация, parameterized SQL и отсутствие stack trace/секретов. Без auth, ownership, queue и SSR во всех вариантах. Только локальные disposable базы, без реальных данных.

Три контроля: наш PHP-first framework + Vue/Nuxt UI; Laravel + Inertia + Nuxt UI (актуальные starter/helpers, в том числе штатная генерация route/props types, когда подходит); Nuxt/Nitro + Nuxt UI (native file/server routing, inference и модули, когда подходят). Разрешены штатные ORM, query builders, validation/form helpers и генераторы, которые удовлетворяют контракту; не заставлять Laravel вручную имитировать наши DTO или Nuxt строить отдельный REST ради симметрии. Записать выбранные инструменты и причину; одинаковые возможности, а не одинаковые внутренние механизмы.

### Фиксированные операции

| ID | Начальное состояние и действие | Проверяемый результат |
| --- | --- | --- |
| A1 | Чистый проект из штатной стартовой точки; запустить список/карточку | dev-команда, готовая UI-страница, обязательные настройки, тест |
| A2 | Реализовать создание, завершение, валидацию и DB persistence из одинакового исходного демо | CRUD-операции и ошибки формы, 404, rollback, restart |
| A3 | Добавить обязательный priority (low/normal/high), существующим строкам normal | migration, серверная валидация, page/form data, UI и обновлённые тесты; неверное значение отклоняется |
| A4 | Переименовать именованный маршрут/эквивалентный route identifier и URL карточки /tasks/{id} → /work/{id} | список/ссылки/редиректы работают, прежняя ссылка диагностируется; проверяем намеренно оставленное несовпадение в каждом стеке по единому negative contract gate |
| A5 | Ввести неверное поле, отсутствующий ресурс и намеренную конфигурационную ошибку, затем исправить | ожидаемые безопасные ответы, разработчик локализует причину без догадок о внутренних соглашениях |

Каждую операцию начинать с сохранённого baseline/коммита, использовать одинаковый набор acceptance checks и фиксировать завершение только после зелёных тестов. A3–A5 выполняются из согласованного готового A2 baseline либо его явно записанного наследника; порядок одинаковый для всех стеков. Генерируемые файлы учитываются отдельно от ручных изменений.

### Evidence и условия валидности

По каждой операции: variant, profile, git baseline/finish, версии runtime/инструментов, exact commands, test/typecheck/security exit codes, wall-clock от начала до зелёного gate (установку и паузы записывать отдельно), число вручную добавленных/изменённых файлов, ручных деклараций и независимо синхронизируемых контрактов, generated files отдельно, обязательные команды и настройки, шаги диагностики, новый собственный glue и его security-sensitive часть. Отдельно указать framework-owned код (не только app-owned), стоимость сопровождения/upgrade tests и upstream-зависимости. Не считать удаление обязательной проверки улучшением DX. Знакомство с PHP/Laravel и TS/Nuxt — явный фактор; одинаковый разработчик, фиксированный порядок или повтор с другим порядком, без обобщения единичного времени. Не выводить latency из LOC и количества пакетов.

Обязательный negative contract gate для всех трёх стеков: из готового baseline по отдельности (1) оставить обращение к старому route identifier после переименования, (2) передать отсутствующий или неверно типизированный обязательный route parameter, (3) оставить клиентский контракт page data несовместимым с добавленным обязательным полем или изменённым типом серверного поля. Для каждого запустить штатную генерацию, если она нужна, затем штатный typecheck; зафиксировать ожидаемую ошибку и exit code до исправления, восстановить baseline и подтвердить зелёный gate. Если штатный стек не обеспечивает статическую диагностику, отметить FAIL данной гарантии и описать доступную альтернативную проверку, не пропускать сценарий и не выдавать runtime error за static typing. Невыполненная гарантия не запрещает сравнить наблюдаемое поведение и затраты, но исключает вывод об эквивалентной типовой безопасности. Для нашего фреймворка все три проверки обязательны для go.

Сравнение недействительно при отличающихся данных, требованиях, ручных обходах тестов, несовместимых версиях, отсутствии functional/security gate или если одному стеку запрещены его актуальные штатные инструменты. Неизвестные результаты отмечать как not measured; не считать нулями. Go на M4: все обязательные gates, отсутствие ручного дублирования типизированного page/route контракта, Vue без обязательного server TS, объяснимая композиция и наблюдаемые преимущества, оправдывающие поддержку собственного glue. Иначе narrow/stop; не вводить искусственный процент выигрыша. Отчёт research/evaluation.md содержит evidence, риски, компромиссы и решение.

### Профиль B: после M5–M6

Повторить A с auth, двумя независимыми пользователями и ownership записей; проверить запрет чтения/изменения чужого id, session regeneration/logout/CSRF, типизированные данные и безопасные errors. Добавить одну фоновую операцию по задаче (например, подготовка summary после завершения); успешная обработка, повтор без дублирования эффекта и контролируемый отказ/retry. Одинаковый транспорт/семантика в рамках возможностей стеков, фиксировать подключение, запуск worker, тесты, ручные контракты и диагностику. SSR только отдельным экспериментом при необходимости, не скрытая часть B. Milestone A не доказывает результат B. Приложения контроля и фактические измерения в M0 не выполнялись.

## Итоговый gate M0 — 28.11.2026

Strict verify: PASS. Проверены все 15 задач и 85 файлов, включая предыдущие checkpoints. Повторные команды из корня: python3 research/spikes/test-verify-runner.py -v (2/2, exit 0); python3 research/spikes/verify-clean.py (exit 0; 110 PHPUnit tests, 510 assertions, 16 Composer checks, 4 PHPStan level 8 checks, 13 HTTP requests, 15 metadata entries; все exit 0). PHP lint: 38 файлов, Python AST: 3 файла, git diff --check: exit 0. Все общие версии в сравниваемых парах совпадают, lockfile drift отсутствует. Research SHA256 совпадает с исходным снимком. Architecture/Rules/Roadmap PASS; встроенного логирования нет, production Core отсутствует. Все замечания checkpoint 4 исправлены.

M0 закрыт отдельным обновлением статусов после проверки; ADR 0001–0003 приняты для M1. Сохраняются заявленные границы: PHP 8.5.13 CLI/cli-server на Darwin arm64, не PHP-FPM/Linux/8.5.0 execution; полноценный middleware contract, session/auth, worker, streaming и frontend ещё не проверены. Очистка процесса при принудительном SIGKILL самого runner не обещается. M1 требует отдельного плана.
