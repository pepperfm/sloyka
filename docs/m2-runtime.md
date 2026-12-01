# M2 — рабочий frontend/session API

M2 — экспериментальная сквозная страница и форма, не готовый full-stack продукт. [M1 HTTP API](m1-runtime.md) остаётся действующим. Пример: [examples/tasks](../examples/tasks-current/README.md).

## Композиция

Core, HTTP, Routing, Frontend и Session — независимые Composer packages. Frontend зависит от Routing/HTTP/Core, Session от HTTP/Core; зависимости между Frontend и Session нет. Session включается явно на уровне приложения. Symfony Validator — прямая зависимость Tasks consumer, а не пакет фреймворка. Graph: Core-only 5, HTTP 21, Frontend-only 22, Tasks 29 runtime packages, dev=0. Версии общих пакетов совпадают с root dev lock.

Read-only consumer в [fixtures](../tests/Fixtures/Distribution/frontend-only/probe.php) использует фактическую композицию:

```php
$entry = Application::configure(__DIR__)->with(
    new HttpModule(),
    new RoutingModule(__DIR__ . '/routes.php', resultResolver: InertiaRenderer::class),
    new FrontendModule(__DIR__ . '/pages.php', new ViteConfig($build)),
)->build()->get(HttpEntrypoint::class);
```

Полные imports и декларации в fixture. `$build` — путь к production Vite build. Fixture проверяет серверный HTML/JSON, не является отдельным Vue-приложением.

Pages объявляются через frozen `PageRegistry::add(name, ?PagePropsClass)`, routes через `Router`. `Page::render(name, props)` возвращает immutable PageResult с snapshot экспортированных props. Поддержаны scalar/null/list/map и явный `PageProps::toArray()`; неизвестная страница, несовпадение типа, невалидные данные → safe 500. Лимиты depth 32/nodes 10000. `errors`, `csrf` зарезервированы; пустые props/errors — JSON object, пустые коллекции — array. Обычный Response не проходит повторную нормализацию.

## HTTP и браузер

- Initial GET: HTML shell и script type=application/json; JSON safe для HTML, Vue экранирует пользовательский текст.
- Inertia GET: полный JSON payload component/props/url/version, X-Inertia, Vary и private no-store. Mismatch на GET → 409, X-Inertia-Location same-origin, reload от upstream client. POST не повторяется.
- `PageRedirect::toRoute()` — именованный GET route, локальный 303. Partial/prefetch headers получают full payload, partial merge semantics не реализованы.
- `ViteConfig` по умолчанию entry src/app.ts, production public/build/.vite/manifest.json, version SHA-256 manifest bytes. Вся manifest graph и файлы валидируются. Dev origin явный loopback, version dev.
- Vue 3 + standalone Nuxt UI, upstream createInertiaApp/useForm/ULink; PHP владеет routes и href/action. Нет Vue Router instance, Nuxt/Nitro server, SSR и генератора PHP→TS (M3).
- Deferred/once/reset/merge props, named error bags, fragments/external redirects, history encryption/clear, realtime не входят в M2. Invalid response обрабатывает upstream httpException.

## Session, CSRF, форма

Рабочая композиция в [bootstrap](../examples/tasks-current/bootstrap.php), [SAPI entrypoint](../examples/tasks-current/public/index.php) и [TaskPageRenderer](../examples/tasks-current/src/TaskPageRenderer.php). SessionModule использует native files вне public, explicit SessionConfig и aroundPreparedResponse closure. Host/method validation выполняется до неё; commit/flash consumption после prepare и SAPI guard. Cookie HttpOnly, SameSite=Lax, Secure по исходному HTTPS, idle expiry 1800s отдельно от cookie expiry. GC 1/100. Native files не транзакционны; safe 500/no cookie/cleanup проверены, rollback при сбое доставки не обещается.

GET /tasks передаёт csrf в props. POST /tasks принимает X-CSRF-Token, JSON object или URL-encoded body. Title strict UTF-8 string, trim, 1–200 Unicode codepoints; DTO создаётся после Validator. Field error → 303 → GET, flash error у поля, сохранённый input; fresh GET очищает bag. Wrong/missing/foreign CSRF → 403, malformed body → 400, unsupported media → 415. Successful POST → 303 → GET, input reset. State session-backed и изолирован между клиентами; не долговременная БД.

## Воспроизведение

PHP ^8.5 (испытан 8.5.13), Composer 2.11.1, Bun 1.4.5, Vue 3.5.46, Nuxt UI 4.13.1, Inertia Vue 3.11.0, Vite 8.4.0, Tailwind 4.3.5, TypeScript 6.0.3, vue-tsc 3.3.14, Playwright 1.65.1 Chromium, macOS arm64/POSIX. Подготовка Chromium из examples/tasks:

```sh
bun install --frozen-lockfile
PLAYWRIGHT_BROWSERS_PATH="$PWD/.cache/playwright" bun x playwright install chromium
```

Основной PHP CLI может быть 8.5 или 8.6; минимальный Composer baseline остаётся ^8.5. Зафиксированный PHP-CS-Fixer 3.95.32 пока не поддерживает PHP 8.6. Для полного gate на PHP 8.6 задайте абсолютный каталог совместимого PHP 8.5 только для style-check: PHP_CS_FIXER_PHP_DIR=/opt/homebrew/opt/php@8.5/bin python3 tooling/verify-m2.py (пример macOS/Homebrew). Остальные проверки используют основной PHP из PATH. Без переменной все проверки используют основной PHP; несовместимый fixer завершает gate ошибкой, проверка версии не отключается.

Из корня:

```sh
python3 tooling/verify-m2.py
```

Допустим абсолютный PLAYWRIGHT_BROWSERS_PATH к уже установленному совместимому браузеру. Порты 45173/45174 должны быть свободны, доступ к package registries/audits обязателен. Gate выполняет strict M1, standalone consumers, production build/typecheck/audit, отдельный prebuilt runtime без JS toolchain, реальные production/dev browser checks, обязательные negative controls. Нет update lockfiles и skip. Owned processes/temp copies удаляются при штатном завершении, ошибке, timeout и SIGINT/SIGTERM. Вложенный M1 получает время на собственный cleanup; ожидание принудительного завершения ограничено. Отмена во время spawn или cleanup откладывается до безопасной точки. Exit 130/143 при интерактивной отмене/SIGTERM. Внешний SIGKILL самого runner и произвольная daemonization сторонних процессов не гарантируют cleanup. `bash examples/tasks-current/verify-browser.sh` выполняет M2 consumer/browser часть без повторного M1.

CLI server/router и Vite только локальные инструменты разработки; deploy через Linux/PHP-FPM, worker, реальные auth/DB, queue, SSR, production webserver config и нагрузка не проверены. Нет framework logging. [ADR 0004](adr/0004-frontend-protocol.md) фиксирует протокольные границы.
