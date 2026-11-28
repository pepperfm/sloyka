# ADR 0002 — HTTP lifecycle

**Статус:** принято для продолжения M0; итоговая проверка на Task 13 и strict verify.
**Дата:** 2026-11-28.

## Контекст

Нужны серверная маршрутизация, явный lifecycle, DI constructor injection, строгие аргументы, обработка ошибок и преобразование PageValue в Response. Сравнили thin dispatcher на Symfony HttpFoundation/Routing и Symfony HttpKernel 8.2.0 с одинаковым PHP-DI 7.1.1, общим исполняемым контрактом и одинаковыми версиями общих зависимостей.

## Решение

Использовать Symfony HttpKernel с HttpFoundation и Routing для HTTP-модуля M1, если итоговый SAPI smoke/verification не выявят блокер. Не создавать альтернативный dispatcher и универсальный переключатель между ядрами. Core остаётся независимым от HTTP.

Оба варианта прошли 38 tests / 157 assertions и PHPStan level 8. Thin объективно короче в этой пробе (74 непустые строки против 109, 9 против 18 runtime packages). Однако уже воспроизводит базовые обязанности kernel: рефлексию и вызов обработчика, порядок обработки, разделение routing errors, нормализацию результатов, завершение операции и exception boundary. При расширении приложение потребует безопасного lifecycle, а не ещё одного HTTP-фреймворка внутри нашего фреймворка. HttpKernel переиспользует готовые RouterListener, RequestStack, ControllerResolver, ArgumentResolver и события результата/ошибки; адаптация остаётся в HTTP-модуле.

Это выбор по стоимости сопровождения и границам ответственности, не доказательство большей производительности или меньшего числа строк. Thin сохраняется только как исследовательская альтернатива.

## Последствия

- Публичные Request/Response остаются HttpFoundation, маршруты принадлежат Routing. Контроллеры создаются через PHP-DI, аргументы разрешаются по согласованному приоритету.
- Строгий conversion, безопасный Host, явная нормализация PageResult и error mapping остаются нашими политиками, не скрываются в upstream defaults. Некорректный Host → 400. В поддерживаемом main-request режиме зарезервированные routing metadata очищаются до matching; аргументы и route defaults берутся из _route_params текущего matching, а не произвольных Request attributes. Доверенный код после matching не должен подменять эти метаданные; полный middleware/subrequest contract остаётся открытым.
- HttpKernel events — механизм интеграции, а не навязанный прикладной EventBus. Проектный middleware contract требует отдельной проверки вокруг session/auth; fixture подтверждает лишь порядок наблюдаемых этапов (native events и test markers), short circuit и явный finally cleanup; response post-processing middleware не проверен. Не объявлять общий around-middleware API реализованным.
- Для ошибки приложения безопасный 500; для некорректного входного параметра 400; для route miss 404/405 с Allow. Не выводить raw exception в публичный ответ.
- Не подключать FrameworkBundle, встроенное логирование или Monolog. Транзитивные PSR-интерфейсы допустимы.
- Свежий DI graph на HTTP-запрос. Production SAPI, streamed responses, subrequests, persistent worker и performance пока не проверены.

## Проверка

[Матрица и evidence](../../research/spikes.md). Следующее действие: Task 13 (чистые installs, PHP/SAPI и metadata без runtime), затем Tasks 14–15. M1 требует отдельного плана.
