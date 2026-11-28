# Общий HTTP-контракт M0

Единый обязательный [исполняемый контракт](../../http/ContractTest.php) фиксирует одинаковые ожидания перед реализацией обоих кандидатов.

| Группа | Обязательное ожидание |
| --- | --- |
| Routing | closure, class/method, static before dynamic, decoding, path/query separation, POST, HEAD без тела |
| Errors | 404 constraint miss; 405 + Allow; 400 невалидный параметр; 500 ошибка конфигурации, handler или результата |
| Argument priority | Request → matched _route_params → explicit resolver → DI; произвольные attributes не являются route parameters |
| DI | constructor injection, alias, typed argument, отдельный граф на запрос |
| Lifecycle stages | global before matching, route before handler, short circuit, finally cleanup при ошибках (events/markers, не полноценный middleware API) |
| Result | Response без конвертации, PageValue → Response, неизвестный результат → 500 |
| URLs | duplicate name / method-path, base path, encoding, malformed/untrusted Host → 400 и отказ при абсолютной генерации |
| Routing metadata | на входе main request удалить зарезервированные routing attributes, matching обязателен; произвольные attributes сохраняются, но не подставляются в аргументы |
| Isolation | один dispatcher выполняет A/B/failure/C с отдельными графами |

Effects — наблюдаемое тестовое состояние, не runtime logging. Общие декларации, DI graph, политика преобразования аргументов и безопасных ошибок не содержат общего dispatcher. Целочисленный route parameter — каноническая десятичная строка в диапазоне PHP int. Неизвестный scalar без resolver — developer error. Желаемые преимущества: меньше glue, готовый lifecycle, семантика событий. Persistent worker, auth, session lifecycle, response post-processing middleware и subrequests пока не проверяются. В поддерживаемой модели metadata _route_params создаёт matching текущего main request; последующая намеренная мутация доверенным кодом не считается предотвращённой.
