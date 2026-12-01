# M5 — Auth, sessions, authorization и HTTP security

Branch: master
Created: 2026-12-01
Baseline: 5d338d9 (master, ahead 2 of v0.2.13); при старте дерево чистое, Inertia/Flash/AI Skills закоммичены.

## Цель

Удобная PHP-first аутентификация и авторизация для собственных приложений автора: защищённые маршруты, login/logout, текущий пользователь, policies и ownership. Реальное приложение может иметь многих пользователей, несмотря на персональный характер разработки Sloyka.

## Settings

- full; testing yes; docs yes; Logging: none для каждой задачи. Master, без новых веток; checkpoints: implement → review → fix → strict verify → commit.
- PHP 8.6, Pun, PHPStan отдельно, Bun, PostgreSQL. Latest compatible stable после реальной пробы; не обходить platform/security checks.
- Без ORM, встроенного user model/storage, обязательного UI входа, глобального изменяемого auth state и самописной криптографии. Приложение владеет identity storage и policies; использовать native DBAL/SQL.
- Не менять frozen sources. Не публиковать, не менять другие проекты/глобальное окружение без отдельного основания. В рабочем дереве при планировании появились сторонние изменения Frontend/Session/Flash; перед разработкой сверить их статус и контракт, не перезаписывать.
- M4.1 publication evidence сверить отдельно; недостаток release evidence не выдавать за отсутствие реализованного runtime. Не дублировать SessionModule, SessionBoundary, CsrfTokens, RequestTokenStorage, SessionConfig, HostPolicy, HttpEntrypoint и RequestTransport.

## Checkpoint A — contracts и upstream spike

- [x] Task 1. Инвентаризировать действующий HTTP/Routing/Session/Frontend API, native session lifecycle, flash/CSRF, middleware ordering, DI/request cleanup, host/proxy trust, error mapping; зафиксировать актуальные тесты и зависимости. Уточнить реальные границы CLI-server и production. Paths: packages/sloyka-{core,http,routing,session,frontend}/src, tests, docs. Проверка: make check + существующие session/browser regressions. Logging: none.
- [x] Task 2. Сравнить standalone Symfony Security и минимальную композицию готовых компонентов, включая password hashing/verifying, rate limiting, session regeneration; проверить реальные версии, DI integration и clean Composer graphs. Не выбирать библиотеку по одному dry-run. Evidence и ADR. Logging: none.
- [x] Task 3. Согласовать минимальный DX: app-owned identity resolver/storage, nullable guest, authenticated middleware, login/logout, named route redirects, explicit policies, HTML/Inertia/JSON outcomes. Прототип двух пользователей на DBAL без ORM; определить password/session/CSRF/throttle semantics, mapping 401/403/404/429, отсутствие enumeration. ADR фиксирует dependencies и API, не утверждает эскизы как реализованные. Logging: none.

### Evidence Task 1 (01.12.2026)

- HEAD 5d338d9, PHP 8.6.0, Pun 0.4.7. Локальный PATH дополнен ~/.pun/bin только для дочерней команды; системные настройки не менялись.
- make check exit 0: 294 tests / 1447 assertions, PHPStan clean, 1 upstream deprecation; повтор после исправления PATH.
- SessionBoundary уже поддерживает strict native files session, idle invalidation, private storage, HttpOnly/SameSite=Lax, Secure по forceSecure/transport, abort при 5xx/exception, cleanup globals. CSRF uses server action and original X-CSRF-Token. DB закрывается до session save; HttpEntrypoint owns prepare/send/error boundary. Middleware short-circuit and one-shot next; RequestTransport хранит исходный transport. HostPolicy rejects trusted proxies, ErrorMapper only maps input errors/500; auth statuses must be deliberate responses. Existing flash is finalized only on successful response, no identity in props by default.
- Определить login/logout regeneration + CSRF reset, app-owned scalar identity, per-request resolution, explicit middleware; отсутствие FPM/Linux production evidence не выдавать за production support.
- Исправлен конфликт дефолтов Bake 45173/45174 с M2: текущий runner selects distinct ephemeral loopback ports (62252/62253 в этой проверке), передаёт PHP/Vite/Playwright; исправлен stale guard tasks-current; frozen examples/tasks не менялся. `python3 -B tooling/verify-m2.py --browser-only` exit 0: independent composer graphs, production build/typecheck/audits, prebuilt SAPI, 7 production + 2 dev Chromium, mandatory negative control and process cleanup. my-app не остановлен.

