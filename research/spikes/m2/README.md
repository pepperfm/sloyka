# M2 — технические пробы

Дата: 2026-11-29. Baseline M1: `1280469`. Это research, не production packages.
PHP 8.5.13, Composer 2.11.1, Bun 1.4.5, Node 24.22.1, macOS arm64.
Не подключать фреймворки Laravel, Symfony FrameworkBundle, Nuxt/Nitro; без runtime logging.

## Task 1. Предварительный профиль

| Пакет | Зафиксированная версия |
| --- | --- |
| @inertiajs/vue3, @inertiajs/core | 3.11.0 |
| vue | 3.5.46 |
| @nuxt/ui | 4.13.1 |
| tailwindcss | 4.3.5 |
| vite | 8.4.0 |
| @vitejs/plugin-vue | 6.0.11 |
| typescript | 6.0.3 |
| vue-tsc | 3.3.14 |
| @playwright/test | 1.65.1 |
| Symfony HttpFoundation / Security CSRF / Validator | 8.2.0 |

Версии проверены npm registry и Composer 29.11.2026, точные resolved версии — в lockfiles.
TypeScript latest 7.0.2 реально установился и Vite собрался, но vue-tsc падает с ERR_PACKAGE_PATH_NOT_EXPORTED (./lib/tsc). Последняя stable 6.x (6.0.3) проходит typecheck, также используется в dev manifest Inertia 3.11.0. Vite/Nuxt UI требуют Node ^20.19 или >=22.12; текущий Node удовлетворяет. Bun устанавливает и запускает scripts, обычные Node shebang не принудительно заменяются. Bun audit реально работает. M1 deps не обновлялись.

### Протокол

| Сценарий | M2 profile / статус |
| --- | --- |
| Initial HTML | JSON script data-page соответствует root id; escape JSON, не HTML entities. v2 data-page на div не поддерживается |
| Inertia GET | JSON: component, props-object, url, version; errors-object даже пустой. X-Inertia: true и Vary: X-Inertia |
| Version mismatch | Только Inertia GET, 409 + X-Inertia-Location + X-Inertia-Version, без X-Inertia: true, пустое тело; не повторять POST |
| Mutation | 303 на внутренний GET; validation через ошибки session/redirect, не Inertia 422 |
| Fragment redirect | 409 + X-Inertia-Redirect вызывает новый Inertia GET; вне M2, не путать с full reload |
| Prefetch/history | Upstream клиент владеет history; prefetch без consumption flash, поддержка отдельным тестом Task 4 |
| Extensions | partial/deferred/merge/once/live, SSR, external redirect, history encryption, flash data API (кроме validation errors) вне M2 |

Upstream Laravel tests ветки 3.x прочитаны: MiddlewareTest (version mismatch, flash preservation, error bags), ResponseTest (initial HTML JSON script, XHR, базовые page fields). Vue client 3.11.0 установлен; проверены types/types.d.ts и реальное поведение клиента. Поля clearHistory/encryptHistory upstream optional, rememberedState клиентское; не копировать всю типизацию Page как обязательный серверный wire contract.

Источники:
- https://inertiajs.com/docs/v3/core-concepts/the-protocol
- https://inertiajs.com/docs/v3/installation/server-side-setup
- https://inertiajs.com/docs/v3/advanced/building-an-adapter
- https://inertiajs.com/docs/v3/the-basics/redirects
- https://github.com/inertiajs/inertia-laravel/blob/3.x/tests/MiddlewareTest.php
- https://github.com/inertiajs/inertia-laravel/blob/3.x/tests/ResponseTest.php
- https://ui.nuxt.com/docs/getting-started/installation/vue
- https://vite.dev/guide/backend-integration.html

### Adapter candidates

