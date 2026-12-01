# M5: аутентификация и HTTP security

`pepperfm/sloyka-auth` — опциональный пакет. HTTP-only и чистый Vue starter не требуют auth. На текущем этапе проверяется локальный runtime, а не доступность опубликованного split-релиза. У Sloyka нет встроенной таблицы пользователей, ORM, формы входа или глобального фасада identity.

## Подключение

В существующем приложении с RoutingModule и SessionModule зарегистрируйте:

```php
use App\IdentityProvider;
use Sloyka\Auth\AuthModule;
use Sloyka\Auth\Throttle\LoginThrottleConfig;

new AuthModule(
    IdentityProvider::class,
    loginRoute: 'login',
    throttle: new LoginThrottleConfig(
        "$root/storage/limits",
        "$root/public",
        addressLimit: 30,
        loginLimit: 5,
        windowSeconds: 60,
    ),
);
```

Создайте каталоги session и limiter вне public, с владельцем runtime-процесса и правами 0700. Предки должны быть безопасными; SQLite DB имеет права 0600. Не переиспользуйте storage разных приложений. Для password login нужны PDO SQLite (SQLite >= 3.37) и ext-posix. SQLite здесь служит только локальным durable limiter, прикладная БД остаётся выбором приложения.

Приложение реализует `Sloyka\Auth\Identity\IdentityProviderContract::findById(string $id): ?IdentityContract`. IdentityContract возвращает устойчивый строковый идентификатор через authId(). Отдельный PasswordIdentityContract добавляет passwordHash() для credential lookup; не экспортируйте credential projection в props. Удалённая или недоступная identity сбрасывает session. Поиск повторяется между запросами, не кешируется глобально.

## Вход и выход

`Sloyka\Auth\Login\PasswordLogin::attempt($request, $normalizedLogin, $password, $resolve)` принимает явный lookup по нормализованному имени; closure возвращает PasswordIdentityContract или null. Используется Symfony NativePasswordHasher. При своём hasher задайте совместимый dummy hash. Хеширование при регистрации, rehash и хранение паролей принадлежат приложению.

В GET login выдайте CsrfTokens::issue($request, Auth::LOGIN). Передайте токен как явный prop формы; POST login передаёт его в X-CSRF-Token. Нормализация имени и проверка входной формы — ответственность приложения.

LoginStatus: Authenticated (явный 303 на внутренний named GET), InvalidCredentials (одинаковый нейтральный ответ для неверного пароля и отсутствующей учётки), Forbidden (403), Throttled (429 с Retry-After для JSON). Для HTML/Inertia используйте FlashErrors и 303 на named login GET: форма получает protocol props.errors, а не невалидный Inertia response. При throttling передавайте Retry-After и нейтральную ошибку формы; 403 CSRF остаётся отказом. Отказ limiter storage завершает операцию без login; исключения отображаются нейтрально в production. Обновление session ID очищает старую identity, CSRF и flash. Старый cookie не даёт доступ после login/logout.

Logout — POST с отдельным токеном Auth::LOGOUT; Auth::logout() возвращает bool. Используйте явный 303 на login. Auth::login() — более низкоуровневый primitive для уже проверенной приложением identity; он не проверяет пароль.

## Защищённые маршруты и policies

```php
use Sloyka\Auth\Middleware\RequireIdentity;

$router->get('/tasks', [TasksController::class, 'index'])
    ->name('tasks.index')
    ->middleware(RequireIdentity::class);
```

Guest получает 401 для JSON или 302 для безопасной HTML-навигации, 303 для mutation; loginRoute должен быть незащищённым именованным GET. Без loginRoute возвращается 401. Не принимайте произвольный redirect URL от клиента.

За middleware получайте `Auth::user($request)?->authId()`. Для пользовательских ресурсов фильтруйте SELECT и UPDATE по identity одновременно с ID ресурса. Например, `UPDATE tasks SET completed = TRUE WHERE id = ? AND owner_id = ?`; нулевое число строк — 404. Не разрешайте смену owner_id через тело запроса, не заменяйте SQL policy проверкой в Vue. Для отдельной capability можно вернуть 403. Встроенного policy registry нет: это прикладные правила.

## Session, frontend и deployment

- Порядок: HttpEntrypoint → SessionBoundary → route middleware → CSRF/identity → action; DB connection закрывается до session commit. Не обходите native request boundary. CSRF scope задаётся сервером, не клиентом.
- HttpOnly, SameSite=Lax, Secure по trusted transport или forceSecure. Укажите точный trusted proxy/IP только для реально контролируемого reverse proxy; приложение по умолчанию не доверяет forwarded headers. Allowed hosts ограничивайте ожидаемыми доменами.
- Используйте явные scalar/DTO props; не передавайте identity/credential object или целую session. Не помещайте password/hash в flash, generated types, ошибки или URL. Redirect flash выдаётся при успешном GET целевой страницы; HEAD, prefetch и stale Inertia version не должны потреблять его.
- Limiter атомарно ограничивает адрес и нормализованный login в выделенной SQLite DB. Повреждение storage, небезопасные права и ошибки записи не отключают ограничение. Не удаляйте DB для сброса лимита. Это однохостовый механизм, не distributed limiter.
- Не заявляется production-ready для multi-host/long-lived worker/FPM без отдельной приёмки. Нужны TLS, корректная настройка прокси, права runtime, миграции и отдельные owner/runtime DB roles. Native session GC удаляет revoked tombstones; параллельные stale Set-Cookie могут потребовать повторного входа, но не восстанавливают старую identity.

## Проверки

`python3 -B tooling/verify-auth-runtime.py` — real HTTP/session, PostgreSQL ownership и конкурентные операции.
`python3 -B tooling/test-auth-limiter.py` — durable storage, concurrency и failures.
`python3 -B tooling/verify-auth-starter.py` — отдельный Vue starter, Composer no-dev, typegen, Bun build, app-owned migrations и Chromium. Тестовые таблицы, пользователи и UI находятся в tests/Fixtures/InstalledStarter/AuthTasks, не в installer.

Локальные split-архивы auth включаются отдельно флагом `--include-auth` у tooling/build-sloyka-dist.py. Релиз и синхронизация версий — отдельный этап.

Полная приёмка после объединения правок и создания чистого коммита: `python3 -B tooling/verify-m5.py`.

Strict gate устанавливает dev harness из отдельного Git archive, а Playwright — из frozen Bun lock во временном browser workspace. Chromium — явно установленный внешний браузерный бинарник; задайте PLAYWRIGHT_BROWSERS_PATH для собственного cache. Режим verify-auth-starter.py --committed-dist устанавливает реальный воспроизводимый auth ZIP из чистого HEAD и сверяет установленные байты с архивом. Прямые verify-auth-runtime.py/test-auth-limiter.py остаются быстрыми локальными пробами с уже установленным vendor; strict gate их запускает только в независимой копии.
