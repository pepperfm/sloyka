# M5 — Auth, sessions, authorization и HTTP security

Branch: master
Created: 2026-12-01
Baseline: 5fb475a (v0.2.13); перед implement повторно проверить HEAD и незакоммиченные правки.

## Цель

Удобная PHP-first аутентификация и авторизация для собственных приложений автора: защищённые маршруты, login/logout, текущий пользователь, policies и ownership. Реальное приложение может иметь многих пользователей, несмотря на персональный характер разработки Sloyka.

## Settings

- full; testing yes; docs yes; Logging: none для каждой задачи. Master, без новых веток; checkpoints: implement → review → fix → strict verify → commit.
- PHP 8.6, Pun, PHPStan отдельно, Bun, PostgreSQL. Latest compatible stable после реальной пробы; не обходить platform/security checks.
- Без ORM, встроенного user model/storage, обязательного UI входа, глобального изменяемого auth state и самописной криптографии. Приложение владеет identity storage и policies; использовать native DBAL/SQL.
- Не менять frozen sources. Не публиковать, не менять другие проекты/глобальное окружение без отдельного основания. В рабочем дереве при планировании появились сторонние изменения Frontend/Session/Flash; перед разработкой сверить их статус и контракт, не перезаписывать.
- M4.1 publication evidence сверить отдельно; недостаток release evidence не выдавать за отсутствие реализованного runtime. Не дублировать SessionModule, SessionBoundary, CsrfTokens, RequestTokenStorage, SessionConfig, HostPolicy, HttpEntrypoint и RequestTransport.

## Checkpoint A — contracts и upstream spike

- [ ] Task 1. Инвентаризировать действующий HTTP/Routing/Session/Frontend API, native session lifecycle, flash/CSRF, middleware ordering, DI/request cleanup, host/proxy trust, error mapping; зафиксировать актуальные тесты и зависимости. Уточнить реальные границы CLI-server и production. Paths: packages/sloyka-{core,http,routing,session,frontend}/src, tests, docs. Проверка: make check + существующие session/browser regressions. Logging: none.
- [ ] Task 2. Сравнить standalone Symfony Security и минимальную композицию готовых компонентов, включая password hashing/verifying, rate limiting, session regeneration; проверить реальные версии, DI integration и clean Composer graphs. Не выбирать библиотеку по одному dry-run. Evidence и ADR. Logging: none.
- [ ] Task 3. Согласовать минимальный DX: app-owned identity resolver/storage, nullable guest, authenticated middleware, login/logout, named route redirects, explicit policies, HTML/Inertia/JSON outcomes. Прототип двух пользователей на DBAL без ORM; определить password/session/CSRF/throttle semantics, mapping 401/403/404/429, отсутствие enumeration. ADR фиксирует dependencies и API, не утверждает эскизы как реализованные. Logging: none.

## Checkpoint B — session и identity

- [ ] Task 4. Доработать существующий session boundary по ADR: cookies Secure/HttpOnly/SameSite, session id regeneration при login, invalidation при logout, expiration и failure cleanup, защита session fixation; не менять действующие безопасные defaults и DB/session commit order без тестов. Unit + real HTTP/session tests. Logging: none.
- [ ] Task 5. Реализовать opt-in identity/auth module и request-scoped доступ к текущей identity, используя подтверждённый storage contract. Guest/authenticated, отсутствие/удаление identity, invalid/expired session, две независимые requests. Без глобального mutable singleton. Logging: none.
- [ ] Task 6. Login/logout primitives: native/upstream password hashing, safe credential checks, session rotation и CSRF, explicit redirects; приложение определяет credentials и persistence. Проверка неверных credentials, fixation, logout/replay, open redirect и безопасных ошибок. Logging: none.

## Checkpoint C — доступ и безопасность

- [ ] Task 7. Auth middleware и явные policies; ownership чтения и атомарной мутации через app-owned DBAL queries, fail-closed. Не использовать только проверку в Vue. Проверить guest/owner/other/missing, прямые запросы и гонки смены ownership. Logging: none.
- [ ] Task 8. Rate limiting и trusted proxies/hosts: переиспользовать upstream; корректный client identity/IP только при явном trust, безопасный production default, throttled login с контролируемым retry; поддельные headers, limits, concurrency и failure policy. Не добавлять Cache dependency без обоснованного graph. Logging: none.
- [ ] Task 9. CSRF, redirects, error mapping, flash и frontend props: отсутствие sensitive data, безопасная обработка HTML/Inertia/JSON и GET/HEAD/mutations; не сериализовать identity/password/session автоматически. Интеграционные негативные проверки. Logging: none.

## Checkpoint D — прикладной сценарий и приёмка

- [ ] Task 10. Независимый auth consumer/test overlay на актуальном Vue starter: две identity, login/logout, список/создание/завершение своих задач; DBAL migrations/fixtures, явные routes/policies. Не переносить тестовый CRUD/user schema в чистые starter templates. Browser и HTTP negative matrix; no-DB Welcome/typegen и minimal HTTP graph сохраняются. Logging: none.
- [ ] Task 11. Документация рабочего API, configuration, middleware ordering, session/CSRF/throttle, security limitations, deployment/cookies/proxy, examples без ORM; package manifests и distribution allowlists только для фактических новых пакетов. Проверить isolated installs, no-dev, typegen и отсутствие auth dependencies в Core-only/HTTP-only. Logging: none.
- [ ] Task 12. Финальный security review, regression и strict verification: make style, make check (PHPStan напрямую), current M1–M4.2 gates, independent auth consumer install, real PostgreSQL и browser negative matrix. Убедиться в frozen integrity, clean optional graphs, безопасных ошибках и корректной operation cleanup. Зафиксировать команды, версии, exit codes, ограничения. Release отдельно после evidence и синхронизации split/installer. Logging: none.

## Definition of done

Два пользователя реально входят/выходят и не читают/не меняют чужие задачи. Auth не обязателен для HTTP-only; session fixation, CSRF, XSS через props, unauthorized access, rate limit и open redirect проверены. Отсутствие встроенного ORM и логирования, отсутствие секретов в ответах, type generation и диагностике. Production-ready status не заявляется без M7. Все 12 задач остаются открыты до фактической приёмки.

## Следующий этап

M6.1 Console/Bake; M6.2 Events/Queue, затем профиль B. Новые планы по мере завершения предыдущих checkpoints; не ждать внешнего спроса.