### Evidence Task 2 (01.12.2026)

- `research/spikes/m5/verify-auth.py` exit 0. Два независимых locked installs, no-dev, platform checks, online audits clean. Minimal 11 runtime packages, Security HTTP 29; Symfony 8.2.0, PHP-DI 7.1.1. Реальные DI, password verification, per-key limiter, native files session login/rotate/replay/logout PASS. InMemoryStorage только для пробы, production storage/lock проверяется Task 8.
- Выбор и границы: [ADR 0010](../../docs/adr/0010-auth-security.md).

### Evidence Task 3 (01.12.2026)

- `research/spikes/m5/verify-identity.py` exit 0: two app-owned users on disposable PostgreSQL, actual DBAL 4.6, credential lookup/verification, safe identity projection, missing/deleted identity, owner read/atomic update and denied cross-user read/mutation. Использован existing owned cluster guard; глобальная БД не затронута.
- Первичная проба false without explicit DBAL parameter type rejected by PostgreSQL; fixture использует DEFAULT false, не меняет framework DB behavior.
- ADR 0010 фиксирует API и security semantics; runtime implementation начинается в checkpoint B.

## Checkpoint B — session и identity

- [x] Task 4. Доработать существующий session boundary по ADR: cookies Secure/HttpOnly/SameSite, session id regeneration при login, invalidation при logout, expiration и failure cleanup, защита session fixation; не менять действующие безопасные defaults и DB/session commit order без тестов. Unit + real HTTP/session tests. Logging: none.
- [x] Task 5. Реализовать opt-in identity/auth module и request-scoped доступ к текущей identity, используя подтверждённый storage contract. Guest/authenticated, отсутствие/удаление identity, invalid/expired session, две независимые requests. Без глобального mutable singleton. Logging: none.
- [x] Task 6. Login/logout primitives: native/upstream password hashing, safe credential checks, session rotation и CSRF, explicit redirects; приложение определяет credentials и persistence. Проверка неверных credentials, fixation, logout/replay, open redirect и безопасных ошибок. Logging: none.

## Checkpoint C — доступ и безопасность

- [x] Task 7. Auth middleware и явные policies; ownership чтения и атомарной мутации через app-owned DBAL queries, fail-closed. Не использовать только проверку в Vue. Проверить guest/owner/other/missing, прямые запросы и гонки смены ownership. Logging: none.
- [x] Task 8. Rate limiting и trusted proxies/hosts: переиспользовать upstream; корректный client identity/IP только при явном trust, безопасный production default, throttled login с контролируемым retry; поддельные headers, limits, concurrency и failure policy. Не добавлять Cache dependency без обоснованного graph. Logging: none.
- [x] Task 9. CSRF, redirects, error mapping, flash и frontend props: отсутствие sensitive data, безопасная обработка HTML/Inertia/JSON и GET/HEAD/mutations; не сериализовать identity/password/session автоматически. Интеграционные негативные проверки. Logging: none.

## Checkpoint D — прикладной сценарий и приёмка

- [x] Task 10. Независимый auth consumer/test overlay на актуальном Vue starter: две identity, login/logout, список/создание/завершение своих задач; DBAL migrations/fixtures, явные routes/policies. Не переносить тестовый CRUD/user schema в чистые starter templates. Browser и HTTP negative matrix; no-DB Welcome/typegen и minimal HTTP graph сохраняются. Logging: none.
- [x] Task 11. Документация рабочего API, configuration, middleware ordering, session/CSRF/throttle, security limitations, deployment/cookies/proxy, examples без ORM; package manifests и distribution allowlists только для фактических новых пакетов. Проверить isolated installs, no-dev, typegen и отсутствие auth dependencies в Core-only/HTTP-only. Logging: none.
- [x] Task 12. Финальный security review, regression и strict verification: make style, make check (PHPStan напрямую), current M1–M4.2 gates, independent auth consumer install, real PostgreSQL и browser negative matrix. Убедиться в frozen integrity, clean optional graphs, безопасных ошибках и корректной operation cleanup. Зафиксировать команды, версии, exit codes, ограничения. Release отдельно после evidence и синхронизации split/installer. Logging: none.

## Definition of done

