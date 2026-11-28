# Общий HTTP-контракт: подготовка структуры

Task 4 фиксирует только формат сравнения. Маршруты, handlers и полный executable contract suite создаются единожды в Task 9 после выбора DI.

Каждый сценарий имеет стабильный ID, вход (method, URI, headers, body), общие декларации маршрутов, ожидаемые status, headers и body подготовленного к отправке Response, наблюдаемые эффекты handler/DI/middleware и признак обязательности. Методы Allow сравниваются как множество; порядок middleware — как последовательность. Данные не должны зависеть от конкретного HTTP kernel.

Сценарии: matching, constraints, route collisions, named URL, base path, Host policy, HEAD/404/405, strict argument resolution, DI, short-circuit, error boundary, normalization и request isolation. Точные ожидания задаются до реализации в Task 9. Native events/resolvers HttpKernel допустимы; общего самописного runtime dispatcher для обоих вариантов не будет.
