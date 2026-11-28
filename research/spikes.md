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