- inertiajs/inertia-laravel: официальный эталон поведения, но требует Illuminate/Laravel-specific response, view, request и middleware.
- nytodev/inertia-bundle: MIT, FrameworkBundle, TwigBundle, DI/Console — нарушает границу M1.
- jh3ady/inertia-bundle: MIT, требует TwigBundle, Symfony DI/Config — не нейтральный renderer.
- webkulwp/inertia: MIT, native PHP/WordPress integration, нужно отдельно доказать совместимость с запретом direct SAPI writes; не выбран.
- php-forge/inertia 0.5.1: BSD-3-Clause, PHP >=8.3, neutral RequestContext/PageInput/ProtocolResult, не возвращает HttpFoundation Response. Реально установлен; php-forge/debug 0.4.1 и PSR event dispatcher входят в граф, диагностику не подключаем. Рассмотреть стоимость bridge и объём лишнего протокола по сравнению с минимальным renderer. Окончательный выбор только Task 4 после сравнения runtime, не ADR заранее.

## Task 2. Frontend — PASS

В `frontend/` реальный standalone Vue/Vite/Nuxt UI (`router: 'inertia'`), UApp, UContainer, UCard, ULink, UForm/UFormField/UInput/UButton, официальный Inertia createInertiaApp/useForm. Без второго router. Явный build-time glob resolver; TS generic на границе upstream ComponentResolver, не any и не рукописные component stubs. Декларации генерируются Vite/Nuxt UI перед vue-tsc. Entry manifest включает CSS и dynamic Toast chunk.

Воспроизведение:

```sh
cd research/spikes/m2/frontend
bun install --frozen-lockfile
PLAYWRIGHT_BROWSERS_PATH="$PWD/.cache/playwright" bun run --bun playwright install chromium
bash verify.sh
```

verify.sh создаёт отдельную временную копию без node_modules и generated declarations, делает frozen install, build, typecheck, audit, production smoke и dev/HMR. PHP cli-server loopback 45174, Vite 45173, strict port и CORS только на PHP origin. Реальный Chromium 159.0.8154.6 (Playwright v1255), локальный cache. Exit 0 после review fixes: production 2 tests, dev 3 tests (HMR с неизменным performance.timeOrigin). Link SPA navigation и POST 303 подтверждены response headers/status, exact JSON payload, Location и DOM; negative POST без title возвращает 422; CSS computed font-weight. No browser page errors. Bun audit exit 0, 305 packages checked, no vulnerabilities. Spike router намеренно минимальный; не переносить raw SAPI header()/echo в M1 production path.

## Task 3. Session/CSRF/validation — PASS

В `session/` самостоятельный Composer consumer, M1 packages mirrored через relative path repos, native Session/CSRF/Validator 8.2.0. `python3 verify.py` запускает отдельный PHP cli-server на свободном loopback порту, temporary session directory, реальный HttpEntrypoint и route middleware.

Подтверждено: независимые cookie jars, HttpOnly/SameSite=Lax, missing/foreign token 403, non-string/null/whitespace/too long validation, JSON 422 vs 303 + errors, успешная запись и GET, session expiry с reset/rotation, stale token 403, отказ принять произвольный syntactically valid session ID, safe 500 и восстановление следующего запроса. Native strict files handler сохранён (AbstractProxy не регистрирует custom PHP handler), use_cookies=0/cache_limiter='', cookies только через Response. SessionTokenStorage требует RequestStack, который до native kernel пуст; проба использует маленький RequestTokenStorage для текущего Session, upstream CsrfTokenManager генерирует и проверяет значения. Не подделываем RequestStack. M1 kernel превращает исключение контроллера в 500 до unwind, поэтому при >=500 session abort вместо save; проверено отрицательным тестом. Успешные результаты сохраняются до send.

Review fix: чтение flash через peek, consumption только при identity совпадающего итогового ответа 200 на GET без Purpose/Sec-Purpose prefetch. Regression: HEAD/prefetch после невалидного POST падал до fix, проходит после fix. Дополнительные SAPI checks: malformed cookie, URL SID ignored, invalid UTF-8 form (303 + error), invalid JSON (400), malformed CSRF (403), redirect Location, no-store. Same-process `verify-state.php` проверяет native session ID, ini, $_SESSION, error handler, HTTPS Secure-cookie, storage failure, abort и сохранение flash при замене page response на 200/409/500. Это проверка replacement seam, не реального Inertia mismatch; полноценный protocol gate остаётся Task 4. GC отключён только для временной fixture; production cleanup policy нужно определить перед SessionModule.