Два пользователя реально входят/выходят и не читают/не меняют чужие задачи. Auth не обязателен для HTTP-only; session fixation, CSRF, XSS через props, unauthorized access, rate limit и open redirect проверены. Отсутствие встроенного ORM и логирования, отсутствие секретов в ответах, type generation и диагностике. Production-ready status не заявляется без M7. Все 12 задач остаются открыты до фактической приёмки.

## Следующий этап

M6.1 Console/Bake; M6.2 Events/Queue, затем профиль B. Новые планы по мере завершения предыдущих checkpoints; не ждать внешнего спроса.

### Runtime checkpoint evidence (01.12.2026)

- Optional sloyka-auth implemented locally: identity contracts, AuthModule, Auth, PasswordLogin, RequireIdentity, per-address and per-login limiter, strict cache storage. SessionBoundary reset clears native session, CSRF/flash and rotates ID; original transport required. No ORM or logging.
- `python3 -B tooling/verify-auth-runtime.py` exit 0: isolated PostgreSQL and PHP server, guest redirects and JSON 401, two independent identities, invalid/deleted/expired identity, fixation/replay, old CSRF denial, logout, atomic owner-only mutations, equivalent invalid/missing credentials, persistent limiter + Retry-After, neutral 500 and session cleanup. Trusted proxy scope, spoofed Host, malformed proto and Secure cookie PASS. Symfony initial trusted header mask -1 is restored explicitly.
- make check exit 0 before final proxy sentinel fix: 302 tests / 1472 assertions, PHPStan clean, 1 upstream deprecation. Latest rerun blocked by concurrent unrelated RequestTest.php data-provider naming lint; do not overwrite concurrent work.
- Tasks 6–9 runtime present, not yet marked complete: dedicated open redirect/HEAD/flash/Inertia negative coverage, ownership concurrency and limiter concurrency/failure tests remain. Task 10 Vue consumer, Task 11 docs/distribution and Task 12 strict full acceptance remain. No release or commit performed; concurrent HTTP Request API changes are present in worktree/index.


### AIF review fixes (01.12.2026)

- Review HIGH 1–3: cache miss на повреждённом файле, бесконтрольный рост expired files, directory 0777 принятый как private — воспроизведены. Заменён runtime limiter на выделенную SQLite БД приложения (PDO SQLite >= 3.37, ext-posix, UID/mode 0700, безопасные предки, DB 0600, запрет symlink/hardlink). BEGIN IMMEDIATE атомарно проверяет оба лимита; index expiry и bounded DELETE до 128 за попытку. Удалены 5 ненужных Symfony dependencies из root lock; probes сохранены. Durable initialization marker и bounded native flock отличают первый запуск от обнуления/утраты БД. Ошибка чтения/записи/lock не пропускает login.
- `python3 -B tooling/test-auth-limiter.py` PASS: 12 независимых конкурентных процессов и initial creation, общий address limit, login limit, distinct app dirs, 300 expired rows drained in batches 128, corrupted/truncated/missing DB, rejected SQL write, insecure directory and symlink. Red regression на truncated DB воспроизведён до исправления.
- Identity cache — WeakMap request + session object + ID, invalidation при login/logout/reset, re-resolve между запросами. Architecture gate включает auth, без DBAL/ORM, Vue и logging dependency.
- Дополнительная конкурентная проверка четырьмя PHP CLI-server workers выявила stale native session inode: logout race вернул 200 вместо 401. SessionBoundary теперь очищает старую сессию под native lock и оставляет revoked tombstone через migrate(false); новый ID не раскрывается старому. Regression PASS: waiting reader 401 после logout, concurrent login and identity cache, PostgreSQL owner transfer before guarded UPDATE denied. Native GC удаляет tombstones. Порядок прихода stale Set-Cookie остаётся отдельной UX-задачей, не auth bypass.
- `tooling/verify-auth-runtime.py` PASS на owned PostgreSQL/PHP: sequential and multi-worker matrix; `make check` 302 tests / 1473 assertions, 1 upstream deprecation, PHPStan clean; `composer audit --locked --no-interaction` exit 0, первоначальный timeout при update не был принят как audit evidence.
- `python3 -B tooling/verify-m2.py --browser-only` exit 0 на 53089/53090, independent installs/audits, build/typecheck, 7 production + 2 dev Chromium, mandatory negative controls. Не использованы порты my-app.
- ADR 0010 синхронизирован. Задачи 6–9 по-прежнему требуют оставшихся критериев (open redirect/HEAD/flash/Inertia и отдельная приёмка). Task 10–12 не начаты. Strict M5 gate и публикация не заявлены. Никаких коммитов/пушей.


