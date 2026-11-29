# ADR 0004 — Inertia v3 frontend и session boundary

**Статус:** принято для ограниченного M2; research spike PASS, реализованы optional Frontend/Session packages и Tasks example; M2 закрыт, final review и strict verify PASS.
**Дата:** 2026-11-29.

## Контекст и решение

Используем настоящий @inertiajs/vue3 3.11.0, Vue 3.5.46, Nuxt UI 4.13.1, Vite 8.4.0, Tailwind 4.3.5, TypeScript 6.0.3 (7.0.2 несовместим с vue-tsc 3.3.14), Bun 1.4.5. PHP ^8.5, Symfony 8.2.0. JS — только в consumer example. Без собственного SPA client, SSR и логирования.

Выбираем минимальный собственный renderer поверх HttpFoundation, не php-forge/inertia 0.5.1. Оба прошли один и тот же протокольный контракт через реальный M1 HTTP/session и Chromium: 6/6 тестов каждый после review fixes. ThinProtocol.php — 35 строк, CandidateProtocol.php — 38 строк, общая PageDocument.php — 42 строки (wc -l, включая комментарии/пустые строки; без общих маршрутов/session/DTO). Итого 77 против 80 строк интеграции; общий ValidationRequest (39 строк) не входит в сравнительные LOC. Кандидат не устраняет HTTP/HTML/session/Vite bridge, даёт дополнительные неподдерживаемые возможности и отдельный граф из 7 пакетов (включая общие HttpFoundation deps, php-forge/debug и PSR event dispatcher). Для текущего subset выгода не доказана. Не переносить candidate dependency в production; пересмотреть при реальной необходимости partial/deferred/merge/once.

## Поддерживаемый профиль

| Сценарий | Контракт |
|---|---|
| Initial GET | HTML root + application/json script data-page="app", div id="app", JSON_HEX_* + JSON_THROW_ON_ERROR, CSS/module tags |
| Inertia GET | JSON component, props-object, url, version, errors-object (пустой {}), X-Inertia: true, Vary append |
| POST | Stateful CSRF header, raw validation, valid/invalid Inertia → explicit 303 к named GET; JSON validation отдельно 422 (Symfony AcceptHeader, явное предпочтение JSON; true/1 Inertia имеет приоритет) |
| Version mismatch | Только Inertia GET, stale/missing version → 409, empty body, absolute same-origin X-Inertia-Location, X-Inertia-Version, без X-Inertia: true; old POST mutates once → GET conflict → full load |
| Flash | Peek до render, consume после успешного prepare и SAPI guard только для целевой GET 200, не HEAD/prefetch/409/другая страница; successful retry очищает только errors формы |
| Cache/history | Private no-store для session responses, upstream history back/forward, no custom history engine |
| Unsupported | Partial request получает full payload в spike; не обещаем partial merge semantics. Explicit safe full fallback или отказ по контракту. Deferred/once/reset/merge, error bags, fragment redirects, external location, SSR, encrypt/clear history controls, realtime вне M2. Invalid non-Inertia response обрабатывает upstream httpException |

## Минимальный production API

Нейтральный optional ResultResolver в HTTP, явный class-string binding в RoutingModule, lazy kernel.view только для non-Response. FrontendModule реализует PageResult resolver; Page::render(name, props) возвращает immutable PageResult, PageRegistry frozen explicit declaration, неизвестный name/type → safe 500. HTTP/Routing не импортируют Frontend/Session. Обычный Response не нормализуется повторно.

Props/errors — JSON object, tasks — list. Явный DTO export/array map, scalar/null/list/map; не глобальный JSON_FORCE_OBJECT. Не сериализовать произвольный объект, ресурсы, циклы, invalid UTF-8, unsafe JS integer/float. Production depth/shape/asset validation и negative contracts — Tasks 6–8. URLs через M1 UrlGenerator. Production asset version из manifest/build identity, explicit dev URL и проверенный manifest graph; в probe revision file симулирует deploy, не production version algorithm.

## Session, CSRF, validation и trace