Повторный review выявил позднюю ошибку: M1 `HttpEntrypoint` выполнял prepare после unwind обычного middleware, поэтому исключение при prepare возвращало 500 после commit flash и task mutation. Постоянный regression в `verify.py` с реальным `/prepare-fail` воспроизвёл дефект до fix. SessionProbe теперь явно передаётся как `aroundPreparedResponse` в serve/handle, не в HttpModule global middleware. Порядок: host/method validation → Session start → обычный middleware/kernel → prepare ровно один раз → SAPI guard (serve) → flash consume + cookie/cache headers → save/close → native state cleanup → финальный SAPI guard → send. Prepare failure и SAPI output failure дают safe 500 без Set-Cookie, старые errors/tasks сохранены, следующий GET потребляет flash ровно один раз. Внешний boundary не может пропустить next, вызвать его повторно/с другим Request, заменить prepared response или поменять его status/body; добавление headers разрешено. Обычный M1 путь без boundary не меняется. Фактический сбой доставки по сети не откатывает уже сохранённую session.

Session transport policy snapshot: исходные GET, Purpose/Sec-Purpose prefetch и HTTPS сохраняются до next(). Реальный HttpEntrypoint с global middleware, изменяющим method, prefetch headers и HTTPS, подтверждает сохранение flash для исходного HEAD/prefetch и Secure-cookie. Следующий обычный GET получает ошибки ровно один раз. До исправления verify-state.php падал на HEAD; после fix same-process, SAPI и PHPStan level 8 PASS. HTTP package не менялся в этом fix.

TaskInput — final readonly DTO с private constructor, создаётся только после raw Symfony Validator и экспортирует явный title array; invalid input возвращает field messages без mutation. StackProbe через реальные global/route middleware и injected RequestStack подтверждает пустой stack до/после kernel и текущий Request/Session внутри handler. SAPI storage outage (временное переименование каталога) даёт safe 500 без cookie, после восстановления сохранённые tasks доступны. Same-process, real SAPI и PHPStan level 8 PASS. Не считать пробу production SessionModule.

## История предыдущего gate

Task 4: объединить real browser и M1 SAPI, проверить flash peek/consume и version mismatch после POST, HEAD/prefetch, XSS, history, сравнить php-forge/inertia с thin renderer. ADR 0004 только после успешных runtime tests. M1 root test/analyse/style: exit 0, 151 tests / 470 assertions, PHPStan без ошибок, 0/51 files to fix. Исторический M1 baseline: 151/470. После повторного review минимально расширен HTTP entrypoint без новых зависимостей; consumer fixtures и все M1 locks остаются прежними. Strict verify M2 ещё не запускался.

### Lock evidence

- frontend/bun.lock: acdeea60ec69e48307ee74edc0ea4e694931a074ea5f067ec3f2e22341210445
- adapter/composer.lock: 24dd6cad5b201137146dd42b65be89438ec942d920a83ce51fa9557c917bcc2e
- session/composer.lock: 47b7dccb410959ba76f77768d830bcec031959bcabcdcf5d9881eee51c3c6714

Adapter manifest исправлен: отдельное имя, proprietary license для fixture, точные php-forge/inertia 0.5.1 и HttpFoundation 8.2.0. После предыдущего registry timeout использован Composer cache для update --minimal-changes, удалены 9 лишних packages, версии оставшихся не менялись. Изолированные clean installs session/adapter из lockfile (--no-dev, cached registry artifacts) и check-platform-reqs PASS, locks неизменны. Это не финальный adapter decision.

Дополнительные команды из каталога research/spikes/m2:

```sh
php ../../../vendor/phpstan/phpstan/phpstan.phar analyse --configuration=phpstan.neon --no-progress
(cd session && python3 verify.py)
(cd session && d=$(mktemp -d) && trap 'rm -rf "$d"' EXIT && M2_SESSION_PATH="$d" php verify-state.php)
```

