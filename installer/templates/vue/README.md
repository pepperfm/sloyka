# Sloyka Vue starter

A working Tasks example with PHP routing, Inertia, Vue, Nuxt UI, typed contracts and PostgreSQL. PHP ^8.5, ext-pdo_pgsql, Composer and Bun. No auth or SSR.

\`\`\`bash
composer install
php bin/types-generate
bun install --frozen-lockfile
bun run build
bun run typecheck
mkdir -p storage/sessions
chmod 700 storage/sessions
\`\`\`

## Database

Provision a separate database, owner role and runtime role yourself. The installer never creates, migrates or resets a database. With the owner connected to the dedicated database, create schema task_migrations authorized to that owner, deny PUBLIC access to that schema, and grant the runtime role usage on public plus DML on tables and usage/select on sequences (including default privileges for the owner). Runtime must not have DDL or migration metadata access.

For local runtime, copy config/database.local.example.php to config/database.local.php if the installer did not already create it. Fill the dedicated runtime credentials. The file is actually read by the application, ignored by Git, and must be kept private (chmod 600). Alternatively supply TASKS_DB_NAME, TASKS_DB_USER, TASKS_DB_PASSWORD, TASKS_DB_PORT and exactly one of TASKS_DB_HOST / TASKS_DB_SOCKET in process environment. If any of these variables are present, the complete explicit environment profile is required; local values are not merged. Never store owner credentials in the runtime configuration. Use owner credentials in a separate process for:

\`\`\`bash
php bin/migrate migrations:sync-metadata-storage --no-interaction
php bin/migrate migrations:migrate latest --no-interaction
\`\`\`

Use local runtime configuration or a separate complete runtime environment for the HTTP process. To use the built assets, unset TASKS_VITE_ORIGIN and run:

\`\`\`bash
php -S 127.0.0.1:45174 -t public router.php
\`\`\`

For dev/HMR, start bun run dev separately and run the PHP command with TASKS_VITE_ORIGIN=http://127.0.0.1:45173. Open http://127.0.0.1:45174/tasks. Change PHP DTO/routes, regenerate with php bin/types-generate, then build/typecheck. Do not expose the dev servers publicly.

Sloyka is experimental. The public package release is pending; local registry installations are test-only. Without a Composer lock the first dependency resolution creates one; commit the resulting application lock only when it contains portable distribution URLs.
