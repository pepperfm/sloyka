# ADR 0002 — HTTP lifecycle

**Статус:** принято для M1, M0 strict verify PASS.
**Дата:** 2026-11-28.

## Контекст

Нужны серверная маршрутизация, явный lifecycle, DI constructor injection, строгие аргументы, обработка ошибок и преобразование PageValue в Response. Сравнили thin dispatcher на Symfony HttpFoundation/Routing и Symfony HttpKernel 8.2.0 с одинаковым PHP-DI 7.1.1, общим исполняемым контрактом и одинаковыми версиями общих зависимостей.

## Решение

Использовать Symfony HttpKernel с HttpFoundation и Routing для HTTP-модуля M1, если итоговый SAPI smoke/verification не выявят блокер. Не создавать альтернативный dispatcher и универсальный переключатель между ядрами. Core остаётся независимым от HTTP.

Оба варианта прошли 38 tests / 157 assertions и PHPStan level 8. Thin объективно короче в этой пробе (74 непустые строки против 109, 9 против 18 runtime packages). Однако уже воспроизводит базовые обязанности kernel: рефлексию и вызов обработчика, порядок обработки, разделение routing errors, нормализацию результатов, завершение операции и exception boundary. При расширении приложение потребует безопасного lifecycle, а не ещё одного HTTP-фреймворка внутри нашего фреймворка. В M0 HttpKernel переиспользует готовые RouterListener, RequestStack, ControllerResolver, ArgumentResolver и события результата/ошибки; M1 сохраняет нативный kernel, но выносит matching перед ним для обязательного around middleware (см. уточнение ниже).

Это выбор по стоимости сопровождения и границам ответственности, не доказательство большей производительности или меньшего числа строк. Thin сохраняется только как исследовательская альтернатива.

## Последствия

- Публичные Request/Response остаются HttpFoundation, маршруты принадлежат Routing. Контроллеры создаются через PHP-DI, аргументы разрешаются по согласованному приоритету.
- Строгий conversion, безопасный Host, явная нормализация PageResult и error mapping остаются нашими политиками, не скрываются в upstream defaults. Некорректный Host → 400. В поддерживаемом main-request режиме зарезервированные routing metadata очищаются до matching; аргументы и route defaults берутся из _route_params текущего matching, а не произвольных Request attributes. Доверенный код после matching не должен подменять эти метаданные; полный middleware/subrequest contract остаётся открытым.
- HttpKernel events — механизм интеграции, а не навязанный прикладной EventBus. Проектный middleware contract требует отдельной проверки вокруг session/auth; fixture подтверждает лишь порядок наблюдаемых этапов (native events и test markers), short circuit и явный finally cleanup; response post-processing middleware не проверен. Не объявлять общий around-middleware API реализованным.
- Для ошибки приложения безопасный 500; для некорректного входного параметра 400; для route miss 404/405 с Allow. Не выводить raw exception в публичный ответ.
- Не подключать FrameworkBundle, встроенное логирование или Monolog. Транзитивные PSR-интерфейсы допустимы.
- Свежий DI graph на HTTP-запрос. Production SAPI, streamed responses, subrequests, persistent worker и performance пока не проверены.

## Уточнение M1 (Tasks 5–8, 2026-11-29)

Symfony 8.2 ControllerEvent вызывается уже после получения controller; native RouterListener выполняет matching внутри kernel. Это не обеспечивает требуемую границу route middleware перед созданием controller. В M1 выбран один seam: HttpEntrypoint → global middleware (Task 9) → RoutingKernel (native UrlMatcher) → route middleware (Task 9) → один native HttpKernel. RoutingKernel реализует HttpKernelInterface как точку композиции, не воспроизводит reflection invocation, argument resolution или events. RouterListener не подключается; повторного matching нет. Symfony matcher и generator используют один frozen registry. Matched parameters сохранены отдельно от attributes, cleanup в finally; установка доверенных metadata производится перед вызовом kernel. До реализации middleware защищённый маршрут не исполняется (safe 500).

Проверено 95 tests / 198 assertions, PHPStan level 8, style check, 8 реальных loopback SAPI-запросов; HTTP-only binding независим от Routing, Core-only lock graph не изменился. Полноценный around contract, cleanup и единая error policy остаются Tasks 9–10; clean consumer installs и окончательная SAPI verification остаются Task 13. Подробности: .ai-factory/plans/m1-core-http.md. Никакого встроенного логирования.

## Уточнение M1 (Tasks 9–12, 2026-11-29)

Around contract реализован на ранее выбранном seam без изменения native kernel. Global/route middleware: class implements Middleware или Closure(Request, Closure): Response, последовательное ленивое DI-разрешение. next принимает исходный Request, однократен и действителен только во время текущего вызова. Short circuit не конструирует downstream; post-processing получает реальный Response; finally освобождает принадлежащие middleware ресурсы. RequestStack активен в native kernel; middleware получает Request явно. Перед kernel восстанавливаются trusted matched attributes. Сессии/auth, subrequests, persistent/parallel workers пока не реализованы.

ErrorMapper в HTTP package: typed input errors 400, matcher 404/405+Allow возвращаются global middleware, kernel error Response возвращается route middleware; исключения из middleware/post-processing/cleanup unwind к outer boundary. Исключения не диктуют произвольные status/headers. HEAD подготовлен после pipeline; StreamedResponse/BinaryFileResponse не поддерживаются. HTTP method override отклоняется без изменения глобальных настроек Symfony. SAPI использует fresh graph и безопасную boundary; произвольный доверенный PHP не sandbox.

Проверено 123 tests / 424 assertions, PHPStan level 8, style check, lifecycle A/B/failure/cleanup/C с различными constructor-captured identities и закрытыми tmpfile resources. Реальное приложение examples/minimal-http имеет свой Composer runtime (21 packages, dev 0); 9 SAPI integration requests и 5 прямых smoke requests прошли. Независимые installs из временных копий и финальный gate остаются Tasks 13–15. Никакого встроенного логирования.

## Проверка

[Матрица и evidence](../../research/spikes.md). M0 закрыт; для M1 см. активный план .ai-factory/plans/m1-core-http.md. M1 Tasks 13–16 подтвердили clean consumer installs и raw-wire SAPI (21 запрос, включая 6 HEAD); root vendor отсутствует при consumer execution. См. [рабочий API](../m1-runtime.md) и M1 evidence. M1 закрыт 29.11.2026: финальные review и strict verify PASS; следующий этап M2 требует отдельного плана.
