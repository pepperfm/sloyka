# Общий контракт DI-проб

Это матрица ожидаемого поведения, а не отчёт о прохождении. Оба кандидата выполняют одинаковые сценарии через реальный контейнер, используя общие fixtures; конкретные test classes и bindings создаются в Tasks 5–8. Framework runtime adapter здесь не создаётся.

| ID | Сценарий | Ожидание |
| --- | --- | --- |
| DI-01 | Constructor injection + alias | Consumer получает Greeting и FixtureConfig; message() возвращает fixture:hello |
| DI-02 | Factory | Явно зарегистрированная factory возвращает Consumer с тем же контрактом |
| DI-03 | Scalar config | Значение prefix приходит из явной конфигурации, не угадывается |
| DI-04 | Shared | В пределах одного графа два resolve shared service возвращают один экземпляр |
| DI-05 | Missing service/alias | Предсказуемый отказ, а не null или случайная подстановка |
| DI-06 | Ambiguous scalar/union | Без явного решения отказ; после binding/factory — ожидаемое значение |
| DI-07 | Circular dependency | Контролируемый отказ без бесконечной рекурсии; потенциально опасную пробу ограничить отдельным процессом и timeout |
| DI-08 | Duplicate/override | Различить native overwrite и явное разрешённое переопределение; зафиксировать минимальный registration glue |
| DI-09 | Binding origin | Определить источник регистрации без раскрытия значений конфигурации |
| DI-10 | Freeze + lazy resolve | Позднее разрешение сервиса допустимо, декларации не меняются |
| LIFE-01 | A, B | Каждая операция получает собственную identity; shared stateless service не захватывает её |
| LIFE-02 | Exception, C | Ошибка не оставляет identity и ресурсы предыдущей операции; C работает |
| LIFE-03 | Cleanup | ResourceProbe закрыт при success и exception |
| LIFE-04 | Negative control | Намеренно удержанный IdentityCapturingService(A) не удовлетворяет ожиданию B; тест различает stale capture |

Обязательные для выбора: DI-01–06, контролируемый отказ при цикле (DI-07), LIFE-01–04 в поддерживаемом режиме SAPI. DI-08–10 требуют зафиксировать поведение и приемлемый способ контроля собственных деклараций; преимущества native compile-time и scope оцениваются отдельно. Fresh container per operation допустим, но не считается переиспользованием shared service между запросами.

FixtureSmokeTest проверяет только семантику общих тестовых классов, не DI. В фазе 2 каждое ожидаемое поведение проверяется отдельно на обоих кандидатах. Неподдерживаемые возможности не скрывать skips или ослаблением expectations. Матрица результатов и ADR появятся после выполнения проб.