### Повторный AIF review: fixes (01.12.2026)

- LoginThrottle открывает SQLite только в retryAfter после CSRF и валидного client IP. HTTP regression: отсутствующий CSRF возвращает 403 без создания файлов limiter; при unsafe limiter storage также 403. SessionConfig теперь проверяет runtime UID, 0700 и предков, ext-posix явно в session manifest; root и tasks-current lockfiles синхронизированы. Unsafe session storage возвращает neutral 500; installer уже создаёт приватные каталоги.
- HasFlashDataContract: добавлен PHPDoc array<string, mixed>|string для flash. make style/check exit 0, 302 tests / 1473 assertions, PHPStan clean; limiter regression exit 0. Targeted sequential HTTP matrix exit 0: CSRF before limiter I/O, unsafe session storage, auth lifecycle and proxy checks PASS. Полный concurrent auth runner дважды подтвердил race scenarios, но завершение PHP process group получило EPERM; это отдельный инфраструктурный блокер, не зачтён как полный PASS.
- M2 browser-only exit 0: isolated Composer installs, platform/audit, Bun build/typecheck/audit, prebuilt SAPI, 7 production + 2 dev Chromium, mandatory negative controls and cleanup. Ports 55936/55937.
- Без новых абстракций, ORM и логирования; без commit/push.

### Evidence Tasks 6–8 (01.12.2026)

- `python3 -B tooling/verify-auth-runtime.py` exit 0: multi-worker login/logout, native session fixation/replay, old CSRF denial, two users, owner-only atomic mutation during ownership transfer, missing/deleted/expired identities, identical invalid/missing credentials responses, 429 + Retry-After, neutral failure cleanup, trusted forwarding and Secure cookies. Extended matrix: hostile next/Referer/forwarded host ignored, guest HEAD and Inertia mutation redirect to named login, JSON mutation 401, authenticated HEAD preserves session, GET/HEAD logout 405. Concurrent server cleanup also completed.
- `python3 -B tooling/test-auth-limiter.py` exit 0: concurrent initialization/requests, independent application stores, address/login limits, bounded expiry cleanup, write/read failure and symlink protection.
- Concurrent namespace refactor in working tree remains untouched; no staging, commit or release. Task 9 still needs authenticated frontend/flash evidence.

### Evidence Tasks 9–10 (01.12.2026)

- Added independent `tests/Fixtures/InstalledStarter/AuthTasks` overlay + allowlist; app-owned identity/credential projections, migrations, explicit named routes and DBAL owner predicates. No auth/demo in clean starter.
- `python3 -B tooling/verify-auth-starter.py` exit 0: standalone mirrored package install without root vendor/dev packages, platform check and audit, frozen Bun install, typegen generate/check without DB, typecheck and production build. Real disposable PostgreSQL migrations/seed and headless Chromium on port 60968.
- Browser verifies two independent identities and visible own tasks, creation/completion, foreign/missing direct read/mutation denied, CSRF denial, logout and neutral guest responses. Hostile title survives HTML and Inertia without script execution. Explicit props contain no credential/session internals. Session ID rotation, named redirect ignoring client next, HEAD/prefetch/stale version do not consume auth flash; successful GET consumes it exactly once.
- Initial typegen rejected unconstrained tasks.complete:id; explicit int route constraints fixed it before PASS. No release or commit.

### Evidence Task 11 (01.12.2026)

- Added docs/m5-auth-security.md and README link: current namespaces, app-owned identity/credential lookup, login/logout, middleware, ownership predicates, CSRF, cookie/proxy and single-host limiter limits. No ORM, logging or release claim.
- Distribution builder supports independent --include-auth option; default seven-module snapshot and existing --include-console semantics unchanged. `python3 -B tooling/test-sloyka-dist.py` exit 0, 7 tests including all four optional combinations.
- `python3 -B tooling/verify-m4-graphs.py` exit 0: exact unchanged 5/21/22/10/33 runtime graphs; root dev 87, sole new package pepperfm/sloyka-auth 0.2.14. Frozen graph manifests unchanged.
- Separate current source mirror with verify-m1.install: Core 5 and HTTP 21 runtime packages, dev=0, platform and locked audit PASS, no auth/password-hasher, Core probe and real HTTP SAPI PASS. No root vendor used. `python3 -B tooling/verify-auth-starter.py` repeated exit 0, port 61817; no-dev, typegen without DB, build and Chromium PASS.

