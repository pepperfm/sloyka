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
