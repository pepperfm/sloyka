---
name: sloyka-testing
description: Test Sloyka applications using PHPUnit, native HTTP requests and explicit module composition. Use when adding tests or validating changes.
---

# Тестирование
Используй тестовый стек проекта, не предполагай наличие Laravel TestCase или factories.
- Unit: plain PHP сервисы, value objects, DTO и валидация.
- Integration: реальный ApplicationBuilder с теми же модулями и отдельной тестовой конфигурацией. Проверяй native Symfony Request/Response.
- Проверяй неверные route arguments, 404/405, авторизацию, тело запроса, middleware и повторные запросы.
- Vue: protocol response, typed props, CSRF, redirects и flash. После изменения экспортов — php bake types:generate --check; bun run typecheck и bun run build.
- PostgreSQL: отдельная тестовая БД/роль, проверяй транзакции и rollback. Не запускай destructive migrations на общей БД.
- Используй доступные scripts/Makefile. Pun format/lint и PHPStan отдельно. Не ослабляй тесты и runtime guards ради линтера.
