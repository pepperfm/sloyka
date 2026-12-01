# ADR 0010 — M5: явная session-based identity и минимальные security-компоненты

Дата: 01.12.2026
Статус: принято для реализации M5; runtime API ниже до прохождения тестов является проектным.

## Контекст

Sloyka уже владеет native session boundary, CSRF, HTTP prepare/error boundary и PHP-DI composition. Auth должен быть опциональным, без ORM и автоматического user model, не зависеть от Vue.

## Проверенные варианты

Изолированные Composer profiles с platform PHP 8.5, реальный PHP 8.6.0: минимальная композиция (PHP-DI, HttpFoundation, PasswordHasher, RateLimiter) — 11 runtime packages; добавление Security HTTP — 29 runtime packages. Оба прошли validate/install/check-platform-reqs/audit, PHP-DI, парольный хешер, per-key rate limiter, real native session reset, replay old ID, logout. Версии Symfony 8.2.0. Полный Security HTTP также приносит Security Core/token/firewall/authenticator machinery и повторяет уже существующие lifecycle boundaries. Его SessionAuthenticationStrategy вызывает invalidate/migrate, но не проверяет bool результата.

## Решение

- Опциональный sloyka-auth: depends on session/routing, explicit app-owned IdentityContract и IdentityProviderContract. Идентификатор — непустая строка ограниченной длины, хранится в session, не объект/пароль. User resolution один раз на активный request/session/identity из app provider; при следующем запросе проверяется заново; mismatch, malformed/deleted identity fail closed. Никаких глобальных auth()/user singleton.
- SessionBoundary остаётся владельцем native session: проверяемый reset/invalidate при login/logout, отзыв прежнего ID под native lock, очистка CSRF, flash и in-memory delivery state, новый last activity при commit. При ошибке response не сохраняет identity; rollback DB раньше session commit. Login/logout HTTP actions — POST с отдельными CSRF token IDs; mutation primitives вызываются после явной проверки, не автоматически из GET.
- PasswordHasher — Symfony NativePasswordHasher; приложение может дать совместимый hasher и dummy hash той же cost/algorithm. Проверять dummy hash для отсутствующей identity; одинаковая внешняя ошибка, без обещания constant-time DB lookup. Приложение владеет lookup, нормализацией login, hash persistence/rehash и выбором провайдера.
- RequireIdentity middleware: 401 для API/JSON или когда login route не настроен; для HTML/Inertia — redirect только к настроенному именованному GET route, без user-supplied return URL. POST redirects 303. Explicit application policies получают identity/resource, denied 403 или 404 при сокрытии существования; проверка ownership в самом SQL условии мутации. Ошибки не раскрывают секреты.
- После review: Symfony RateLimiter/Cache/Lock заменены отдельной SQLite БД одного приложения (PDO SQLite, SQLite >= 3.37, POSIX). Реальный sliding window по событиям, BEGIN IMMEDIATE атомарно проверяет оба лимита и записывает попытку; индекс expiry, удаление до 128 просроченных строк за операцию, не требуется scan каталога и PHP object deserialization. При отказе БД вход не продолжается. Rate limit до password verification, хешированные ключи по проверенному адресу и normalized login, neutral 429 + Retry-After. Отдельный каталог на приложение: принадлежит эффективному UID, mode 0700, безопасные предки, DB 0600; не использовать сетевой FS или общий cache. Multi-node не заявлен. Trusted proxies только explicit configuration, raw Host allowlist, untrusted forwarding ignored/rejected; не менять глобальные Symfony trust settings без scoped restore.
- Auth не сериализует user в page props, не добавляет логирование и не требует DBAL в auth package. App сам использует DBAL. Core/HTTP-only/Frontend-only graphs сохраняются. No long-running claim.

## Приёмка

Повторить native session/auth, CSRF, two-user DBAL, ownership, browser, trusted proxy/rate limit и clean optional graphs в M5. Отдельно проверять production FPM/TLS и multi-node locking на M7.


## Коррекция после конкурентной проверки

До исправления ожидающий PHP worker после logout через migrate(true) читал старый inode и получал 200 вместо 401. SessionBoundary сначала очищает атрибуты и flash, записывает tombstone прежнего ID при удерживаемой блокировке через migrate(false), затем убирает tombstone из новой сессии. Отозванная запись не содержит identity, CSRF или ссылки на новый ID, удаляется обычным native GC. Replay начинает новую guest-сессию. Порядок прихода Set-Cookie ответов от одновременно начатых клиентских запросов остаётся отдельной UX-задачей; сервер не авторизует отозванный ID.

SQLite хранит только хеши ключей и время истечения. Native flock с ограничением ожидания защищает инициализацию и открытие; durable marker отличает первый запуск от потери БД, существующий файл открывается без CREATE. Пустая/удалённая/повреждённая БД после инициализации запрещает вход. При аварийном первом запуске нужен явный административный сброс выделенного каталога. Освобождённые страницы переиспользуются; файл не обязательно уменьшается после DELETE. Очистка выполняется при попытках входа, не на каждом HTTP-запросе. Нужен отдельный private runtime directory на приложение; не использовать предыдущие cache-файлы. В исторических probes Symfony RateLimiter сохранён для воспроизводимости.


## Уточнение после повторного review

Открытие SQLite limiter происходит в retryAfter после проверки CSRF и client IP, а не при DI-конструировании. Отсутствующий/невалидный CSRF не создаёт БД/lock-файл и возвращает 403 даже при недоступном limiter. SessionConfig проверяет owner UID, mode 0700, canonical private path и безопасных предков (root или runtime UID, без group/other write кроме sticky). ext-posix объявлен в session package и актуальных lockfiles; текущий installer уже создаёт storage/sessions с mode 0700. Для существующего приложения каталог и предки настраивает владелец/deployer явно, framework не меняет права чужих каталогов. На VPS с разными deploy/runtime пользователями нужен отдельный разрешённый runtime path (например, под root-owned родителем).