Отдельный PHPStan level 8 для всех шести PHP-файлов M2: первоначально 7 ошибок, после исправлений exit 0, без suppressions. Root PHPStan M1 не расширен зависимостями M2. После правок HTTP package зеркальную копию в session/vendor необходимо обновить через composer reinstall pepperfm/framework-http либо сделать чистый install.

Повторный strict verify M1 после изменения HTTP boundary: exit 0, 155 PHPUnit tests / 489 assertions, PHPStan и PHP-CS-Fixer PASS, чистые consumer installs, raw SAPI и lock hashes unchanged. M2 session SAPI и same-process lifecycle, отдельный PHPStan level 8: exit 0.

## Task 4. Сквозная протокольная проба — PASS

В `protocol/` M1 SAPI entrypoint, общие routes/SessionProbe/TaskInput/HTML document и два renderer. Thin не загружает adapter autoload; candidate использует PHPForge/Inertia Protocol/PageInput/RequestContext, только full-page profile. Redirect/303 и session flash общие, candidate также требует собственный HTTP/HTML bridge. JS client тот же pinned Vue/Nuxt UI из Task 2. `protocol/verify.sh` создаёт временный consumer tree, делает clean Composer install обоих fixtures, сверяет lock bytes, platform checks, frozen Bun install, build/typecheck и запускает оба Chromium suites. Источник версии — отдельный revision file только для simulation; production version будет из manifest/build identity. Собственный production runtime пока не добавлен.

| Проверка | Thin | php-forge/inertia 0.5.1 |
|---|---|---|
| Initial HTML/JSON, CSS/JS, Vary/private no-store, links/history, same-version errors/input, CSRF, XSS | PASS | PASS |
| Старый POST → 303 → GET 409 → full reload, одна mutation | PASS | PASS |
| Flash сохраняется HEAD/prefetch/another page/mismatch; missing version 409; full response для partial header | PASS | PASS |
| Старый invalid POST → reload с errors, без mutation | PASS | PASS |
| Invalid non-Inertia response → upstream httpException | PASS | PASS |
| Negotiation Accept, X-Inertia flag, retry без промежуточного GET | PASS | PASS |
| Собственный PHP renderer + shared document (physical LOC) | 35 + 42 = 77 | 38 + 42 = 80 |

Оба варианта 6/6 после review fixes, финальный повторный clean run exit 0. Кандидат не экономит интеграционный код и добавляет dependency graph; принят thin renderer, без собственного SPA client, см. [ADR 0004](../../../docs/adr/0004-frontend-protocol.md). Task 2 отдельно повторён: production 2/2, dev/HMR 3/3, typecheck/audit PASS. M1 root tests/analyse/style PASS (155 tests/489 assertions); M2 PHPStan level 8 PASS. Production result resolver, PageRegistry, строгий props/assets export, SessionModule/GC policy и example — последующие checkpoints. Tasks 1–4 implementation/review PASS; следующий этап — Task 5 после checkpoint commit.

Review fix: общая fixture-only ValidationRequest (39 LOC) использует Symfony AcceptHeader: первый явно предпочитаемый поддерживаемый JSON/HTML media type с q>0; wildcard/no explicit preference → form. X-Inertia true/1 (case-insensitive, trimmed) имеет приоритет; false/0 не считается Inertia. Successful POST удаляет только bucket errors, notice сохраняется. Regression SAPI до fix: 303 вместо 422; после fix SAPI/same-process/PHPStan PASS. Browser/API contract: JSON 422 для составного Accept, quality, false/0; 303 для preferred HTML, q=0 JSON и true/1/TRUE, invalid→valid без GET возвращает пустые errors. Усилены no-store/private JSON, отсутствие X-Inertia в 409 и dialog listener до XSS submission. ValidationRequest — общие обязанности, не включается в сравнительные LOC адаптеров.

Final checkpoint review PASS: оба protocol suites 6/6 с чистой установкой из Composer cache, session SAPI/same-process и root PHPUnit/analyse/style, M2 PHPStan PASS. Повторный M1 strict verify отменён на зависшей установке Composer; production packages не изменялись с предыдущего PASS.