### Task 12: acceptance pending (01.12.2026)

- Added `tooling/verify-m5.py` orchestration of strict M4.2 and M5 limiter, HTTP and independent starter checks. Requires clean committed source and unchanged commit across stages.
- `python3 -B tooling/profile-a-integrity.py` exit 0, frozen A1/A2/starter digests PASS. PHPStan level 8 exit 0. New overlay Pun format/lint exit 0 (scoped only).
- Live `make check` exit 2, bridge withheld lint details; standalone live PHPUnit reported 304 tests / 1455 assertions, two failures: minimal HTTP local installed consumer 500 and Pun absent from PATH for style fixture. Fresh mirrored HTTP consumer SAPI passed; no global/local vendor rewrite performed. Full independent `verify-m1.py` exit 1, output withheld by bridge. Neither result is accepted as PASS.
- User is concurrently editing auth/session/diagnostics/flash and has committed namespace refactor separately (87fb384). Full strict M4.2 requires clean committed tree; no stash, stage, commit, reset, whole-repo style fix or release performed by this implementation. Task 12 remains open pending final review and strict verification of combined snapshot.

### Review fixes (01.12.2026)

- Reproduced invalid Inertia login in real Chromium: raw 401, no X-Inertia, iframe instead of field error. Fixed with app-owned FlashErrors and named 303 for HTML/Inertia, identical neutral errors for missing identity/wrong password, JSON 401/429 and Retry-After preserved. CSRF 403 remains fail-closed. Added PHP DTO exports and generated PageMap props.
- Extended browser regression: both invalid credentials cases, one-time errors and no invalid-response iframe; API equality, limiter rejection/Retry-After, Inertia throttle error, XSS before and after reload. Independent Vue browser runner exit 0.
- Strict M5 copies committed source into separate temporary Git archive and installs locked harness before limiter/runtime probes. Playwright installed in a separate temporary workspace from frozen Bun lock, browser cache configurable. Actual auth ZIP generated reproducibly from committed snapshot, installed through Composer and member bytes compared.
- Disposable verification snapshot dd7a3995c9e8047e7507365794b0cd7fa288d6dd: fresh Composer install, platform and locked audit exit 0, limiter/runtime exit 0, real auth ZIP installation, typegen generate/check, typecheck, build, PostgreSQL and Chromium exit 0. No commit in the working repository.
- Scoped PHP style fixes; explicit httpOnly: true and migrate(false) restored. make check exit 0 (PHPUnit 304 / 1479, one existing deprecation; PHPStan and lint PASS). Full combined M4.2 + M5 strict gate remains pending clean final commit; Task 12 not marked done. Logging: none.

### Final strict verification (02.12.2026)

- Verified committed snapshot `c5640192a017692ce32ccf9f6b65ca4e2c21a897`. Initial live run exit 1 with observed concurrent source drift (ApplicationBuilder comment formatting); full diagnostics withheld by connector, not accepted as PASS. Repeated entire gate in independent clean local Git clone at the same commit, with explicit Chromium cache and local Pun PATH. `python3 -B tooling/verify-m5.py` exit 0; clone clean after verification and removed. No working-tree edits included in evidence.
- M4.2 mandatory 14/14 exit 0: frozen integrity, negative controls, current M1/M2 (108.77s), M3 (56.16s), graphs, DB (23.73s), installer allowlist, distribution tests, distribution, installer, independent release-1 (52.91s), release-2 (51.82s), root PHP86/style (52.86s), frozen integrity tests. M5 native auth runtime, limiter and actual reproducible auth ZIP installed consumer PASS, PostgreSQL and Chromium negative matrix. Strict runner execution c17a005e-db80-41db-89fa-51a8dbf6cb63, 440.288s, exit 0.
- Additional original clean-commit checks: make check exit 0, frozen A1/A2/starter integrity exit 0, exact runtime graphs 5/21/22/10/33, distribution 8 tests exit 0. PHP 8.6.0, Bun 1.4.5, Pun 0.4.7, PostgreSQL 17.12, Python 3.15.2. Previous review PASS without blockers; upstream spl_object_hash deprecation remains non-blocking.
- M5 technical acceptance complete 12/12. No production FPM/multi-host claim; release/publication remains separate, M4.1 publication evidence still open. No runtime logging or ORM.