Нативный files handler + HttpFoundation NativeSessionStorage, strict IDs, explicit Request cookie, use_cookies=0/cache_limiter='', cookies только в Response. Storage вне public, HttpOnly/Lax, Secure по исходному HTTPS. Request-scoped Session и RequestTokenStorage для Symfony CsrfTokenManager; RequestStack пуст в global/route middleware, текущий внутри kernel. DTO TaskInput только после raw Symfony Validator, title strict string UTF-8/nonblank/max80, trim; neutral field messages. Без отдельного ValidationModule. Expiry/reset/rotation явно, 60s только fixture, GC отключён только в probe; production config и cleanup policy Task 9.

Trace: host/method validation → Session start (snapshot transport) → global middleware → matching → route CSRF → native handler/PageResult → GET-only version decision + serialization → ordinary unwind → единственный Response::prepare → SAPI guard → consume targeted flash, cookie headers, save/close, cleanup → final guard/send. В probe page decision выполняется в controller renderer, не до matching; production сохраняет эту границу, не повторяет mutation. Error/prepare/SAPI failure before commit → abort; network send failure не обещает rollback. Flash marker связывается с итоговым Response, не только headers.

## Evidence и ограничения

`bash research/spikes/m2/protocol/verify.sh` (clean temporary consumers, pinned locks, production Chromium оба варианта), `bash research/spikes/m2/frontend/verify.sh` (production/dev/HMR), `python3 research/spikes/m2/session/verify.py`, verify-state.php с temporary M2_SESSION_PATH. См. [evidence](../../research/spikes/m2/README.md). Production integration, hostile manifest/props shape, general SessionModule configuration, long-running runtime и deployment остаются будущими задачами; Task 4 не является strict verify M2.

## Реализация Tasks 5–8

Production frontend package реализован, review PASS. PageProps::toArray или literal map, immutable snapshot при создании PageResult, depth 32/nodes 10000, nested [] — list, props/errors — objects; enum и другие object types не экспортируются. ViteConfig explicit local HTTP dev origin и entry; dev version dev, production SHA-256 manifest bytes, static CSS entry-first с dedup, dynamic chunks проверяются без preload. PageRedirect разрешает только named GET destinations и explicit 303, fragment/external destinations вне subset. Full fallback для unsupported partial/prefetch headers; flash/CSRF bridge — Task 10. Strict M1 verify PASS (180 tests / 605 assertions, 9 runner tests, 21 SAPI requests); actual Vite build manifest PASS.

Исходный HTTP transport сохраняется после host/method validation в sealed RequestTransport (локальный WeakMap, defensive Request clone, cleanup finally). HttpEntrypoint и InertiaRenderer читают один snapshot; routing/controller продолжают использовать текущий Request. Transport API не предназначен для session/controller state. GET-only version conflict и same-origin location основываются на исходном запросе. Регрессии 183 tests / 646 assertions, strict M1 verify PASS.

## Реализация Tasks 9–12

M2 session checkpoint: optional SessionModule depends on HTTP, explicit SessionBoundary через prepared-response seam, использует original RequestTransport; no session singleton и no automatic session startup в HTTP-only app. Native files вне public, explicit cookie config, idle timeout отдельно от cookie expiry, GC 1/100 с gc_maxlifetime=idleSeconds. CSRF Symfony manager + explicit request session storage и original X-CSRF-Token; targeted FlashErrors consume после prepare/SAPI guard. Example TaskPageRenderer явно передаёт errors/CSRF в InertiaRenderer, Frontend не импортирует Session. Native session failure до save → abort; native save не транзакционен, safe 500 без cookie, повреждённая запись при тестовом serialization failure может дать 500 при чтении, затем fresh session; isolation confirmed. PHP tasks example Composer graph 29 packages, named routes, raw Validator/DTO, scalar state. 193 tests/674 assertions, clean cached consumers and SAPI PASS; strict verify PASS (all online audits), review PASS.

Flash delivery additionally snapshots nonempty response content and compares it after prepare, preventing consumption when middleware mutates the same Response in place. Tasks consumer Validator constraint ^8.2, unchanged locked packages. Full strict verification PASS including all four online security audits. Review PASS.

M2 integration: Vue/Nuxt UI example, explicit PHP-owned routing, named 303 and native Session/CSRF, standalone Frontend-only consumer without Session. Actual title limit in Tasks 200 Unicode codepoints (80 was spike-only). Runtime API, tested boundaries and full gate: [M2 runtime](../m2-runtime.md).
