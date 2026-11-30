# Profile A — Laravel + Inertia + Nuxt UI

Laravel 13.44.1, Inertia Laravel 3.8.0 / Vue 3.11.0, Wayfinder 0.1.23, Nuxt UI 4.13.1. Чистый skeleton без auth/queue/SSR features. Runtime session files, PostgreSQL Query Builder и native Validator, Inertia form, generated route functions. TS page interface ручной: штатный page-props generator в installed Inertia не обнаружен.

Из корня framework: `python3 -B tooling/verify-profile-a.py --variant laravel`. Runner создаёт собственную БД и роли, проверяет identity до мутаций, выполняет миграции и seed, браузер, HTTP, rollback и restart. Никакой глобальной БД.

Native команды в независимой копии:

```sh
composer install
php artisan package:discover
php artisan wayfinder:generate --skip-database
bun install --frozen-lockfile
bun run build
bun run typecheck
```

Перед запуском задать APP_KEY, APP_ENV=production, APP_DEBUG=false, APP_URL, SESSION_DRIVER=file, CACHE_STORE=array, QUEUE_CONNECTION=sync, DB_CONNECTION=pgsql и явные DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD. Для миграций owner role: `php artisan migrate --force --no-interaction`; затем runtime role. Seed через общий owned runner, не произвольную production БД. Сервер: `php artisan serve --host=127.0.0.1 --port=45180`. Для test/dev использовать отдельные временные copies, не внешние endpoints.

См. [общий контракт](../../profile-a/README.md).
