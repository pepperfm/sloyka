# Sloyka Vue starter

A working Tasks example with PHP routing, Inertia, Vue, Nuxt UI, typed contracts and PostgreSQL. PHP ^8.6, ext-pdo_pgsql, Composer and Bun. No auth or SSR.

```bash
composer install
php bake types:generate
bun install --frozen-lockfile
bun run build
bun run typecheck
mkdir -p storage/sessions
chmod 700 storage/sessions
```

## Database

Provision a separate database, owner role and runtime role yourself. The installer never creates, migrates or resets a database. With the owner connected to the dedicated database, create schema task_migrations authorized to that owner, deny PUBLIC access to that schema, and grant the runtime role usage on public plus DML on tables and usage/select on sequences (including default privileges for the owner). Runtime must not have DDL or migration metadata access.

For local runtime, copy config/database.local.example.php to config/database.local.php if the installer did not already create it. Fill the dedicated runtime credentials. The file is actually read by the application, ignored by Git, and must be kept private (chmod 600). Alternatively supply SLOYKA_DB_NAME, SLOYKA_DB_USER, SLOYKA_DB_PASSWORD, SLOYKA_DB_PORT and exactly one of SLOYKA_DB_HOST / SLOYKA_DB_SOCKET in process environment. If any of these variables are present, the complete explicit environment profile is required; local values are not merged. Legacy TASKS_DB_* environment variables are rejected by this starter; existing projects keep their old configuration. Never store owner credentials in the runtime configuration. Use owner credentials in a separate process for:

```bash
php bake migrate:sync --no-interaction
php bake migrate --no-interaction
```

Use local runtime configuration or a separate complete runtime environment for the HTTP process. To use the built assets, unset SLOYKA_VITE_ORIGIN and run:

```bash
php bake serve
```

For dev/HMR run:

```bash
php bake dev
```

Open http://127.0.0.1:45174/ for the welcome page (no database required). The tasks example lives at /tasks. Override the loopback ports with
`php bake dev --port=8000 --vite-port=5173` if needed. Run `php bake types:generate`
after changing contracts or routes. Declare server routes in routes/web.php and Vue page names/props in routes/pages.php; export types explicitly in type-exports.php. bootstrap/app.php returns the same builder for HTTP and type generation. Vue pages and generated TypeScript contracts live in resources/js/Pages and resources/js/generated, with resources/css/main.css for styles. Use `php bake list` for available commands.
Do not expose development servers publicly. SLOYKA_SESSION_DIR may override the private absolute session directory; the cookie is SLOYKASID. SLOYKA_APP_DEBUG accepts 0 or 1 (default 0); diagnostic rendering is not enabled by this configuration alone.

Sloyka is experimental. Without a Composer lock the first dependency resolution creates one; commit the resulting application lock only when it contains portable distribution URLs.

## PHP coding conventions

Use fully qualified global classes (for example `\LogicException`, `\Throwable`, `\Closure`), ordinary block comments, PHPDoc for type/contract annotations, spaces around concatenation, and multiline complex conditions with cheap guards first where semantics permit. The framework repository uses PHP-CS-Fixer; no formatter is required at runtime in an installed project.
